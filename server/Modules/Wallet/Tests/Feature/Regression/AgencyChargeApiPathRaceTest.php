<?php

namespace Modules\Wallet\Tests\Feature\Regression;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\TwoProcessRace;
use Tests\TestCase;

/**
 * #637 / #642 (Youssef): POST charge_dollar_for_owner_to_agency (ChargeRepoService::chargeDollarForOwner_to_agency) reaches
 * AgencyWalletHelper::adjustPaid with only an unlocked `$agency->salary < $count` before it, so a host agency's owner
 * pressing it twice at once is stopped by the wallet's own lock and the check under it, and by the ledger contract if
 * those were ever lost. Two real processes released together, the whole balance (100 dollars) each:
 * exactly one transfer may land, the receiving agency gets the coins of 100 dollars once and the host's cut_amount is 100, not 200.
 * Real committed rows (no DatabaseTransactions).
 */
class AgencyChargeApiPathRaceTest extends TestCase
{
    private ?int $senderId = null;
    private ?int $ownerId = null;
    private ?int $hostId = null;
    private ?int $shipId = null;
    /** the agency conversion percent as the database held it before the test (null = no row), put back in tearDown */
    private ?string $agentPctBefore = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs MySQL row locks');
        }
        foreach (['agencies', 'agency_wallets', 'agency_wallet_logs', 'charges', 'settings'] as $t) {
            if (! Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing");
            }
        }
        Cache::flush();
        // a fresh database has no conversion percent (the admin sets it): the transfer is priced by it, so the test sets its own and puts the old one back
        $this->agentPctBefore = DB::table('settings')->where('key', 'convert_pct_dollar_agent')->value('value');
        \Modules\Wallet\Support\ConvertRates::set(\Modules\Wallet\Support\ConvertRates::AGENT, 9000);
        Cache::flush();

        $sender = User::factory()->create(['notification_id' => null]);
        $owner = User::factory()->create(['notification_id' => null]);
        $this->senderId = $sender->id;
        $this->ownerId = $owner->id;
        $this->hostId = DB::table('agencies')->insertGetId(['name' => 'QA-637h-' . uniqid(), 'type' => 1, 'status' => 1, 'app_owner_id' => $sender->id, 'is_frozen' => 0, 'coins' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('users')->where('id', $sender->id)->update(['agency_id' => $this->hostId]);
        $this->shipId = DB::table('agencies')->insertGetId(['name' => 'QA-637s-' . uniqid(), 'type' => 2, 'status' => 1, 'Shipping_agency' => 1, 'app_owner_id' => $owner->id, 'is_frozen' => 0, 'coins' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function tearDown(): void
    {
        if ($this->hostId) {
            DB::table('agency_wallet_logs')->whereIn('agency_id', [$this->hostId, $this->shipId])->delete();
            DB::table('agency_wallets')->whereIn('agency_id', [$this->hostId, $this->shipId])->delete();
            DB::table('charges')->where('user_id', $this->shipId)->delete();
            DB::table('agencies')->whereIn('id', [$this->hostId, $this->shipId])->delete();
            DB::table('users')->whereIn('id', [$this->senderId, $this->ownerId])->delete();
        }
        if ($this->hostId) {
            if ($this->agentPctBefore === null) {
                DB::table('settings')->where('key', 'convert_pct_dollar_agent')->delete();
            } else {
                DB::table('settings')->where('key', 'convert_pct_dollar_agent')->update(['value' => $this->agentPctBefore]);
            }
        }
        Cache::flush();
        parent::tearDown();
    }

    /** @return array{0: list<string>, 1: object, 2: int} outputs, the host wallet, the receiver's coins */
    private function race(bool $withoutTheLock): array
    {
        DB::table('agency_wallets')->updateOrInsert(['agency_id' => $this->hostId], ['balance' => 100, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('agency_wallet_logs')->where('agency_id', $this->hostId)->delete();
        DB::table('agencies')->where('id', $this->shipId)->update(['coins' => 0]);

        if ($withoutTheLock) {
            putenv('TWO_PROCESS_RACE_PREPEND=' . base_path('Modules/Wallet/Tests/Support/ledger_adjust_paid_nolock_prepend.php'));
        }
        try {
            $args = [$this->senderId, $this->shipId, '100'];
            $r = TwoProcessRace::run(base_path('Modules/Wallet/Tests/Support/api_to_agency_race_worker.php'), $args, $args, 1, ['ready' => true])[0];
        } finally {
            putenv('TWO_PROCESS_RACE_PREPEND');
        }

        return [
            [trim($r['a']['out']), trim($r['b']['out'])],
            DB::table('agency_wallets')->where('agency_id', $this->hostId)->first(['balance', 'cut_amount']),
            (int) DB::table('agencies')->where('id', $this->shipId)->value('coins'),
        ];
    }

    /** what 100 dollars buy for an agency: N x the agency conversion percent (the wallet's ConvertRates), the one price a transfer to an agency is made at */
    private function coinsFor100Dollars(): int
    {
        $priced = \Modules\Wallet\Support\ConvertRates::coinsForUsd('100', \Modules\Wallet\Support\ConvertRates::AGENT);
        $this->assertNotNull($priced, 'the agency conversion percent is set on this server');

        return $priced['coins'];
    }

    public function test_two_simultaneous_transfers_of_the_whole_balance_land_once(): void
    {
        $expected = $this->coinsFor100Dollars();
        for ($round = 0; $round < 3; $round++) {
            [$outs, $wallet, $coins] = $this->race(false);

            $this->assertSame(1, count(array_filter($outs, fn ($o) => $o === 'ok')), 'round ' . $round . ': ' . json_encode($outs));
            $this->assertEquals(100, $wallet->cut_amount, 'the host paid more than it held');
            $this->assertSame($expected, $coins, 'the receiving agency was credited twice');
        }
    }

    public function test_the_same_holds_when_the_wallet_row_lock_is_gone(): void
    {
        $expected = $this->coinsFor100Dollars();
        for ($round = 0; $round < 3; $round++) {
            [$outs, $wallet, $coins] = $this->race(true);

            $this->assertSame(1, count(array_filter($outs, fn ($o) => $o === 'ok')), 'round ' . $round . ': ' . json_encode($outs));
            $this->assertEquals(100, $wallet->cut_amount, 'without the lock the host paid more than it held: cut_amount ' . $wallet->cut_amount);
            $this->assertSame($expected, $coins, 'without the lock the receiving agency printed coins: ' . $coins);
        }
    }
}

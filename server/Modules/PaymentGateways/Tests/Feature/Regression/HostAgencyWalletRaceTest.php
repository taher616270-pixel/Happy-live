<?php

namespace Modules\PaymentGateways\Tests\Feature\Regression;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Services\AgencyWalletHelper;
use Modules\Wallet\Support\ConvertRates;
use Tests\Support\TwoProcessRace;
use Tests\TestCase;

/**
 * Mariam 11-21 (moved into the module by fady): two REAL processes spend ONE host agency wallet at the same instant through ChargeController::ChargeDollarForOwner_to_users
 * (the owner to himself and the owner to a friend). Committed rows; a fresh agency per round.
 */
final class HostAgencyWalletRaceTest extends TestCase
{
    private const WORKER = 'Modules/PaymentGateways/Tests/Support/host_agency_wallet_race_worker.php';

    private array $users = [];

    private array $agencies = [];

    private array $saved = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs real row locks');
        }
        foreach (['stop_charge' => '0', 'charge_user_to_self' => '1', 'charge_user_to_user' => '1', ConvertRates::key(ConvertRates::SELF) => '3000', ConvertRates::key(ConvertRates::USER) => '7000'] as $k => $v) {
            $this->saved[$k] = DB::table('settings')->where('key', $k)->value('value');
            DB::table('settings')->updateOrInsert(['key' => $k], ['value' => $v, 'updated_at' => now(), 'created_at' => now()]);
            Cache::forget($k);
        }
        Cache::forget('all_settings');
        Cache::put('host_agency', 1);
    }

    protected function tearDown(): void
    {
        try {
            if ($this->agencies !== []) {
                DB::table('charges')->where('charger_type', 'host_agency')->whereIn('charger_id', $this->agencies)->delete();
                DB::table('agency_wallets')->whereIn('agency_id', $this->agencies)->delete();
                DB::table('agencies')->whereIn('id', $this->agencies)->delete();
            }
            if ($this->users !== []) {
                DB::table('user_coin_logs')->whereIn('user_id', $this->users)->delete();
                DB::table('users')->whereIn('id', $this->users)->delete();
            }
        } catch (\Throwable $e) {
            fwrite(STDERR, "\n[race] cleanup: " . $e->getMessage() . "\n");
        }
        foreach ($this->saved as $k => $v) {
            $v === null ? DB::table('settings')->where('key', $k)->delete() : DB::table('settings')->where('key', $k)->update(['value' => $v]);
        }
        Cache::forget('all_settings');
        parent::tearDown();
    }

    private function user(): int
    {
        return $this->users[] = (int) DB::table('users')->insertGetId(['name' => 'mariam-aw-race', 'uid' => 'MAR' . random_int(1000000, 9999999), 'type_user' => 0, 'coin_balance' => 0, 'earnings_transfer_enabled' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function agency(int $owner, string $usd): int
    {
        $id = (int) DB::table('agencies')->insertGetId(['name' => 'QA-MAR-' . uniqid(), 'app_owner_id' => $owner, 'type' => 1, 'status' => 1, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $this->agencies[] = $id;
        DB::table('users')->where('id', $owner)->update(['agency_id' => $id]);
        AgencyWalletHelper::addBalance($id, $usd, 'agency_commission');

        return $id;
    }

    private function wallet(int $agencyId): array
    {
        $w = DB::table('agency_wallets')->where('agency_id', $agencyId)->first(['balance', 'cut_amount', 'pending_amount']);

        return ['available' => bcsub(bcsub((string) $w->balance, (string) $w->cut_amount, 2), (string) $w->pending_amount, 2), 'cut' => bcadd((string) $w->cut_amount, '0', 2)];
    }

    private function race(int $owner, int $friend, string $a, string $b): array
    {
        $root = base_path();
        $r = TwoProcessRace::run(base_path(self::WORKER), [$root, $owner, $owner, $a], [$root, $owner, $friend, $b], rounds: 1, options: ['ready' => true, 'timeout' => 240])[0];

        return [trim((string) $r['a']['out']), trim((string) $r['b']['out']), substr((string) $r['a']['stderr'], 0, 400), substr((string) $r['b']['stderr'], 0, 400)];
    }

    public function test_two_sends_of_eight_from_a_wallet_of_ten_one_goes_through(): void
    {
        for ($round = 0; $round < 3; $round++) {
            $owner = $this->user();
            $friend = $this->user();
            $agencyId = $this->agency($owner, '10');

            $out = $this->race($owner, $friend, '8', '8');
            $ok = array_values(array_filter([$out[0], $out[1]], fn ($o) => str_starts_with($o, 'R 200 1')));
            $msg = "round $round: " . json_encode($out);

            $this->assertCount(1, $ok, $msg);
            $this->assertSame(['available' => '2.00', 'cut' => '8.00'], $this->wallet($agencyId), $msg);
            $this->assertSame(1, DB::table('agency_wallet_logs')->where('agency_id', $agencyId)->where('operation', 'payout')->count(), $msg);
            $this->assertSame(1, DB::table('charges')->where('charger_type', 'host_agency')->where('charger_id', $agencyId)->count(), $msg);
            $coins = (int) DB::table('users')->whereIn('id', [$owner, $friend])->sum('coin_balance');
            $this->assertContains($coins, [(int) ConvertRates::coinsForUsd('8.00', ConvertRates::SELF)['coins'], (int) ConvertRates::coinsForUsd('8.00', ConvertRates::USER)['coins']], $msg);
        }
    }

    public function test_two_sends_of_five_from_a_wallet_of_ten_both_go_through_and_both_are_written(): void
    {
        for ($round = 0; $round < 3; $round++) {
            $owner = $this->user();
            $friend = $this->user();
            $agencyId = $this->agency($owner, '10');

            $out = $this->race($owner, $friend, '5', '5');
            $msg = "round $round: " . json_encode($out);

            $this->assertStringStartsWith('R 200 1', $out[0], $msg);
            $this->assertStringStartsWith('R 200 1', $out[1], $msg);
            $this->assertSame(['available' => '0.00', 'cut' => '10.00'], $this->wallet($agencyId), $msg);
            $this->assertSame(2, DB::table('agency_wallet_logs')->where('agency_id', $agencyId)->where('operation', 'payout')->count(), $msg);
            $this->assertSame(2, DB::table('charges')->where('charger_type', 'host_agency')->where('charger_id', $agencyId)->count(), $msg);
            $this->assertSame((int) ConvertRates::coinsForUsd('5.00', ConvertRates::SELF)['coins'], (int) DB::table('users')->where('id', $owner)->value('coin_balance'), $msg);
            $this->assertSame((int) ConvertRates::coinsForUsd('5.00', ConvertRates::USER)['coins'], (int) DB::table('users')->where('id', $friend)->value('coin_balance'), $msg);
        }
    }
}

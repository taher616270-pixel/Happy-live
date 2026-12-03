<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Regression;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\TwoProcessRace;
use Tests\TestCase;

/**
 * MONEY. Two REAL processes at the same instant (committed rows, no transaction wrapper) sending from ONE charge agency's coins, through the old door the apps in
 * the stores call (sendMoney, which now spends the agency's coins, owner 2026-11-21) and through the transfer of the agency: the coins are judged under the
 * agency's row lock, so a balance that covers one send lets one through, two that fit both land, the agency never goes below zero, and every send that lands
 * writes exactly one row of the agency's (its debit) and one credit line of the receiver. The agent's own coins never move.
 */
final class ChargeAgentSendRaceTest extends TestCase
{
    private const WORKER = 'Modules/PaymentGateways/Tests/Support/agency_send_money_race_worker.php';

    private array $users = [];

    private array $agencies = [];

    /** @var list<array{0:string,1:mixed}> settings rows this test changed: key and the value before (null = there was none) */
    private array $settings = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('this guard needs MySQL row locks; point DB_DATABASE at a migrated MySQL/MariaDB database.');
        }
        $this->setting('stop_charge', '0');
        $this->setting('charge_agent_to_user', '1');
    }

    protected function tearDown(): void
    {
        DB::table('charges')->where('charger_type', 'agency')->whereIn('charger_id', $this->agencies ?: [0])->delete();
        // the coin ledger is append-only (a trigger refuses a delete): its lines stay, as in AdminChargeRaceWritesOneLedgerLineTest
        DB::table('user_coin_logs')->whereIn('user_id', $this->users ?: [0])->delete();
        DB::table('agencies')->whereIn('id', $this->agencies ?: [0])->delete();
        DB::table('users')->whereIn('id', $this->users ?: [0])->delete();
        foreach (array_reverse($this->settings) as [$key, $before]) {
            $before === null
                ? DB::table('settings')->where('key', $key)->delete()
                : DB::table('settings')->where('key', $key)->update(['value' => $before]);
            foreach (['all_settings', $key, 'settings.' . $key] as $cached) {
                \Illuminate\Support\Facades\Cache::forget($cached);
            }
        }
        parent::tearDown();
    }

    private function setting(string $key, string $value): void
    {
        $this->settings[] = [$key, DB::table('settings')->where('key', $key)->value('value')];
        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'updated_at' => now(), 'created_at' => now()]);
        foreach (['all_settings', $key, 'settings.' . $key] as $cached) {
            \Illuminate\Support\Facades\Cache::forget($cached);
        }
    }

    private function user(int $coins): int
    {
        $id = (int) \App\Models\User::factory()->create(['coin_balance' => $coins, 'is_logout' => 0, 'earnings_transfer_enabled' => 0])->id;
        $this->users[] = $id;

        return $id;
    }

    /** @return array{0:int,1:int} the agent and his agency holding $coins */
    private function agency(int $coins): array
    {
        $agent = $this->user(5000);
        $id = (int) DB::table('agencies')->insertGetId(['name' => 'race-send-' . uniqid(), 'type' => 2, 'status' => 1, 'is_frozen' => 0, 'coins' => $coins, 'pending_coins' => 0, 'app_owner_id' => $agent, 'created_at' => now(), 'updated_at' => now()]);
        $this->agencies[] = $id;

        return [$agent, $id];
    }

    /** @return list<string> the two answers, sorted */
    private function race(int $agent, int $toA, int $toB, int $coins, string $doorA, string $doorB): array
    {
        $r = TwoProcessRace::run(base_path(self::WORKER), [$agent, $toA, $coins, $doorA], [$agent, $toB, $coins, $doorB], options: ['ready' => true, 'timeout' => 300])[0];
        foreach (['a', 'b'] as $side) {
            $this->assertFalse($r[$side]['timed_out'], "worker {$side} hung: " . $r[$side]['stderr']);
        }
        $answers = [trim($r['a']['out']), trim($r['b']['out'])];
        sort($answers);

        return $answers;
    }

    private function agencyRows(int $agencyId): int
    {
        return DB::table('charges')->where('charger_type', 'agency')->where('charger_id', $agencyId)->where('user_type', 'user')->count();
    }

    private function creditLines(int ...$users): int
    {
        return Schema::hasTable('f_wallet__coin_ledger') ? DB::table('f_wallet__coin_ledger')->whereIn('user_id', $users)->where('amount', '>', 0)->count() : -1;
    }

    /** @return array<string, array{0:string,1:string}> */
    public static function doorPairs(): array
    {
        return ['two old sends' => ['old', 'old'], 'an old send and a transfer of the agency' => ['old', 'new']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('doorPairs')]
    public function test_two_sends_at_once_from_coins_that_cover_one_land_once(string $doorA, string $doorB): void
    {
        [$agent, $agencyId] = $this->agency(100);
        $a = $this->user(0);
        $b = $this->user(0);

        $answers = $this->race($agent, $a, $b, 70, $doorA, $doorB);

        $this->assertSame('ok', $answers[1], json_encode($answers));
        $this->assertStringContainsString('balance not enough', $answers[0], 'the other is refused in words: ' . json_encode($answers));
        $this->assertSame(30, (int) DB::table('agencies')->where('id', $agencyId)->value('coins'), 'the agency is cut once, never below zero');
        $this->assertSame(70, (int) DB::table('users')->whereIn('id', [$a, $b])->sum('coin_balance'));
        $this->assertSame(1, $this->agencyRows($agencyId), 'one debit row of the agency');
        $this->assertSame(1, $this->creditLines($a, $b), 'one credit line');
        $this->assertSame(5000, (int) DB::table('users')->where('id', $agent)->value('coin_balance'), 'the agent\'s own coins never move');
    }

    public function test_two_sends_that_both_fit_both_land_each_with_its_own_row(): void
    {
        [$agent, $agencyId] = $this->agency(100);
        $a = $this->user(0);
        $b = $this->user(0);

        $this->assertSame(['ok', 'ok'], $this->race($agent, $a, $b, 40, 'old', 'old'));

        $this->assertSame(20, (int) DB::table('agencies')->where('id', $agencyId)->value('coins'));
        $this->assertSame(40, (int) DB::table('users')->where('id', $a)->value('coin_balance'));
        $this->assertSame(40, (int) DB::table('users')->where('id', $b)->value('coin_balance'));
        $this->assertSame(2, $this->agencyRows($agencyId), 'one debit row per send');
        $this->assertSame(2, $this->creditLines($a, $b));
        $this->assertSame(5000, (int) DB::table('users')->where('id', $agent)->value('coin_balance'));
    }
}

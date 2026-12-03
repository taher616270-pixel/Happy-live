<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Regression;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Wallet\Support\ConvertRates;
use Tests\Support\TwoProcessRace;
use Tests\TestCase;

/**
 * Two REAL processes (TwoProcessRace) send ten dollars each from ONE dollar pot (a pot of a kind a feature registered) that holds fifteen, through
 * ChargeRepoService::chargeFor, released together: exactly one of them goes through and the other is refused, the pot is cut ten (never past its balance),
 * and what the one that went through wrote is whole: one charge row and the coins of ten dollars at the receiver, and nothing of the refused one anywhere.
 * Committed rows (the processes are other connections): the test removes its own rows and puts the settings back.
 */
class ChargeForTwoProcessesOnePotTest extends TestCase
{
    private const WORKER = 'Modules/PaymentGateways/Tests/Support/charge_for_pot_race_worker.php';

    /** @var list<int> */
    private array $users = [];

    private ?string $savedPercent = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs real row locks (MySQL/MariaDB).');
        }
        foreach (['users_wallets', 'charges', 'user_coin_logs'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("`{$table}` missing in the test DB.");
            }
        }
        $this->savedPercent = DB::table('settings')->where('key', ConvertRates::key(ConvertRates::USER))->value('value');
        ConvertRates::set(ConvertRates::USER, 8000);
    }

    protected function tearDown(): void
    {
        if ($this->users !== []) {
            DB::table('charges')->whereIn('charger_id', $this->users)->delete();
            DB::table('user_coin_logs')->whereIn('user_id', $this->users)->delete();
            DB::table('users_wallets')->whereIn('user_id', $this->users)->delete();
            DB::table('users')->whereIn('id', $this->users)->delete();
        }
        $key = ConvertRates::key(ConvertRates::USER);
        $this->savedPercent === null ? DB::table('settings')->where('key', $key)->delete() : DB::table('settings')->where('key', $key)->update(['value' => $this->savedPercent]);
        \Illuminate\Support\Facades\Cache::forget('all_settings');
        parent::tearDown();
    }

    private function user(): int
    {
        return $this->users[] = (int) DB::table('users')->insertGetId(['name' => 'charge-for-race', 'uid' => 'CFR' . random_int(1000000, 9999999), 'type_user' => 0, 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_two_processes_send_ten_each_from_a_pot_of_fifteen_one_goes_through_and_the_other_is_refused(): void
    {
        $owner = $this->user();
        DB::table('users_wallets')->insert(['user_id' => $owner, 'balance' => 15, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
        [$actorA, $actorB, $receiverA, $receiverB] = [$this->user(), $this->user(), $this->user(), $this->user()];

        for ($round = 0; $round < 3; $round++) {
            DB::table('users_wallets')->where('user_id', $owner)->update(['cut_amount' => 0]);
            DB::table('charges')->whereIn('charger_id', [$actorA, $actorB])->delete();
            DB::table('user_coin_logs')->whereIn('user_id', [$receiverA, $receiverB])->delete();
            DB::table('users')->whereIn('id', [$receiverA, $receiverB])->update(['coin_balance' => 0]);

            $r = TwoProcessRace::run(base_path(self::WORKER), [$owner, $actorA, $receiverA, '10.00'], [$owner, $actorB, $receiverB, '10.00'], rounds: 1, options: ['ready' => true])[0];
            $answers = [trim((string) $r['a']['out']), trim((string) $r['b']['out'])];
            $done = array_values(array_filter($answers, fn (string $a) => $a === 'DONE'));
            $this->assertCount(1, $done, "round $round: " . json_encode([$answers, $r['a']['stderr'] ?? '', $r['b']['stderr'] ?? '']));
            $this->assertCount(1, array_filter($answers, fn (string $a) => str_starts_with($a, 'EXC')), "round $round: the other is refused, not deadlocked: " . json_encode($answers));

            $this->assertEquals(10, (float) DB::table('users_wallets')->where('user_id', $owner)->value('cut_amount'), "round $round: the pot is cut once");
            $this->assertSame(1, DB::table('charges')->whereIn('charger_id', [$actorA, $actorB])->count(), "round $round: one charge row");
            $this->assertSame(80000, (int) DB::table('users')->whereIn('id', [$receiverA, $receiverB])->sum('coin_balance'), "round $round: the coins of ten dollars at one receiver, none at the other");
            $this->assertSame(1, DB::table('user_coin_logs')->whereIn('user_id', [$receiverA, $receiverB])->count(), "round $round: one coin log line");
        }
    }
}

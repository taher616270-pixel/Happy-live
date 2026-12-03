<?php

namespace Modules\PaymentGateways\Tests\Feature\Wallet;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Support\TwoProcessRace;
use Tests\TestCase;

/**
 * Two admins deducting the SAME 100 coins from a user holding 100, at the same instant, in two real PHP processes (committed rows, no shared
 * connection): exactly one passes, the balance ends at 0 (never negative), and the ledger holds exactly one burn_adjust line.
 * Two increases of 40 at once both land: 2 ledger lines, mint_paid, and the balance is the sum.
 */
class AdminChargeRaceWritesOneLedgerLineTest extends TestCase
{
    use ProvisionsAdminRbac;

    private int $adminId = 0;
    private int $userId = 0;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('this guard needs MySQL row locks; point DB_DATABASE at a migrated MySQL/MariaDB database.');
        }
        $this->adminId = (int) DB::table('admin_users')->insertGetId([
            'email' => 'acrace_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'acrace', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']), 'user_id' => $this->adminId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->userId = (int) \App\Models\User::factory()->create(['coin_balance' => 100, 'is_logout' => 0])->id;
    }

    protected function tearDown(): void
    {
        DB::table('charge_invoices')->where('user_id', $this->userId)->delete();
        DB::table('charges')->where('user_id', $this->userId)->where('charger_id', $this->adminId)->delete();
        DB::table('user_coin_logs')->where('user_id', $this->userId)->delete();
        DB::table('users')->where('id', $this->userId)->delete();
        DB::table('admin_role_users')->where('user_id', $this->adminId)->delete();
        DB::table('admin_users')->where('id', $this->adminId)->delete();
        parent::tearDown();
    }

    /** @return array{0:string,1:string} */
    private function race(string $type, int $amount, ?string $key = null): array
    {
        $args = [$this->adminId, $this->userId, $type, $amount];
        if ($key !== null) {
            $args[] = $key;
        }
        $r = TwoProcessRace::run(base_path('Modules/PaymentGateways/Tests/Support/admin_charge_race_worker.php'), $args, $args, options: ['ready' => true, 'timeout' => 300])[0];
        foreach (['a', 'b'] as $side) {
            $this->assertFalse($r[$side]['timed_out'], "worker {$side} never finished. " . $r[$side]['stderr']);
            $this->assertNotSame('NOGATE', $r[$side]['out'], "worker {$side} found no gate: not a race. " . $r[$side]['stderr']);
        }
        $outs = [$r['a']['out'], $r['b']['out']];
        sort($outs);

        return $outs;
    }

    private function ledgerLines(): array
    {
        return DB::table('f_wallet__coin_ledger')->where('user_id', $this->userId)->orderBy('id')->get()->all();
    }

    public function test_two_parallel_deductions_of_the_whole_balance_pass_once(): void
    {
        $outs = $this->race('decrement', 100);

        $this->assertSame(['ok', 'refused'], $outs, 'exactly one deduction passes: ' . implode(',', $outs));
        $this->assertSame(0, (int) DB::table('users')->where('id', $this->userId)->value('coin_balance'));
        $lines = $this->ledgerLines();
        $this->assertCount(1, $lines);
        $this->assertSame('burn_adjust', $lines[0]->class);
        $this->assertSame(-100, (int) $lines[0]->amount);
        $this->assertSame(1, DB::table('charges')->where('user_id', $this->userId)->count());
    }

    public function test_two_parallel_increases_both_land_with_one_line_each(): void
    {
        $outs = $this->race('increment', 40);

        $this->assertSame(['ok', 'ok'], $outs);
        $this->assertSame(180, (int) DB::table('users')->where('id', $this->userId)->value('coin_balance'));
        $lines = $this->ledgerLines();
        $this->assertCount(2, $lines);
        $this->assertSame([140, 180], collect($lines)->pluck('balance_after')->map(fn ($v) => (int) $v)->sort()->values()->all());
    }

    public function test_two_parallel_presses_with_the_same_key_move_and_write_once(): void
    {
        $outs = $this->race('increment', 40, 'racekey1');

        $this->assertSame(['ok', 'ok'], $outs, 'both are told it is done: one did it, one is the repeat');
        $this->assertSame(140, (int) DB::table('users')->where('id', $this->userId)->value('coin_balance'));
        $this->assertCount(1, $this->ledgerLines());
        $this->assertSame(1, DB::table('charges')->where('user_id', $this->userId)->count(), 'the charge row is written once');
        $this->assertSame(1, DB::table('charge_invoices')->where('user_id', $this->userId)->count());
    }

    public function test_two_parallel_deductions_with_the_same_key_move_once(): void
    {
        $outs = $this->race('decrement', 100, 'racekey2');

        $this->assertSame(['ok', 'ok'], $outs);
        $this->assertSame(0, (int) DB::table('users')->where('id', $this->userId)->value('coin_balance'));
        $this->assertCount(1, $this->ledgerLines());
        $this->assertSame(1, DB::table('charges')->where('user_id', $this->userId)->count());
    }
}

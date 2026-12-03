<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\PaymentGateways\Services\HeldOrderDelivery;
use Modules\Wallet\Entities\CoinLog;
use Tests\TestCase;

/**
 * Real processes, real connections, committed rows (no transaction wrapper): presses of "Deliver" landing at the same instant on one held order
 * credit the buyer once. The row lock on the coin_logs row is the first guard against a double credit, so the test holds that very row from a third
 * connection until every press is waiting on it (read from the server), then lets them go: without the lock they would not wait, and would all
 * read the same held order. The losers must answer already-released (NOT_HELD), never failed. Needs this run to be the only one on its database.
 */
final class HeldOrderRaceTest extends TestCase
{
    private ?int $userId = null;

    private ?int $orderId = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs real row locks (MySQL/MariaDB).');
        }
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        if ($this->orderId !== null) {
            DB::table(HeldOrderDelivery::LOG_TABLE)->where('coin_log_id', $this->orderId)->delete();
            try {
                DB::table('coin_logs')->where('id', $this->orderId)->delete();
            } catch (\Throwable) {
            }
        }
        if ($this->userId !== null) {
            // the coin ledger is history (a trigger refuses its delete), so its lines and the buyer they name stay: a throw-away user of a test database
            foreach (['user_coin_logs', 'charge_totals'] as $table) {
                if (Schema::hasTable($table)) {
                    try {
                        DB::table($table)->where('user_id', $this->userId)->delete();
                    } catch (\Throwable) {
                    }
                }
            }
            try {
                DB::table('users')->where('id', $this->userId)->delete();
            } catch (\Throwable) {
            }
        }
        parent::tearDown();
    }

    public function test_presses_at_the_same_instant_deliver_the_order_once_and_the_others_find_it_delivered(): void
    {
        $user = User::withoutEvents(fn () => User::create([
            'name' => 'heldrace-' . Str::random(6), 'email' => Str::uuid() . '@example.test', 'uid' => (string) random_int(1_000_000, 9_999_999), 'coin_balance' => 0,
        ]));
        $this->userId = (int) $user->id;
        $this->orderId = (int) CoinLog::create([
            'obtained_coins' => 600, 'user_id' => $user->id, 'user_type' => User::class, 'method' => 'stripe', 'donor_id' => 0, 'donor_type' => 0,
            'status' => 0, 'trx' => 'heldrace-' . Str::random(12), 'paid_usd' => 6, 'pending_reason' => HeldOrderDelivery::REASON,
        ])->id;

        // a third connection (this one) holds the order row, so every press has to queue on it
        DB::beginTransaction();
        DB::table('coin_logs')->where('id', $this->orderId)->lockForUpdate()->first();

        $workers = 4;
        $worker = base_path('Modules/PaymentGateways/Tests') . DIRECTORY_SEPARATOR . 'Concurrency' . DIRECTORY_SEPARATOR . 'HeldOrder' . DIRECTORY_SEPARATOR . 'worker.php';
        $startAt = microtime(true) + 6.0;
        $procs = [];
        for ($i = 0; $i < $workers; $i++) {
            $p = proc_open([PHP_BINARY, $worker, DB::getDatabaseName(), (string) $this->orderId, (string) (900 + $i), (string) $startAt], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            $this->assertIsResource($p);
            fclose($pipes[0]);
            $procs[] = [$p, $pipes];
        }

        $waiting = 0;
        $until = microtime(true) + 45;
        while (microtime(true) < $until) {
            $waiting = (int) DB::selectOne("SELECT COUNT(*) AS c FROM information_schema.innodb_trx WHERE trx_state = 'LOCK WAIT'")->c;
            if ($waiting >= $workers) {
                break;
            }
            usleep(200_000);
        }
        DB::rollBack();

        $answers = [];
        foreach ($procs as $i => [$p, $pipes]) {
            $out = trim((string) stream_get_contents($pipes[1]));
            $err = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $this->assertSame(0, proc_close($p), "worker[{$i}]: {$err}");
            $answers[] = $out;
        }

        $this->assertSame($workers, $waiting, 'every press waited on the order row lock (without the lock they do not wait)');
        $this->assertSame(1, count(array_keys($answers, HeldOrderDelivery::DELIVERED, true)), 'one press delivers: ' . json_encode($answers));
        $this->assertSame($workers - 1, count(array_keys($answers, HeldOrderDelivery::NOT_HELD, true)), 'the others find it delivered, not failed: ' . json_encode($answers));
        $this->assertSame(600, (int) DB::table('users')->where('id', $user->id)->value('coin_balance'), 'one credit, never two');
        $this->assertSame(1, (int) DB::table('coin_logs')->where('id', $this->orderId)->value('status'));
        $rows = DB::table(HeldOrderDelivery::LOG_TABLE)->where('coin_log_id', $this->orderId)->pluck('result')->all();
        sort($rows);
        $this->assertSame(['already_released', 'already_released', 'already_released', 'ok'], $rows);
    }
}

<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature;

use App\Models\User;
use App\Services\Notifications\Notifier;
use Illuminate\Database\Events\TransactionCommitting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\PaymentGateways\Services\HeldOrderDelivery;
use Modules\Wallet\Entities\CoinLog;
use Tests\TestCase;

/**
 * A delivery whose COMMIT does not happen: the server aborts the transaction (a deadlock victim, a failover) after the credit and its ok row were
 * written and before the commit. Real committed rows, no test transaction around it: the listener of the commit rolls the server transaction back and
 * throws, which is what such an abort looks like to the press. The press must tell this from a throw AFTER a commit by what is stored, not by the
 * throw: only its own ok row together with a paid order means the coins were delivered.
 */
final class HeldOrderCommitAbortedTest extends TestCase
{
    /** @var list<array> */
    private array $told = [];

    private ?int $userId = null;

    private ?int $orderId = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs a real server transaction (MySQL/MariaDB).');
        }
        $this->told = [];
        $told = &$this->told;
        $this->app->instance(Notifier::class, new class($told) extends Notifier {
            public function __construct(private array &$told) {}

            public function deliver(string $event, mixed $to, array $vars = [], array $opts = []): array
            {
                $this->told[] = ['event' => $event, 'to' => $to];

                return ['push' => 1, 'in_app' => 1, 'panel' => 0, 'email' => 0, 'skipped' => null];
            }
        });

        $user = User::withoutEvents(fn () => User::create([
            'name' => 'heldabort-' . Str::random(6), 'email' => Str::uuid() . '@example.test', 'uid' => (string) random_int(1_000_000, 9_999_999), 'coin_balance' => 0,
        ]));
        $this->userId = (int) $user->id;
        $this->orderId = (int) CoinLog::create([
            'obtained_coins' => 600, 'user_id' => $user->id, 'user_type' => User::class, 'method' => 'stripe', 'donor_id' => 0, 'donor_type' => 0,
            'status' => 0, 'trx' => 'heldabort-' . Str::random(12), 'paid_usd' => 6, 'pending_reason' => HeldOrderDelivery::REASON,
        ])->id;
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
                // a ledger line names the buyer: a throw-away user of a test database stays
            }
        }
        parent::tearDown();
    }

    /** the server aborts the delivery's transaction at its commit; $afterAbort then runs on the committed state, before the press looks at it */
    private function abortTheCommit(?\Closure $afterAbort = null): string
    {
        $done = false;
        Event::listen(TransactionCommitting::class, function () use (&$done, $afterAbort) {
            if ($done) {
                return;
            }
            $done = true;
            $okRowId = (int) DB::table(HeldOrderDelivery::LOG_TABLE)->where('coin_log_id', $this->orderId)->where('result', 'ok')->max('id');
            DB::getPdo()->rollBack();
            if ($afterAbort) {
                $afterAbort($okRowId);
            }
            throw new \RuntimeException('the server aborted the transaction');
        });

        return (new HeldOrderDelivery())->deliver($this->orderId, 901);
    }

    private function balance(): int
    {
        return (int) DB::table('users')->where('id', $this->userId)->value('coin_balance');
    }

    private function orderStatus(): int
    {
        return (int) DB::table('coin_logs')->where('id', $this->orderId)->value('status');
    }

    private function results(): array
    {
        return DB::table(HeldOrderDelivery::LOG_TABLE)->where('coin_log_id', $this->orderId)->orderBy('id')->pluck('result')->all();
    }

    public function test_an_aborted_commit_is_a_failure_that_moved_nothing(): void
    {
        $answer = $this->abortTheCommit();

        $this->assertSame(HeldOrderDelivery::FAILED, $answer);
        $this->assertSame(0, $this->balance(), 'the credit went with the transaction');
        $this->assertSame(0, $this->orderStatus(), 'the order is still held');
        $this->assertSame([], $this->told, 'nobody is told');
        $this->assertSame(['failed'], $this->results(), 'the press leaves its failed row');
    }

    public function test_an_ok_row_with_the_order_still_unpaid_is_not_a_delivery(): void
    {
        // the ok row of this press is on the server (written again where the abort cannot take it) but the order is not paid
        $answer = $this->abortTheCommit(function (int $okRowId) {
            DB::table(HeldOrderDelivery::LOG_TABLE)->insert(['id' => $okRowId, 'coin_log_id' => $this->orderId, 'admin_id' => 901, 'coins' => 600, 'result' => 'ok', 'created_at' => now()]);
        });

        $this->assertSame(HeldOrderDelivery::FAILED, $answer);
        $this->assertSame(0, $this->balance());
        $this->assertSame(0, $this->orderStatus());
        $this->assertSame([], $this->told);
    }

    public function test_a_paid_order_without_this_presses_ok_row_is_not_this_presses_delivery(): void
    {
        // after the abort someone else delivered the order (their ok row, the order paid): this press did not
        $answer = $this->abortTheCommit(function () {
            DB::table(HeldOrderDelivery::LOG_TABLE)->insert(['coin_log_id' => $this->orderId, 'admin_id' => 7, 'coins' => 600, 'result' => 'ok', 'created_at' => now()]);
            DB::table('coin_logs')->where('id', $this->orderId)->update(['status' => 1, 'pending_reason' => null]);
        });

        $this->assertSame(HeldOrderDelivery::FAILED, $answer);
        $this->assertSame([], $this->told, 'the buyer is told by the press that delivered, not by this one');
        $this->assertSame(0, $this->balance(), 'this press added nothing');
    }

    public function test_a_row_with_this_presses_id_that_is_not_an_ok_row_is_not_a_delivery(): void
    {
        // the order is paid and a row with the press's id is there, but it says failed: not the ok row of a delivery
        $answer = $this->abortTheCommit(function (int $okRowId) {
            DB::table(HeldOrderDelivery::LOG_TABLE)->insert(['id' => $okRowId, 'coin_log_id' => $this->orderId, 'admin_id' => 901, 'coins' => 600, 'result' => 'failed', 'reason' => 'x', 'created_at' => now()]);
            DB::table('coin_logs')->where('id', $this->orderId)->update(['status' => 1, 'pending_reason' => null]);
        });

        $this->assertSame(HeldOrderDelivery::FAILED, $answer);
        $this->assertSame([], $this->told);
        $this->assertSame(0, $this->balance());
    }

    public function test_a_paid_order_with_no_ok_row_at_all_is_not_a_delivery(): void
    {
        // the order is paid after the abort but no ok row of any press exists
        $answer = $this->abortTheCommit(function () {
            DB::table('coin_logs')->where('id', $this->orderId)->update(['status' => 1, 'pending_reason' => null]);
        });

        $this->assertSame(HeldOrderDelivery::FAILED, $answer);
        $this->assertSame([], $this->told);
        $this->assertSame(0, $this->balance());
    }
}

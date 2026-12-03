<?php

declare(strict_types=1);

namespace Modules\Gifts\Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\Gifts\Entities\Gift;
use Modules\Gifts\Services\GiftPayment;
use Modules\Gifts\Services\UpdateUserWhenSendGift;
use Modules\Wallet\Exceptions\NotInfMoneyException;
use Modules\Wallet\Jobs\LogUserCoinProfit;
use Tests\Support\TwoProcessRace;
use Tests\TestCase;

/**
 * The coins of a gift leave the sender through the wallet's debit statement and the coin ledger hears of it: the ledger pair (type gifts, the
 * balance after) and the history line (the gift type's own queued, merged line, booked once per tap) are written in the same transaction as the
 * balance, and the month's sent counter moves with it. A refusal writes nothing and leaves the balance as it was; a failure after the debit takes
 * everything back; two parallel sends over a balance that covers one take it once. Real committed rows (no DatabaseTransactions), so two real PHP
 * processes can race.
 */
class GiftCoinDebitThroughTheLedgerTest extends TestCase
{
    /** @var list<int> */
    private array $users = [];

    /** @var list<int> */
    private array $gifts = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs MySQL row locks');
        }
    }

    protected function tearDown(): void
    {
        DB::table('user_coin_logs')->whereIn('user_id', $this->users)->delete();
        DB::table('users')->whereIn('id', $this->users)->delete();
        DB::table('gifts')->whereIn('id', $this->gifts)->delete();
        parent::tearDown();
    }

    private function sender(int $coins): User
    {
        $u = User::factory()->create(['notification_id' => null]);
        DB::table('users')->where('id', $u->id)->update(['coin_balance' => $coins, 'monthly_diamond_send' => 0]);
        $this->users[] = (int) $u->id;

        return $u->fresh();
    }

    private function gift(int $price): Gift
    {
        $g = Gift::factory()->create(['name' => 'QA-DEBIT-' . uniqid(), 'price' => $price, 'type' => 2, 'vip_level' => 0, 'enable' => 1]);
        $this->gifts[] = (int) $g->id;

        return $g;
    }

    private function balance(User $u): int
    {
        return (int) DB::table('users')->where('id', $u->id)->value('coin_balance');
    }

    private function month(User $u): int
    {
        return (int) DB::table('users')->where('id', $u->id)->value('monthly_diamond_send');
    }

    private function legs(User $u): array
    {
        return DB::table('f_wallet__coin_ledger')->where('user_id', $u->id)->where('legacy_type', 'gifts')->orderBy('id')->get()->all();
    }

    private function pay(User $u, Gift $g, int $units = 1): void
    {
        DB::transaction(fn () => (new GiftPayment(new UpdateUserWhenSendGift()))->charge($u, $g, 'coins', $units, (int) $g->price * $units));
    }

    public function test_a_coin_gift_writes_the_ledger_pair_with_the_balance_after_and_the_history_line(): void
    {
        Queue::fake();
        $u = $this->sender(1000);
        $g = $this->gift(30);

        $this->pay($u, $g, 3);

        $this->assertSame(910, $this->balance($u));
        $legs = $this->legs($u);
        $this->assertCount(1, $legs, 'the sender\'s leg of the ledger pair');
        $this->assertEquals(-90, $legs[0]->amount);
        $this->assertEquals(910, $legs[0]->balance_after);
        Queue::assertPushed(LogUserCoinProfit::class, 1);
        $this->assertSame(90, $this->month($u));
    }

    public function test_every_tap_is_its_own_spend(): void
    {
        Queue::fake();
        $u = $this->sender(500);
        $g = $this->gift(10);

        $this->pay($u, $g);
        $this->pay($u, $g);
        $this->pay($u, $g);

        $this->assertSame(470, $this->balance($u));
        $this->assertCount(3, $this->legs($u));
        Queue::assertPushed(LogUserCoinProfit::class, 3);
        $this->assertSame(30, $this->month($u));
    }

    public function test_a_balance_that_does_not_cover_it_is_refused_with_the_numbers_and_writes_nothing(): void
    {
        Queue::fake();
        $u = $this->sender(50);
        $g = $this->gift(80);

        try {
            $this->pay($u, $g);
            $this->fail('the send was not refused');
        } catch (NotInfMoneyException $e) {
            $this->assertSame(80, $e->required);
            $this->assertSame(50, $e->available);
        }

        $this->assertSame(50, $this->balance($u));
        $this->assertSame([], $this->legs($u));
        Queue::assertNothingPushed();
        $this->assertSame(0, $this->month($u));
    }

    public function test_a_failure_after_the_debit_takes_the_coins_the_lines_and_the_counter_back(): void
    {
        Queue::fake();
        $u = $this->sender(200);
        $g = $this->gift(40);

        try {
            DB::transaction(function () use ($u, $g) {
                (new GiftPayment(new UpdateUserWhenSendGift()))->charge($u, $g, 'coins', 1, 40);
                throw new \RuntimeException('the gift row could not be written');
            });
        } catch (\RuntimeException) {
        }

        $this->assertSame(200, $this->balance($u));
        $this->assertSame([], $this->legs($u));
        Queue::assertNothingPushed();
        $this->assertSame(0, $this->month($u));
    }

    /** the history line the send queued: [user, amount_before, amount, type, item name] read from the job itself */
    private function queuedLines(): array
    {
        $lines = [];
        foreach (Queue::pushed(LogUserCoinProfit::class) as $job) {
            $lines[] = (function () {
                return [(int) $this->userId, (float) $this->amountBefore, (float) $this->amount, (string) $this->type, (string) $this->itemName];
            })->call($job);
        }

        return $lines;
    }

    public function test_the_history_line_carries_the_balance_before_a_negative_amount_and_the_gift_name(): void
    {
        Queue::fake();
        $u = $this->sender(500);

        (new UpdateUserWhenSendGift())->send(120, $u, 'Rose QA');

        $this->assertSame([[(int) $u->id, 500.0, -120.0, 'gifts', 'Rose QA']], $this->queuedLines());
    }

    public function test_the_lines_follow_the_row_not_a_stale_model(): void
    {
        Queue::fake();
        $u = $this->sender(500);
        DB::table('users')->where('id', $u->id)->update(['coin_balance' => 900]);

        (new UpdateUserWhenSendGift())->send(100, $u, 'x');

        $this->assertSame(800, $this->balance($u));
        $this->assertSame([[(int) $u->id, 900.0, -100.0, 'gifts', 'x']], $this->queuedLines());
        $this->assertEquals(800, $this->legs($u)[0]->balance_after);
        $this->assertSame(800, (int) $u->coin_balance, 'the model the caller keeps is in step with the row');
    }

    public function test_send_alone_without_an_outer_transaction_is_atomic(): void
    {
        Queue::fake();
        $u = $this->sender(500);
        $armed = true;
        DB::listen(function ($q) use (&$armed) {
            if ($armed && str_contains($q->sql, 'monthly_diamond_send')) {
                throw new \RuntimeException('boom after the month counter');
            }
        });

        try {
            (new UpdateUserWhenSendGift())->send(100, $u, 'x');
            $this->fail('the failure did not reach the caller');
        } catch (\RuntimeException) {
        } finally {
            $armed = false;
        }

        $this->assertSame(500, $this->balance($u), 'the debit goes back with the failed send');
        $this->assertSame([], $this->legs($u));
        Queue::assertNothingPushed();
    }

    public function test_a_negative_total_never_mints_and_a_zero_one_writes_nothing(): void
    {
        Queue::fake();
        $u = $this->sender(500);

        try {
            (new UpdateUserWhenSendGift())->send(-100, $u, 'x');
            $this->fail('a negative total was accepted');
        } catch (NotInfMoneyException) {
        }
        (new UpdateUserWhenSendGift())->send(0, $u, 'x');

        $this->assertSame(500, $this->balance($u));
        $this->assertSame([], $this->legs($u));
        Queue::assertNothingPushed();
    }

    public function test_a_deleted_sender_cannot_pay(): void
    {
        $u = $this->sender(500);
        DB::table('users')->where('id', $u->id)->update(['deleted_at' => now()]);

        try {
            (new UpdateUserWhenSendGift())->send(100, $u, 'x');
            $this->fail('a deleted account paid');
        } catch (NotInfMoneyException) {
        }

        $this->assertSame(500, $this->balance($u));
        $this->assertSame([], $this->legs($u));
    }

    public function test_two_parallel_sends_over_a_balance_for_one_take_it_once(): void
    {
        $g = $this->gift(100);

        for ($round = 0; $round < 3; $round++) {
            $u = $this->sender(100);
            $args = [$u->id, $g->id, 1, 100];
            $r = TwoProcessRace::run(__DIR__ . '/../Support/coin_send_race_worker.php', $args, $args, 1, ['ready' => true])[0];
            $outs = [trim($r['a']['out']), trim($r['b']['out'])];
            $why = 'round ' . $round . ': ' . json_encode([$outs, $r['a']['stderr'] ?? '', $r['b']['stderr'] ?? '']);

            $this->assertSame(1, count(array_filter($outs, fn ($o) => $o === 'ok')), "exactly one send is paid: {$why}");
            $this->assertSame(1, count(array_filter($outs, fn ($o) => str_starts_with($o, 'refused'))), "the other is refused: {$why}");
            $this->assertSame(0, $this->balance($u), $why);
            $this->assertCount(1, $this->legs($u), $why);
            $this->assertSame(100, $this->month($u), $why);
        }
    }

    public function test_two_parallel_sends_over_a_balance_for_both_take_both_without_a_deadlock(): void
    {
        $g = $this->gift(100);

        for ($round = 0; $round < 3; $round++) {
            $u = $this->sender(250);
            $args = [$u->id, $g->id, 1, 100];
            $r = TwoProcessRace::run(__DIR__ . '/../Support/coin_send_race_worker.php', $args, $args, 1, ['ready' => true])[0];
            $outs = [trim($r['a']['out']), trim($r['b']['out'])];
            $why = 'round ' . $round . ': ' . json_encode([$outs, $r['a']['stderr'] ?? '', $r['b']['stderr'] ?? '']);

            $this->assertSame(['ok', 'ok'], $outs, $why);
            $this->assertSame(50, $this->balance($u), $why);
            $this->assertCount(2, $this->legs($u), $why);
            $this->assertSame(200, $this->month($u), $why);
        }
    }
}

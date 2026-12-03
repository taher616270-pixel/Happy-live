<?php

namespace Modules\Gifts\Tests\Feature;

use Modules\Gifts\Services\GiftPayment;
use Modules\Gifts\Services\UpdateUserWhenSendGift;
use Modules\Gifts\Exceptions\GiftNotSendableException;
use Modules\Gifts\Entities\Gift;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\TwoProcessRace;
use Tests\TestCase;

/**
 * backend issue #936: a bag send could take more units than the bag held.
 *
 * The friendly pre-check (GiftPayment::assertAffordable) read the bag without a lock, and the charge
 * (UpdateUserWhenSendGift::sendFromBagAndRemoveGift) locked the row but only asked `quantity > 0` before doing
 * `quantity -= number` - a negative result was simply deleted. Two sends of 2 from a bag of 3, released together,
 * both passed the pre-check, both charged, and 4 units were sent (and credited to the receiver as diamonds) out of 3.
 * Measured by the money review on MariaDB, 2026-10-09: both ok, 4 of 3 sent, row deleted, 40 diamonds credited.
 *
 * On top of that the bag can hold several rows for one (user, gift) - every reward another feature grants inserts its own - and
 * both the pre-check and the charge looked at ONE row, so a sender owning 1 + 2 was refused a send of 2.
 *
 * Real committed rows and two real PHP processes (no DatabaseTransactions: one connection would hide the race).
 */
class BagSendRefusesOversellUnderRaceTest extends TestCase
{
    /** @var list<int> */
    private array $users = [];
    /** @var list<int> */
    private array $gifts = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('this guard needs MySQL row locks; point DB_DATABASE at a migrated MySQL/MariaDB database.');
        }
        foreach (['users', 'gifts', 'user_gifts'] as $t) {
            if (! Schema::hasTable($t)) {
                $this->fail("table {$t} is missing in the test database: run php artisan migrate against it.");
            }
        }
    }

    protected function tearDown(): void
    {
        DB::table('user_gifts')->whereIn('user_id', $this->users)->delete();
        DB::table('gift_logs')->whereIn('sender_id', $this->users)->delete();
        DB::table('users')->whereIn('id', $this->users)->delete();
        DB::table('gifts')->whereIn('id', $this->gifts)->delete();
        parent::tearDown();
    }

    // ───────────────────────────── fixtures ─────────────────────────────

    private function sender(): User
    {
        $u = User::factory()->create(['notification_id' => null]);
        DB::table('users')->where('id', $u->id)->update(['coin_balance' => 0, 'total_diamond_send' => 0, 'monthly_diamond_send' => 0]);
        $this->users[] = $u->id;

        return $u->fresh();
    }

    private function gift(int $price = 10): Gift
    {
        $g = Gift::factory()->create(['name' => 'QA-936', 'price' => $price, 'type' => 2, 'vip_level' => 0, 'enable' => 1]);
        $this->gifts[] = $g->id;

        return $g;
    }

    /** One bag row. `expire` is days from created_at, 0 = never. */
    private function bagRow(User $user, Gift $gift, int $quantity, int $expireDays = 0, ?\DateTimeInterface $createdAt = null): int
    {
        return (int) DB::table('user_gifts')->insertGetId([
            'user_id'    => $user->id,
            'gift_id'    => $gift->id,
            'quantity'   => $quantity,
            'expire'     => $expireDays,
            'created_at' => $createdAt ?? now(),
            'updated_at' => now(),
        ]);
    }

    /** @return list<int> quantities left, by row id */
    private function bagLeft(User $user, Gift $gift): array
    {
        return DB::table('user_gifts')->where('user_id', $user->id)->where('gift_id', $gift->id)
            ->orderBy('id')->pluck('quantity')->map(fn ($q) => (int) $q)->all();
    }

    private function diamondsSent(User $user): int
    {
        return (int) DB::table('users')->where('id', $user->id)->value('monthly_diamond_send');
    }

    private function sendFromBag(User $user, Gift $gift, int $units): void
    {
        $payment = new GiftPayment(new UpdateUserWhenSendGift());
        $total = (int) $gift->price * $units;
        $payment->assertAffordable($user, $gift, 'bag', $units, $total);
        $payment->assertVipAllowed($user, $gift, 'bag', $units);
        $payment->charge($user, $gift, 'bag', $units, $total);
    }

    /** @return array{0: string, 1: string} the last line each process printed */
    private function race(User $user, Gift $gift, int $units): array
    {
        $args = [$user->id, $gift->id, $units, (int) $gift->price * $units];
        $r = TwoProcessRace::run(__DIR__ . '/../Support/bag_send_race_worker.php', $args, $args, 1, ['ready' => true])[0];

        foreach (['a', 'b'] as $side) {
            $this->assertSame(0, $r[$side]['exit'], "worker {$side} did not exit cleanly: " . $r[$side]['stderr']);
            $this->assertFalse($r[$side]['timed_out'], "worker {$side} timed out");
        }

        return [$r['a']['out'], $r['b']['out']];
    }

    // ───────────────────────────── the race ─────────────────────────────

    public function test_two_simultaneous_sends_of_2_from_a_bag_of_3_send_exactly_2(): void
    {
        $gift = $this->gift(10);

        for ($round = 0; $round < 3; $round++) {
            $sender = $this->sender();
            $this->bagRow($sender, $gift, 3);

            $outs = $this->race($sender, $gift, 2);
            $why = 'round ' . $round . ': ' . json_encode($outs);

            $this->assertSame(1, count(array_filter($outs, fn ($o) => $o === 'ok:2')), "exactly one send goes through: {$why}");
            $this->assertSame(
                1,
                count(array_filter($outs, fn ($o) => $o === 'refused:charge:Not enough gifts in your bag')),
                "the other is refused with the bag message, not sent: {$why}"
            );
            $this->assertSame([1], $this->bagLeft($sender, $gift), "3 - 2 = 1 unit left, never a deleted row: {$why}");
            $this->assertSame(20, $this->diamondsSent($sender), "one send of 2 x 10 was booked, not two: {$why}");
        }
    }

    // ───────────────────────────── several rows ─────────────────────────────

    public function test_a_bag_of_1_plus_2_can_send_2_and_takes_the_soonest_expiring_row_first(): void
    {
        $sender = $this->sender();
        $gift = $this->gift(10);
        $never = $this->bagRow($sender, $gift, 2, 0);
        $soon = $this->bagRow($sender, $gift, 1, 30);

        $this->sendFromBag($sender, $gift, 2);

        $this->assertSame(
            [$never => 1],
            DB::table('user_gifts')->where('user_id', $sender->id)->pluck('quantity', 'id')->map(fn ($q) => (int) $q)->all(),
            "the expiring unit (row {$soon}) went first and its emptied row is gone; one came off the never-expiring row"
        );
        $this->assertSame(20, $this->diamondsSent($sender));
    }

    /**
     * Insertion order (id) is deliberately NOT expiry order here: the never-expiring row is the oldest, the
     * row that expires in 2 days sits between, the 10-day row is the newest. Consumption follows expiry -
     * soonest first, never-expiring last - whatever the ids say.
     */
    public function test_rows_are_consumed_soonest_expiring_first_and_never_expiring_last_regardless_of_id(): void
    {
        $sender = $this->sender();
        $gift = $this->gift(10);
        $never = $this->bagRow($sender, $gift, 1, 0);
        $soon = $this->bagRow($sender, $gift, 1, 2);
        $later = $this->bagRow($sender, $gift, 1, 10);
        $left = fn () => DB::table('user_gifts')->where('user_id', $sender->id)->pluck('quantity', 'id')->map(fn ($q) => (int) $q)->all();

        $this->sendFromBag($sender, $gift, 1);
        $this->assertSame([$never => 1, $later => 1], $left(), 'the 2-day row goes first');

        $this->sendFromBag($sender, $gift, 1);
        $this->assertSame([$never => 1], $left(), 'then the 10-day row');

        $this->sendFromBag($sender, $gift, 1);
        $this->assertSame([], $left(), 'the never-expiring row last');
        $this->assertSame(30, $this->diamondsSent($sender));
    }

    /** The friendly check refuses on its own, before the charge is ever entered: nothing moves. */
    public function test_the_pre_check_refuses_a_send_the_bag_cannot_cover_before_anything_moves(): void
    {
        $sender = $this->sender();
        $gift = $this->gift(10);
        $this->bagRow($sender, $gift, 1);

        $payment = new GiftPayment(new UpdateUserWhenSendGift());

        try {
            $payment->assertAffordable($sender, $gift, 'bag', 2, 20);
            $this->fail('1 unit in the bag cannot pay for 2');
        } catch (GiftNotSendableException $e) {
            $this->assertSame('Not enough gifts in your bag', $e->getMessage());
        }

        $this->assertSame([1], $this->bagLeft($sender, $gift), 'the pre-check moves no unit');
        $this->assertSame(0, $this->diamondsSent($sender), 'the pre-check books nothing');
        $this->assertSame(0, (int) DB::table('users')->where('id', $sender->id)->value('monthly_diamond_send'));
    }

    public function test_a_bag_of_1_plus_2_refuses_a_send_of_4_and_changes_nothing(): void
    {
        $sender = $this->sender();
        $gift = $this->gift(10);
        $this->bagRow($sender, $gift, 1);
        $this->bagRow($sender, $gift, 2);

        try {
            $this->sendFromBag($sender, $gift, 4);
            $this->fail('4 units out of a bag of 3 must be refused');
        } catch (GiftNotSendableException $e) {
            $this->assertSame('Not enough gifts in your bag', $e->getMessage());
        }

        $this->assertSame([1, 2], $this->bagLeft($sender, $gift));
        $this->assertSame(0, $this->diamondsSent($sender));
    }

    public function test_an_expired_row_does_not_count(): void
    {
        $sender = $this->sender();
        $gift = $this->gift(10);
        $this->bagRow($sender, $gift, 5, 1, now()->subDays(2));
        $this->bagRow($sender, $gift, 1, 0);

        try {
            $this->sendFromBag($sender, $gift, 2);
            $this->fail('5 expired + 1 live units cannot pay for 2');
        } catch (GiftNotSendableException $e) {
            $this->assertSame('Not enough gifts in your bag', $e->getMessage());
        }

        $this->assertSame([5, 1], $this->bagLeft($sender, $gift));
    }

    public function test_the_pre_check_counts_every_row_not_just_the_first(): void
    {
        $sender = $this->sender();
        $gift = $this->gift(10);
        $this->bagRow($sender, $gift, 1);
        $this->bagRow($sender, $gift, 2);

        $payment = new GiftPayment(new UpdateUserWhenSendGift());
        $payment->assertAffordable($sender, $gift, 'bag', 3, 30);
        $payment->assertVipAllowed($sender, $gift, 'bag', 3);
        $this->addToAssertionCount(1);

        $this->expectException(GiftNotSendableException::class);
        $payment->assertAffordable($sender, $gift, 'bag', 4, 40);
    }

    public function test_the_charge_alone_refuses_the_second_send_of_2_from_a_bag_of_3(): void
    {
        $sender = $this->sender();
        $gift = $this->gift(10);
        $this->bagRow($sender, $gift, 2, 5);
        $this->bagRow($sender, $gift, 1, 0);
        $charge = new UpdateUserWhenSendGift();

        $charge->sendFromBagAndRemoveGift(20, $sender, $gift->id, 2);
        $this->assertSame(20, $this->diamondsSent($sender));

        try {
            $charge->sendFromBagAndRemoveGift(20, $sender->fresh(), $gift->id, 2);
            $this->fail('the charge must refuse on its own, without the pre-check');
        } catch (GiftNotSendableException $e) {
            $this->assertSame('Not enough gifts in your bag', $e->getMessage());
        }

        $this->assertSame([1], $this->bagLeft($sender, $gift), 'the refused send takes nothing');
        $this->assertSame(20, $this->diamondsSent($sender), 'and books nothing');
        $charge->sendFromBagAndRemoveGift(10, $sender->fresh(), $gift->id, 1);
        $this->assertSame([], $this->bagLeft($sender, $gift));
    }

    /** The second belt on its own: the locked read is made stale between the read and the UPDATE. */
    public function test_the_conditional_update_refuses_when_the_row_no_longer_covers_the_take(): void
    {
        $sender = $this->sender();
        $gift = $this->gift(10);
        $row = $this->bagRow($sender, $gift, 2);

        $done = false;
        DB::beforeExecuting(function ($query) use (&$done, $row) {
            if (! $done && str_starts_with($query, 'update `user_gifts` set `quantity` = quantity')) {
                $done = true;
                DB::table('user_gifts')->where('id', $row)->update(['quantity' => 0]);
            }
        });

        try {
            (new UpdateUserWhenSendGift())->sendFromBagAndRemoveGift(20, $sender, $gift->id, 2);
            $this->fail('a row that stopped covering the take must refuse the send');
        } catch (GiftNotSendableException $e) {
            $this->assertSame('Not enough gifts in your bag', $e->getMessage());
        }

        $this->assertTrue($done, 'the stale-read hook ran');
    }

    // ───────────────────────────── the second belt ─────────────────────────────

    public function test_the_table_itself_refuses_a_negative_quantity(): void
    {
        $sender = $this->sender();
        $gift = $this->gift(10);
        $row = $this->bagRow($sender, $gift, 1);

        $this->expectException(QueryException::class);
        DB::table('user_gifts')->where('id', $row)->update(['quantity' => -1]);
    }
}

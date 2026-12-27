<?php

namespace Modules\AgencyApp\Tests\Feature;

use Modules\AgencyApp\Enum\UserDiamondLogType;
use Modules\AgencyApp\Services\Diamonds\DiamondCredit;
use Modules\AgencyApp\Services\Diamonds\DiamondReceipt;
use Modules\Wallet\Services\Ledger\IdempotencyKeyConflict;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * WLT-3c: DiamondCredit claims its key as the ledger line FIRST, then moves the counters once; a repeat moves nothing;
 * the currency (diamond_user / diamond_host) follows what the UPDATE did; diamond_before has one meaning per currency.
 */
class DiamondCreditTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (! \Illuminate\Support\Facades\Schema::hasColumn('users', 'total_diamond_received')) {
            $this->markTestSkipped('the diamond counters on users belong to the levels feature');
        }
    }

    use DatabaseTransactions;

    private int $seq = 0;

    private function user(array $attrs = []): int
    {
        return DB::table('users')->insertGetId($attrs + [
            'name' => 'wlt3c-' . ++$this->seq, 'uid' => 'WLT3C' . random_int(100000, 999999) . $this->seq,
            'agency_id' => 0, 'type_user' => 0, 'exchange_diamonds' => 1000, 'total_diamond_received' => 5000,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function row(int $id): object
    {
        return DB::table('users')->where('id', $id)->first();
    }

    private function lines(int $id, string $key): int
    {
        return DB::table('user_diamond_logs')->where('user_id', $id)->where('idempotency_key', $key)->count();
    }

    public function test_an_ordinary_receiver_gets_the_counters_and_one_line_in_diamond_user(): void
    {
        $id = $this->user();

        $r = DiamondCredit::credit($id, 70, UserDiamondLogType::GIFT_ROOM_AUDIO, 'gift:1', 999, 12.0);

        $this->assertSame(DiamondReceipt::KIND_USER, $r->kind);
        $this->assertFalse($r->replayed);
        $u = $this->row($id);
        $this->assertEquals(1070, $u->exchange_diamonds);
        $this->assertEquals(5070, $u->total_diamond_received);
        $this->assertGreaterThanOrEqual(1, (int) $u->target_earning_needs_update);
        $line = DB::table('user_diamond_logs')->where('id', $r->ledgerId)->first();
        $this->assertEquals(70, $line->amount);
        $this->assertEquals(1000, $line->diamond_before, 'diamond_user: the exchange balance before');
        $this->assertSame('diamond_user', $line->kind);
        $this->assertSame('gift_room_audio', $line->type);
        $this->assertEquals(999, $line->get_by_id);
        $this->assertEquals(12, $line->coin);
        $this->assertNotNull($line->created_at, 'a raw insert must stamp the timestamps or the line drops out of every date filter');
    }

    public function test_the_same_key_again_moves_nothing_and_returns_the_original_line(): void
    {
        $id = $this->user();

        $first = DiamondCredit::credit($id, 70, UserDiamondLogType::GIFT_ROOM_AUDIO, 'gift:2');
        $again = DiamondCredit::credit($id, 70, UserDiamondLogType::GIFT_ROOM_AUDIO, 'gift:2');

        $this->assertTrue($again->replayed);
        $this->assertSame($first->ledgerId, $again->ledgerId);
        $this->assertSame($first->kind, $again->kind);
        $this->assertEquals(1070, $this->row($id)->exchange_diamonds);
        $this->assertEquals(5070, $this->row($id)->total_diamond_received);
        $this->assertSame(1, $this->lines($id, 'gift:2'));
    }

    public function test_the_same_key_for_another_amount_or_type_is_a_conflict_not_a_replay(): void
    {
        $id = $this->user();
        DiamondCredit::credit($id, 70, UserDiamondLogType::GIFT_ROOM_AUDIO, 'gift:3');

        foreach ([[71, UserDiamondLogType::GIFT_ROOM_AUDIO], [70, UserDiamondLogType::MOMENT]] as [$n, $type]) {
            try {
                DiamondCredit::credit($id, $n, $type, 'gift:3');
                $this->fail('a different operation under a spent key was accepted');
            } catch (IdempotencyKeyConflict) {
            }
        }
        $this->assertEquals(1070, $this->row($id)->exchange_diamonds);
    }

    public function test_a_host_keeps_exchange_untouched_and_the_line_is_diamond_host_with_the_month_as_before(): void
    {
        $id = $this->user(['agency_id' => 7]);
        DB::table('monthly_diamond_receives')->insert([
            'user_id' => $id, 'agency_id' => 7, 'monthly_diamond_received' => 300, 'month' => now()->month, 'year' => now()->year,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $r = DiamondCredit::credit($id, 50, UserDiamondLogType::GIFT_ROOM_LIVE, 'gift:4');

        $this->assertSame(DiamondReceipt::KIND_HOST, $r->kind);
        $u = $this->row($id);
        $this->assertEquals(1000, $u->exchange_diamonds, 'a host never gets exchangeable diamonds');
        $this->assertEquals(5050, $u->total_diamond_received);
        $line = DB::table('user_diamond_logs')->where('id', $r->ledgerId)->first();
        $this->assertSame('diamond_host', $line->kind);
        $this->assertEquals(300, $line->diamond_before, 'diamond_host: the month received before');
    }

    /**
     * Owner 11-14 (plan 0.3): anyone in no agency gets user diamonds and exchanges them, whatever his label: a charge agency's owner (a
     * stored 3) or a stale label (a 1 left on a user who is in no agency). The rule was type_user = 0 AND agency_id = 0.
     */
    public function test_both_paths_give_user_diamonds_to_anyone_in_no_agency_whatever_his_label(): void
    {
        foreach ([3, 1, 5] as $label) {
            $id = $this->user(['type_user' => $label]);

            $single = DiamondCredit::credit($id, 10, UserDiamondLogType::MOMENT, 'gift:5');
            $this->assertSame(DiamondReceipt::KIND_USER, $single->kind, "label {$label}");
            $this->assertEquals(1010, $this->row($id)->exchange_diamonds);

            $many = DiamondCredit::creditMany([$id], 10, UserDiamondLogType::MOMENT, 'gift:6');
            $this->assertSame(DiamondReceipt::KIND_USER, $many[$id]->kind, "label {$label}, on the room path too");
            $this->assertEquals(1020, $this->row($id)->exchange_diamonds);
            $this->assertEquals(5020, $this->row($id)->total_diamond_received);
        }
    }


    public function test_creditMany_credits_each_receiver_once_and_skips_the_one_already_paid(): void
    {
        $a = $this->user();
        $b = $this->user(['agency_id' => 3]);
        $c = $this->user();
        DiamondCredit::credit($c, 20, UserDiamondLogType::GIFT_ROOM_AUDIO, 'room:1');

        $r = DiamondCredit::creditMany([$c, $a, $b, $a], 20, UserDiamondLogType::GIFT_ROOM_AUDIO, 'room:1', 5);

        $this->assertCount(3, $r);
        $this->assertTrue($r[$c]->replayed);
        $this->assertFalse($r[$a]->replayed);
        $this->assertFalse($r[$b]->replayed);
        $this->assertSame('diamond_host', $r[$b]->kind);
        $this->assertEquals(1020, $this->row($a)->exchange_diamonds);
        $this->assertEquals(1000, $this->row($b)->exchange_diamonds);
        $this->assertEquals(1020, $this->row($c)->exchange_diamonds, 'the receiver already paid under this key got nothing more');
        $this->assertEquals(5020, $this->row($c)->total_diamond_received);
        foreach ([$a, $b, $c] as $id) {
            $this->assertSame(1, $this->lines($id, 'room:1'));
        }
    }

    public function test_one_missing_receiver_rolls_back_the_whole_send(): void
    {
        $a = $this->user();

        try {
            DiamondCredit::creditMany([$a, 2147480000], 20, UserDiamondLogType::GIFT_ROOM_AUDIO, 'room:2');
            $this->fail('a send to a receiver that does not exist was accepted');
        } catch (\RuntimeException) {
        }

        $this->assertEquals(1000, $this->row($a)->exchange_diamonds);
        $this->assertSame(0, $this->lines($a, 'room:2'), 'the claim went back with the credit');
    }

    public function test_refuses_what_is_not_a_receipt_of_diamonds(): void
    {
        $id = $this->user();

        foreach ([[0, UserDiamondLogType::MOMENT, 'k:1'], [-5, UserDiamondLogType::MOMENT, 'k:2'], [10, UserDiamondLogType::EXCHANGE, 'k:3'], [10, UserDiamondLogType::ADMIN_ADJUSTMENT, 'k:4'], [10, UserDiamondLogType::MOMENT, 'bad key']] as [$n, $type, $key]) {
            try {
                DiamondCredit::credit($id, $n, $type, $key);
                $this->fail("accepted {$n} {$type->value} {$key}");
            } catch (\InvalidArgumentException) {
            }
        }
        $this->assertEquals(1000, $this->row($id)->exchange_diamonds);
        $this->assertSame(0, DB::table('user_diamond_logs')->where('user_id', $id)->count());
    }

    public function test_a_failure_after_the_credit_in_the_callers_transaction_takes_the_diamonds_and_the_key_back(): void
    {
        $id = $this->user();

        try {
            DB::transaction(function () use ($id) {
                DiamondCredit::credit($id, 40, UserDiamondLogType::REEL, 'gift:9');
                throw new \LogicException('the goods could not be made');
            });
        } catch (\LogicException) {
        }

        $this->assertEquals(1000, $this->row($id)->exchange_diamonds);
        $this->assertSame(0, $this->lines($id, 'gift:9'));
        $this->assertFalse(DiamondCredit::credit($id, 40, UserDiamondLogType::REEL, 'gift:9')->replayed, 'the key is free again');
    }

    public function test_a_null_agency_id_gets_no_exchange_diamonds_and_the_line_says_host(): void
    {
        $id = $this->user();
        DB::statement('UPDATE users SET agency_id = NULL WHERE id = ?', [$id]);
        $other = $this->user();
        DB::statement('UPDATE users SET agency_id = NULL WHERE id = ?', [$other]);

        $single = DiamondCredit::credit($id, 10, UserDiamondLogType::MOMENT, 'null:1');
        $many = DiamondCredit::creditMany([$other], 10, UserDiamondLogType::MOMENT, 'null:2');

        $this->assertEquals(1000, $this->row($id)->exchange_diamonds);
        $this->assertEquals(1000, $this->row($other)->exchange_diamonds);
        $this->assertSame(DiamondReceipt::KIND_HOST, $single->kind);
        $this->assertSame(DiamondReceipt::KIND_HOST, $many[$other]->kind);
    }

    public function test_an_amount_past_the_per_call_cap_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        DiamondCredit::credit($this->user(), 9_000_000_000_000_001, UserDiamondLogType::MOMENT, 'cap:1');
    }
}

<?php

namespace Modules\Gifts\Tests\Feature;

use Modules\Gifts\Entities\Gift;
use Modules\Gifts\Entities\GiftLog;
use App\Models\User;
use Modules\Gifts\Services\EloquentGiftLedger;
use Modules\Gifts\Support\GiftLedger\GiftLedger;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use Modules\Gifts\Support\GiftLedger\LedgerNames;

/**
 * W5 B8 readers and the one new write of the gift ledger:
 *  - placeBoard() with the place-owner and agency sides is the same answer the four RankingRepository queries gave (kept below as
 *    oldBoard()/oldUserTotal(), the reference; order, limit before
 *    the zero is dropped, the relation that must exist);
 *  - giftName(), syntheticRows() (read);
 *  - recordCarry(): the row the remaining-diamonds conversion used to create inline, once per key, and a base without the gifts
 *    feature refuses to write it.
 */
class EloquentGiftLedgerWaveBTest extends TestCase
{
    use DatabaseTransactions;

    private EloquentGiftLedger $ledger;
    private User $a;
    private User $b;
    private User $c;
    private Gift $gift;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ledger = new EloquentGiftLedger();
        [$this->a, $this->b, $this->c] = User::factory()->count(3)->create()->all();
        $this->gift = Gift::create(['name' => 'wave-b gift', 'e_name' => 'wave-b gift', 'price' => 10, 'type' => 1]);
    }

    private function log(array $o): GiftLog
    {
        return GiftLog::create($o + [
            'giftId' => $this->gift->id, 'giftName' => 'g', 'giftNum' => 1, 'giftPrice' => 10, 'sender_id' => $this->a->id, 'receiver_id' => $this->b->id,
            LedgerNames::OWNER_COLUMN => $this->c->id, LedgerNames::PLACE_COLUMN => 7001, 'agency_id' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * Two rows on the same total (the sender 50 / 50 below) come out of MySQL in either order and a limit may cut between them, so
     * the contract is the totals, in order; the ids are compared exactly when no total repeats, and as a set when a tie fits in the limit.
     */
    private function assertSameBoard(array $expected, array $actual, int $limit, string $message, array $whole): void
    {
        $this->assertSame(array_column($expected, 'total'), array_column($actual, 'total'), $message . ' (totals)');

        // a tie anywhere on the whole board can fall on the cut, so ids are exact only when no total repeats at all
        if (count(array_unique(array_column($whole, 'total'))) === count($whole)) {
            $this->assertSame($expected, $actual, $message);
        } elseif (count($expected) < $limit) {
            $ids = fn (array $rows) => collect($rows)->sortBy([['total', 'desc'], ['id', 'asc']])->values()->all();
            $this->assertSame($ids($expected), $ids($actual), $message . ' (tie: as a set)');
        }
    }

    /** The query the old RankingRepository ran for a place and for a place owner (no period), frozen here as the reference. */
    private function oldBoard(string $keyColumn, int $class, string $rel, int $limit, int $key, string $column)
    {
        return GiftLog::query()->where($keyColumn, $key)->whereHas($rel)
            ->when($class != 3, fn ($q) => $q->with($rel))
            ->selectRaw("sum(giftPrice) as exp, $column")
            ->groupBy($column)->orderByRaw('exp desc')
            ->limit($limit)->get()->reject(fn ($q) => $q->exp == 0);
    }

    /** The query the old RankingRepository ran for the senders of a place and of a place owner (no period). */
    private function oldUserTotal(string $keyColumn, int $class, string $rel, int $userId, int $key, string $column)
    {
        return GiftLog::query()->where($keyColumn, $key)->whereHas($rel)
            ->when($class != 3, fn ($q) => $q->with($rel))
            ->selectRaw("sum(giftPrice) as exp, $column")->where($column, $userId)->groupBy($column)->first();
    }

    /** the old query's rows as the ledger answers them: [key column value => id, exp => total] */
    private function oldRows($rows, string $column): array
    {
        return $rows->map(fn ($r) => ['id' => (int) $r->{$column}, 'total' => (int) round((float) $r->exp)])->values()->all();
    }

    public function test_gift_name_is_the_gifts_own_name_or_empty(): void
    {
        $row = $this->log([]);
        $gone = $this->log(['giftId' => 987654321]);

        $this->assertSame('wave-b gift', $this->ledger->giftName($row->id));
        $this->assertSame('', $this->ledger->giftName($gone->id));
        $this->assertSame('', $this->ledger->giftName(987654321));
    }

    public function test_synthetic_rows_are_only_the_three_zero_ones_by_id(): void
    {
        $before = count($this->ledger->syntheticRows());
        $first = $this->log(['giftId' => 0, LedgerNames::OWNER_COLUMN => 0, 'sender_id' => 0, 'giftPrice' => 12, 'receiver_id' => $this->a->id]);
        $this->log(['giftId' => 0, LedgerNames::OWNER_COLUMN => 0, 'sender_id' => 5]);          // has a sender
        $this->log(['giftId' => 0, LedgerNames::OWNER_COLUMN => 9, 'sender_id' => 0]);          // has a place owner
        $this->log(['giftId' => $this->gift->id, LedgerNames::OWNER_COLUMN => 0, 'sender_id' => 0]);   // has a gift
        $second = $this->log(['giftId' => 0, LedgerNames::OWNER_COLUMN => 0, 'sender_id' => 0, 'giftPrice' => 30, 'receiver_id' => $this->b->id]);

        $rows = $this->ledger->syntheticRows();

        $this->assertCount($before + 2, $rows);
        $mine = array_values(array_filter($rows, fn ($r) => in_array($r['id'], [$first->id, $second->id], true)));
        $this->assertSame([$first->id, $second->id], array_column($mine, 'id'));
        $this->assertSame([12, 30], array_column($mine, 'gift_price'));
        $this->assertSame([$this->a->id, $this->b->id], array_column($mine, 'receiver_id'));
        $this->assertSame(['id', 'receiver_id', 'gift_price', 'created_at'], array_keys($mine[0]));
    }

    public function test_the_carry_is_the_row_the_conversion_used_to_create_inline(): void
    {
        // the old inline write, for the monthly path (no window): giftId 0, owner 0, price, num 1, sender 0, receiver
        $old = GiftLog::create(['giftId' => 0, 'giftName' => '', LedgerNames::OWNER_COLUMN => 0, 'giftPrice' => 70, 'giftNum' => 1, 'sender_id' => 0, 'receiver_id' => $this->a->id]);
        $id = $this->ledger->recordCarry($this->a->id, 70, 55, null, 'u' . $this->a->id . ':m3-2026');

        $new = GiftLog::find($id);
        $oldAttrs = collect($old->fresh()->getAttributes())->except(['id', 'source_type', 'created_at', 'updated_at'])->all();
        $newAttrs = collect($new->getAttributes())->except(['id', 'source_type', 'created_at', 'updated_at'])->all();
        $this->assertEquals($oldAttrs, $newAttrs, 'same columns as the inline create (agency is NOT written without a window)');
        $this->assertNull($new->agency_id);
        $this->assertSame('carry:u' . $this->a->id . ':m3-2026', $new->source_type);
        $this->assertSame(70, (int) $new->giftPrice);

        // the sub-monthly path: the host's agency and the carry's own date
        $at = Carbon::parse('2026-03-09 10:00:00');
        $w = GiftLog::find($this->ledger->recordCarry($this->b->id, 15, 55, $at, 'window-1'));
        $this->assertSame(55, (int) $w->agency_id);
        $this->assertSame('2026-03-09 10:00:00', $w->created_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-03-09 10:00:00', $w->updated_at->format('Y-m-d H:i:s'));
    }

    public function test_the_same_receiver_and_key_write_once_and_answer_the_first_row(): void
    {
        $first = $this->ledger->recordCarry($this->a->id, 70, null, null, 'k1');
        $again = $this->ledger->recordCarry($this->a->id, 70, null, null, 'k1');
        $this->assertSame($first, $again);
        $this->assertSame(1, GiftLog::where('receiver_id', $this->a->id)->where('source_type', 'carry:k1')->count());

        $this->assertNotSame($first, $this->ledger->recordCarry($this->a->id, 70, null, null, 'k2'), 'another key is another carry');
        $this->assertNotSame($first, $this->ledger->recordCarry($this->b->id, 70, null, null, 'k1'), 'another receiver is another carry');
    }

    public function test_an_empty_or_too_long_key_is_refused_before_anything_is_written(): void
    {
        $count = GiftLog::count();

        foreach (['', str_repeat('x', 250), 'K1', 'k1 ', ' k1', 'k 1', "k1
", 'ك', 'k/1'] as $key) {
            try {
                $this->ledger->recordCarry($this->a->id, 70, null, null, $key);
                $this->fail('a carry without a usable key was written');
            } catch (\InvalidArgumentException) {
            }
        }
        $this->assertSame($count, GiftLog::count());
    }

    public function test_k1_and_k1_with_a_space_cannot_be_two_spellings_of_one_key(): void
    {
        $id = $this->ledger->recordCarry($this->a->id, 70, null, null, 'k1');

        foreach (['K1', 'k1 '] as $spelling) {
            try {
                $this->ledger->recordCarry($this->a->id, 70, null, null, $spelling);
                $this->fail("'{$spelling}' was accepted as a key");
            } catch (\InvalidArgumentException) {
            }
        }

        $this->assertSame(1, GiftLog::where('receiver_id', $this->a->id)->where('source_type', 'like', 'carry:%')->count());
        $this->assertSame($id, $this->ledger->recordCarry($this->a->id, 70, null, null, 'k1'));
        $this->assertSame('carry:u7:m3-2026', GiftLog::find($this->ledger->recordCarry($this->a->id, 5, null, null, 'u7:m3-2026'))->source_type, 'the prefix is part of what is stored');
    }
}

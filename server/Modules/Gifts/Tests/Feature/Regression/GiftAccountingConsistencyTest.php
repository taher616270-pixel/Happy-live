<?php

namespace Modules\Gifts\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use Modules\Gifts\Repositories\GiftLogRepository;
use Illuminate\Support\Facades\DB;
use Modules\Gifts\Support\GiftLedger\LedgerNames;

/**
 * GA - Gift accounting consistency (no double-counting).
 *
 * Data contract (proven at the write site,
 *   Modules/Moment/Http/Controllers/MomentUserGiftsController.php::sendGift):
 *     gift_logs.giftPrice is stored ALREADY as the row TOTAL (unit price x qty):
 *         $totalPrice = $gift->price * $number;  $info['giftPrice'] = $totalPrice;
 *
 * Therefore the ONLY correct aggregation of a sender's/receiver's spend is
 * SUM(giftPrice). Multiplying again by the quantity — SUM(giftNum * giftPrice)
 * — squares the quantity (N x N x P) and inflates the displayed total. The fix
 * uses SUM(giftPrice) in every reporting path.
 *
 * Targets:
 *   Modules\Gifts\Repositories\GiftLogRepository::getByDate
 *   Modules\Gifts\Support\UserResourceParts::topThreeSupport
 *
 * What we prove: for N gifts of unit price P (so each row giftPrice = N*P
 * because a single send bundles the quantity), across R rows, the reported
 * total equals SUM(giftPrice) exactly — never SUM(giftNum*giftPrice).
 */
class GiftAccountingConsistencyTest extends RegressionTestCase
{
    /**
     * Insert one gift_logs row. giftPrice is the row total (unit x qty), matching
     * how sendGift persists it.
     */
    private function insertGift(array $o): int
    {
        return DB::table('gift_logs')->insertGetId(array_merge([
            'type'         => 2,
            'giftId'       => 1,
            'giftName'     => 'QA-GIFT',
            'giftNum'      => 1,
            'giftPrice'    => 0,
            LedgerNames::OWNER_COLUMN => 0,
            'sender_id'    => 0,
            'receiver_id'  => 0,
            'is_play'      => 2,
            'created_at'   => now(),
            'updated_at'   => now(),
        ], $o));
    }

    // ─────────────────── getByDate: receiver daily total ───────────────────

    /**
     * Receiver got two sends today: qty 5 @ unit 10 (row total 50) and qty 3 @
     * unit 10 (row total 30). Correct daily total = 80. The double-count path
     * would report 5*50 + 3*30 = 340.
     */
    public function test_getByDate_sums_gift_price_not_squared(): void
    {
        $receiver = $this->makeUser();

        $this->insertGift(['receiver_id' => $receiver->id, 'giftNum' => 5, 'giftPrice' => 50]);
        $this->insertGift(['receiver_id' => $receiver->id, 'giftNum' => 3, 'giftPrice' => 30]);

        $row = (new GiftLogRepository())->getByDate($receiver->id, now()->toDateString());

        $this->assertNotNull($row, 'getByDate must return the aggregated row.');
        $this->assertSame(
            '80.00',
            (string) $row->total,
            'getByDate total must be SUM(giftPrice)=80, not SUM(giftNum*giftPrice)=340.'
        );
    }

    // ─────────────── getTopThreeSupport: ordering by SUM(giftPrice) ───────────────

    /**
     * getTopThreeSupport returns the top 3 senders for a receiver. We seed three
     * senders whose true totals (SUM(giftPrice)) order them A>B>C, but whose
     * quantities are arranged so a squared aggregation (SUM(giftNum*giftPrice))
     * would reorder them. Proving the returned order is A,B,C proves the correct
     * SUM(giftPrice) is used.
     *
     *   A: one row qty=1  total=100  -> giftPrice sum 100 ; squared 1*100 = 100
     *   B: one row qty=1  total=90   -> giftPrice sum 90  ; squared 1*90  = 90
     *   C: one row qty=10 total=80   -> giftPrice sum 80  ; squared 10*80 = 800  <-- would jump to #1
     */
    public function test_getTopThreeSupport_orders_by_sum_gift_price(): void
    {
        $receiver = $this->makeUser();
        $a = $this->makeUser();
        $b = $this->makeUser();
        $c = $this->makeUser();

        $this->insertGift(['receiver_id' => $receiver->id, 'sender_id' => $a->id, 'giftNum' => 1,  'giftPrice' => 100]);
        $this->insertGift(['receiver_id' => $receiver->id, 'sender_id' => $b->id, 'giftNum' => 1,  'giftPrice' => 90]);
        $this->insertGift(['receiver_id' => $receiver->id, 'sender_id' => $c->id, 'giftNum' => 10, 'giftPrice' => 80]);

        $top = \Modules\Gifts\Support\UserResourceParts::topThreeSupport($receiver->id);
        $ids = array_map(fn ($r) => (int) $r['id'], $top);

        $this->assertSame(
            [(int) $a->id, (int) $b->id, (int) $c->id],
            $ids,
            'Top supporters must order by SUM(giftPrice) [A,B,C]. A squared sum would push C (10*80=800) to #1.'
        );
    }

    public function test_top_three_support_keeps_the_ledger_order_and_a_gone_sender_has_no_picture(): void
    {
        $a = \App\Models\User::factory()->create();
        $b = \App\Models\User::factory()->create();
        \Illuminate\Support\Facades\DB::table('profiles')->where('user_id', $b->id)->exists() ?: null;
        $this->mock(\Modules\Gifts\Support\GiftLedger\GiftLedger::class, fn ($m) => $m->shouldReceive('topSenders')->once()->with(77, 3)->andReturn([
            ['sender_id' => $b->id, 'total' => 50],
            ['sender_id' => 999999, 'total' => 40],
            ['sender_id' => $a->id, 'total' => 10],
        ]));

        $top = \Modules\Gifts\Support\UserResourceParts::topThreeSupport(77);

        $this->assertSame([$b->id, 999999, $a->id], array_column($top, 'id'), 'the ledger order is kept');
        $this->assertSame('', $top[1]['image'], 'a sender that is gone has no picture');
        $this->assertSame(['id', 'image'], array_keys($top[0]));
    }
}

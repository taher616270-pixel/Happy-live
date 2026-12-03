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
 * The real GiftLedger (PORT-GL) answers each base question with the query of the call site it replaced. Every test builds the rows,
 * asks the ledger, and pins the answer the old query gave - so a drift in filter, window, grouping or order shows.
 */
class EloquentGiftLedgerTest extends TestCase
{
    use DatabaseTransactions;

    private EloquentGiftLedger $ledger;
    private User $r1;
    private User $r2;
    private User $s1;
    private User $s2;
    private Gift $g1;
    private Gift $g2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ledger = new EloquentGiftLedger();
        [$this->r1, $this->r2, $this->s1, $this->s2] = User::factory()->count(4)->create()->all();
        $this->g1 = Gift::create(['name' => 'g1', 'e_name' => 'g1', 'price' => 10, 'type' => 1]);
        $this->g2 = Gift::create(['name' => 'g2', 'e_name' => 'g2', 'price' => 20, 'type' => 1]);
        Carbon::setTestNow('2026-03-15 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function log(array $o): GiftLog
    {
        return GiftLog::create($o + [
            'giftId' => $this->g1->id, 'giftName' => 'g1', 'giftNum' => 1, 'giftPrice' => 10, 'sender_id' => $this->s1->id, 'receiver_id' => $this->r1->id,
            LedgerNames::OWNER_COLUMN => 900, LedgerNames::PLACE_COLUMN => 700, 'agency_id' => null, 'app_profit_coins' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_received_total_filters_receiver_agency_and_inclusive_window(): void
    {
        $this->log(['giftPrice' => 10, 'agency_id' => 5, 'created_at' => '2026-03-01 00:00:00']);
        $this->log(['giftPrice' => 20, 'agency_id' => null, 'created_at' => '2026-03-31 23:59:59']);
        $this->log(['giftPrice' => 40, 'agency_id' => 5, 'created_at' => '2026-04-01 00:00:00']);
        $this->log(['giftPrice' => 80, 'receiver_id' => $this->r2->id]);

        $this->assertSame(70, $this->ledger->receivedTotal($this->r1->id));
        $this->assertSame(50, $this->ledger->receivedTotal($this->r1->id, 5));
        $this->assertSame(20, $this->ledger->receivedTotal($this->r1->id, 0), 'agency 0 = rows with no agency (COALESCE)');
        $this->assertSame(30, $this->ledger->receivedTotal($this->r1->id, null, Carbon::parse('2026-03-01 00:00:00'), Carbon::parse('2026-03-31 23:59:59')));
        $this->assertSame(10, $this->ledger->receivedTotal($this->r1->id, 5, null, Carbon::parse('2026-03-31')));
        $this->assertSame(40, $this->ledger->receivedTotal($this->r1->id, 5, Carbon::parse('2026-04-01 00:00:00'), null));
    }

    public function test_received_totals_include_users_with_no_rows_as_zero(): void
    {
        $this->log(['giftPrice' => 15]);
        $this->log(['giftPrice' => 5]);

        $this->assertSame([$this->r1->id => 20, $this->r2->id => 0], $this->ledger->receivedTotals([$this->r1->id, $this->r2->id]));
        $this->assertSame([], $this->ledger->receivedTotals([]));
    }

    public function test_top_senders_are_ranked_and_limited(): void
    {
        $this->log(['sender_id' => $this->s1->id, 'giftPrice' => 10]);
        $this->log(['sender_id' => $this->s2->id, 'giftPrice' => 30]);
        $this->log(['sender_id' => $this->s2->id, 'giftPrice' => 5]);
        $this->log(['sender_id' => $this->s1->id, 'giftPrice' => 99, 'receiver_id' => $this->r2->id]);

        $this->assertSame([['sender_id' => $this->s2->id, 'total' => 35], ['sender_id' => $this->s1->id, 'total' => 10]], $this->ledger->topSenders($this->r1->id, 3));
        $this->assertSame([['sender_id' => $this->s2->id, 'total' => 35]], $this->ledger->topSenders($this->r1->id, 1));
    }

    public function test_top_gifts_leave_out_gift_zero_and_deleted_gifts(): void
    {
        $this->log(['giftId' => $this->g1->id, 'giftPrice' => 10]);
        $this->log(['giftId' => $this->g2->id, 'giftPrice' => 50]);
        $this->log(['giftId' => 0, 'giftPrice' => 500]);
        $this->log(['giftId' => 987654, 'giftPrice' => 700]);

        $this->assertSame([['gift_id' => $this->g2->id, 'total' => 50], ['gift_id' => $this->g1->id, 'total' => 10]], $this->ledger->topGifts($this->r1->id, 3));
    }

    public function test_hour_hot_profit_and_close_agency_logs(): void
    {
        $this->log(['giftPrice' => 10, 'created_at' => now()->subMinutes(59), 'app_profit_coins' => 4]);
        $this->log(['giftPrice' => 20, 'created_at' => now()->subMinutes(61), 'app_profit_coins' => 6]);
        $this->log(['giftPrice' => 40, LedgerNames::OWNER_COLUMN => 901]);

        $this->assertSame(10.0, $this->ledger->appProfitCoins(now()->subHours(2), now()));
        $this->assertSame(0.0, $this->ledger->appProfitCoins(Carbon::parse('1999-01-01'), Carbon::parse('1999-01-02')));
        $this->assertSame(4.0, $this->ledger->appProfitCoins(now()->subHour(), now()));

        $a = $this->log(['agency_id' => 5]);
        $b = $this->log(['agency_id' => 6]);
        $c = $this->log(['agency_id' => 5, 'receiver_id' => $this->r2->id]);

        $this->assertSame(1, $this->ledger->closeAgencyLogs($this->r1->id, 5));
        $this->assertSame(1, (int) $a->fresh()->is_finished);
        $this->assertSame(0, (int) $b->fresh()->is_finished);
        $this->assertSame(0, (int) $c->fresh()->is_finished);
    }
}

<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature;

use Modules\Gifts\Entities\Gift;
use Modules\Gifts\Entities\GiftLog;
use App\Models\User;
use Modules\AgencyApp\Services\Diamonds\DiamondReadService;
use Modules\Gifts\Services\EloquentGiftLedger;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Diamond ledger decision (council 10-12, option a): DiamondReadService is to be answered by GiftLedger::receivedTotal word for
 * word. This pins that the ledger gives the same number as each of the four reads on the rows where they could differ: the
 * window edges (both inclusive), agency NULL / 0 / X, an agency-less ask versus "all agencies", and a read taken inside the
 * transaction that wrote the rows (HostEarningsService::updateSalaries reads under a lock).
 */
final class GiftLedgerMatchesDiamondReadServiceTest extends TestCase
{
    use DatabaseTransactions;

    private EloquentGiftLedger $ledger;
    private DiamondReadService $old;
    private User $receiver;
    private User $sender;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ledger = new EloquentGiftLedger();
        $this->old = new DiamondReadService();
        [$this->receiver, $this->sender] = User::factory()->count(2)->create()->all();
        Gift::create(['name' => 'g', 'e_name' => 'g', 'price' => 10, 'type' => 1]);
    }

    private function log(int $price, ?int $agency, string $at, ?int $receiver = null): void
    {
        GiftLog::create([
            'giftId' => Gift::query()->value('id'), 'giftName' => 'g', 'giftNum' => 1, 'giftPrice' => $price, 'sender_id' => $this->sender->id,
            'receiver_id' => $receiver ?? $this->receiver->id, 'roomowner_id' => 900, 'room_id' => 700, 'agency_id' => $agency,
            'app_profit_coins' => 0, 'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    private function seedMarch(): void
    {
        [$start, $end] = [Carbon::create(2026, 3, 1, 0, 0, 0, 'UTC')->startOfMonth(), Carbon::create(2026, 3, 1, 0, 0, 0, 'UTC')->endOfMonth()];
        $this->log(1, 5, $start->toDateTimeString());
        $this->log(2, null, $end->toDateTimeString());
        $this->log(4, 0, '2026-03-15 12:00:00');
        $this->log(8, 5, $start->copy()->subSecond()->toDateTimeString());
        $this->log(16, 5, $end->copy()->addSecond()->toDateTimeString());
        $this->log(32, 7, '2026-03-20 00:00:00');
        $this->log(64, 5, '2026-03-20 00:00:00', $this->sender->id);
    }

    public function test_personal_month_equals_the_ledger_for_the_month_window(): void
    {
        $this->seedMarch();
        [$s, $e] = $this->bounds();

        $this->assertSame($this->old->personalMonthTotal($this->receiver->id, 3, 2026), $this->ledger->receivedTotal($this->receiver->id, null, $s, $e));
        $this->assertSame(1 + 2 + 4 + 32, $this->ledger->receivedTotal($this->receiver->id, null, $s, $e), 'both edges in, the seconds outside out');
    }

    public function test_agency_month_equals_the_ledger_for_agency_x_zero_and_null_rows(): void
    {
        $this->seedMarch();
        [$s, $e] = $this->bounds();

        foreach ([5, 7, 0, 99] as $agency) {
            $this->assertSame(
                $this->old->agencyMonthTotal($this->receiver->id, $agency, 3, 2026),
                $this->ledger->receivedTotal($this->receiver->id, $agency, $s, $e),
                "agency $agency",
            );
            $this->assertSame(
                $this->old->agencyWindowTotal($this->receiver->id, $agency, $s, $e),
                $this->ledger->receivedTotal($this->receiver->id, $agency, $s, $e),
                "window agency $agency",
            );
        }
        $this->assertSame(1, $this->ledger->receivedTotal($this->receiver->id, 5, $s, $e), 'agency 5: the first-second row only');
        $this->assertSame(2 + 4, $this->ledger->receivedTotal($this->receiver->id, 0, $s, $e), 'agency 0 is "no agency": NULL and 0 rows');
    }

    public function test_all_agencies_is_not_the_same_question_as_no_agency(): void
    {
        $this->seedMarch();
        [$s, $e] = $this->bounds();

        $all = $this->ledger->receivedTotal($this->receiver->id, null, $s, $e);
        $none = $this->ledger->receivedTotal($this->receiver->id, 0, $s, $e);

        $this->assertGreaterThan($none, $all);
        $this->assertSame(1 + 2 + 4 + 32, $all);
    }

    public function test_lifetime_equals_the_ledger_without_a_window(): void
    {
        $this->seedMarch();

        $this->assertSame($this->old->lifetimeTotal($this->receiver->id), $this->ledger->receivedTotal($this->receiver->id));
        $this->assertSame(1 + 2 + 4 + 8 + 16 + 32, $this->ledger->receivedTotal($this->receiver->id));
    }

    public function test_a_read_inside_the_writing_transaction_sees_its_own_rows(): void
    {
        [$s, $e] = $this->bounds();

        DB::transaction(function () use ($s, $e) {
            $this->assertSame(0, $this->ledger->receivedTotal($this->receiver->id, 5, $s, $e));
            $this->log(100, 5, '2026-03-10 00:00:00');

            $this->assertSame(100, $this->ledger->receivedTotal($this->receiver->id, 5, $s, $e));
            $this->assertSame(100, $this->old->agencyWindowTotal($this->receiver->id, 5, $s, $e));
        });
    }

    /** @return array{0: Carbon, 1: Carbon} the same bounds DiamondReadService::monthBoundsUtc computes */
    private function bounds(): array
    {
        $m = new \ReflectionMethod(DiamondReadService::class, 'monthBoundsUtc');
        $m->setAccessible(true);

        return $m->invoke($this->old, 3, 2026);
    }
}

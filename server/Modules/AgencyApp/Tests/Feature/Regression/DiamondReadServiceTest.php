<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use Modules\AgencyApp\Jobs\ProcessTargetDiamonds;
use Modules\Gifts\Entities\GiftLog;
use Modules\AgencyApp\Entities\MonthlyDiamondReceive;
use Modules\AgencyApp\Entities\Target;
use Modules\AgencyApp\Entities\TargetGeneration;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Services\Diamonds\DiamondReadService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DiamondReadService is the single live-read source for "how many diamonds
 * did this user receive" — always SUM(gift_logs.giftPrice), never a side
 * counter (monthly_diamond_receives, total_diamond_received) that can drift
 * from it. Not wired into any consumer in this delivery (see
 * diamonds:shadow-compare for the confidence-building comparison); these
 * tests prove the service itself is correct in isolation.
 *
 * Also covers the ProcessTargetDiamonds double-count fix: the job used to
 * insert a synthetic gift_logs row (giftId=0, roomowner_id=0, sender_id=0)
 * for the diamonds carried past a completed target tier, on top of the real
 * rows that already summed to that amount. Any direct SUM(giftPrice) then
 * counted the surplus twice. The fix computes the surplus at read time and
 * never persists it as a fabricated gift row.
 */
class DiamondReadServiceTest extends AgencyRegressionTestCase
{
    private DiamondReadService $reads;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['gift_logs', 'monthly_diamond_receives', 'user_target_earnings', 'targets'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in meow_qa_test.");
            }
        }

        if (!Schema::hasColumn('monthly_diamond_receives', 'agency_id')) {
            $this->markTestSkipped(
                'monthly_diamond_receives.agency_id column missing — run '
                . '2026_08_31_150000_add_agency_id_to_monthly_diamond_receives_table first.'
            );
        }

        $this->reads = new DiamondReadService();
    }

    private function makeAgency(): int
    {
        return $this->insertAgency(['app_owner_id' => random_int(10_000_000, 999_999_999)]);
    }

    private function insertGift(array $overrides): int
    {
        return DB::table('gift_logs')->insertGetId(array_merge([
            'type' => 2,
            'giftId' => 1,
            'giftName' => 'QA-DRS',
            'giftNum' => 1,
            'giftPrice' => 0,
            'roomowner_id' => 0,
            'sender_id' => 0,
            'receiver_id' => 0,
            'is_play' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    // ─────────────────────── personalMonthTotal ───────────────────────

    public function test_personal_month_total_sums_across_every_agency(): void
    {
        $agencyA = $this->makeAgency();
        $agencyB = $this->makeAgency();
        $host = $this->makeUser(['agency_id' => $agencyB, 'type_user' => 1]);

        $now = Carbon::now('UTC');

        $this->insertGift(['receiver_id' => $host->id, 'agency_id' => $agencyA, 'giftPrice' => 300, 'created_at' => $now, 'updated_at' => $now]);
        $this->insertGift(['receiver_id' => $host->id, 'agency_id' => $agencyB, 'giftPrice' => 700, 'created_at' => $now, 'updated_at' => $now]);

        $this->assertSame(
            1000,
            $this->reads->personalMonthTotal($host->id, $now->month, $now->year),
            'Personal progress must sum every agency the host earned in this month.'
        );
    }

    // ─────────────────────── agencyMonthTotal ───────────────────────

    public function test_agency_month_total_is_scoped_to_one_agency(): void
    {
        $agencyA = $this->makeAgency();
        $agencyB = $this->makeAgency();
        $host = $this->makeUser(['agency_id' => $agencyB, 'type_user' => 1]);

        $now = Carbon::now('UTC');

        $this->insertGift(['receiver_id' => $host->id, 'agency_id' => $agencyA, 'giftPrice' => 300, 'created_at' => $now, 'updated_at' => $now]);
        $this->insertGift(['receiver_id' => $host->id, 'agency_id' => $agencyB, 'giftPrice' => 700, 'created_at' => $now, 'updated_at' => $now]);

        $this->assertSame(300, $this->reads->agencyMonthTotal($host->id, $agencyA, $now->month, $now->year));
        $this->assertSame(700, $this->reads->agencyMonthTotal($host->id, $agencyB, $now->month, $now->year));
    }

    public function test_agency_month_total_treats_null_agency_id_as_zero(): void
    {
        $host = $this->makeUser(['agency_id' => 0, 'type_user' => 0]);
        $now = Carbon::now('UTC');

        // Legacy row written before gift_logs.agency_id existed / receiver had no agency.
        $this->insertGift(['receiver_id' => $host->id, 'agency_id' => null, 'giftPrice' => 150, 'created_at' => $now, 'updated_at' => $now]);

        $this->assertSame(150, $this->reads->agencyMonthTotal($host->id, 0, $now->month, $now->year));
    }

    // ─────────────────────── lifetimeTotal ───────────────────────

    public function test_lifetime_total_has_no_monthly_limit(): void
    {
        $host = $this->makeUser(['type_user' => 1]);

        $this->insertGift(['receiver_id' => $host->id, 'giftPrice' => 100, 'created_at' => Carbon::now('UTC')->subMonths(6), 'updated_at' => now()]);
        $this->insertGift(['receiver_id' => $host->id, 'giftPrice' => 250, 'created_at' => Carbon::now('UTC')->subYear(), 'updated_at' => now()]);
        $this->insertGift(['receiver_id' => $host->id, 'giftPrice' => 400, 'created_at' => Carbon::now('UTC'), 'updated_at' => now()]);

        $this->assertSame(750, $this->reads->lifetimeTotal($host->id));
    }

    // ─────────────────────── UTC month boundaries ───────────────────────

    /**
     * The panel timezone was removed on 2026-09-05 by the owner's decision, so
     * every period in the product is now cut on UTC: a host's month is whatever
     * the stored timestamp says, in every client and every country.
     *
     * This asserted the opposite until then - that 2026-08-31 22:00 UTC counted
     * as September for a +03:00 panel. It is rewritten rather than deleted
     * because which side of midnight a gift lands on decides which month it is
     * paid in, and an offset creeping back would move money between months with
     * nothing to catch it.
     */
    public function test_month_boundaries_are_cut_on_utc(): void
    {
        $host = $this->makeUser(['type_user' => 1]);

        // 22:00 UTC on the last day of August - 01:00 on 1 September in the
        // +03:00 panel this used to be read through.
        $edgeUtc = Carbon::create(2026, 8, 31, 22, 0, 0, 'UTC');
        $this->insertGift(['receiver_id' => $host->id, 'giftPrice' => 999, 'created_at' => $edgeUtc, 'updated_at' => $edgeUtc]);

        $this->assertSame(
            999,
            $this->reads->personalMonthTotal($host->id, 8, 2026),
            'The stored timestamp is in August, so the gift counts in August.'
        );
        $this->assertSame(
            0,
            $this->reads->personalMonthTotal($host->id, 9, 2026),
            'Nothing may shift it into September: there is no panel offset left to shift it by.'
        );
    }

    // ─────────────────────── mid-month agency switch ───────────────────────

    public function test_user_switching_agency_mid_month_personal_continues_each_agency_sees_own_share(): void
    {
        $agencyA = $this->makeAgency();
        $agencyB = $this->makeAgency();
        $host = $this->makeUser(['agency_id' => $agencyB, 'type_user' => 1]);
        $now = Carbon::now('UTC');

        // Earned under agency A earlier this month, then switched to agency B
        // and earned more — gift_logs stamps each row with the agency current
        // at receipt time, so both rows coexist in the same month.
        $this->insertGift(['receiver_id' => $host->id, 'agency_id' => $agencyA, 'giftPrice' => 400, 'created_at' => $now->copy()->startOfMonth()->addHour(), 'updated_at' => $now]);
        $this->insertGift(['receiver_id' => $host->id, 'agency_id' => $agencyB, 'giftPrice' => 600, 'created_at' => $now, 'updated_at' => $now]);

        $this->assertSame(1000, $this->reads->personalMonthTotal($host->id, $now->month, $now->year), 'Personal total must include both agencies, unbroken by the switch.');
        $this->assertSame(400, $this->reads->agencyMonthTotal($host->id, $agencyA, $now->month, $now->year), 'Old agency must see only its own 400.');
        $this->assertSame(600, $this->reads->agencyMonthTotal($host->id, $agencyB, $now->month, $now->year), 'New agency must see only its own 600, never inheriting A\'s share.');
    }

    // ─────────────────────── ProcessTargetDiamonds fix + differential proof ───────────────────────

    /**
     * Builds the fixture for one differential run: a host who really earned
     * $realTotal diamonds this month under one agency (one real gift_logs
     * row + the matching monthly_diamond_receives counter, exactly as the
     * live gift path keeps them in sync), with a target of $targetDiamonds
     * and an unfinished salary tracking it.
     *
     * @return array{host: \App\Models\User, agencyId: int, target: Target, salary: UserTargetEarning, month: int, year: int}
     */
    private function buildTargetCompletionFixture(int $realTotal, int $targetDiamonds): array
    {
        $agencyId = $this->makeAgency();
        $host = $this->makeUser(['agency_id' => $agencyId, 'type_user' => 1]);
        $now = Carbon::now('UTC');

        $this->insertGift([
            'receiver_id' => $host->id,
            'agency_id' => $agencyId,
            'giftPrice' => $realTotal,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        MonthlyDiamondReceive::create([
            'user_id' => $host->id,
            'agency_id' => $agencyId,
            'month' => $now->month,
            'year' => $now->year,
            'monthly_diamond_received' => $realTotal,
        ]);

        // TargetGeneration::startNew(), not Target::create(): a tier row can
        // never be inserted without a generation any more (voice-room/
        // meow-live-backend#154 step 3 - a BEFORE INSERT trigger refuses it).
        $generation = TargetGeneration::startNew([[
            'diamonds' => $targetDiamonds,
            'usd' => 10,
            'agency_share' => 10,
            'db_percentage' => 5,
            'moment' => '',
            'reel' => '',
        ]], \Carbon\Carbon::create(2020, 1, 1));

        $target = Target::where('generation_id', $generation->id)->firstOrFail();

        $salary = UserTargetEarning::create([
            'user_id' => $host->id,
            'user_agency_id' => $agencyId,
            'target_id' => $target->id,
            'month' => $now->month,
            'year' => $now->year,
            'is_finished' => 0,
        ]);

        return compact('host', 'agencyId', 'target', 'salary') + ['month' => $now->month, 'year' => $now->year];
    }

    /**
     * Literal reproduction of the pre-fix ProcessTargetDiamonds::processSingleSalary()
     * body (no agency scoping, writes a synthetic gift_logs row for the
     * surplus). Kept here only to prove, with real numbers, what the removed
     * code used to do — production no longer contains this path.
     */
    private function legacyProcessSingleSalary(UserTargetEarning $salary, Target $target, int $month, int $year): void
    {
        $salary->is_finished = 1;
        $salary->save();

        $record = MonthlyDiamondReceive::where('user_id', $salary->user_id)
            ->where('month', $month)
            ->where('year', $year)
            ->first();

        $current = $record->monthly_diamond_received ?? 0;
        $extra = max($current - ($target->diamonds ?? 0), 0);

        if ($extra > 0) {
            MonthlyDiamondReceive::updateOrCreate(
                ['user_id' => $salary->user_id, 'month' => $month, 'year' => $year],
                ['monthly_diamond_received' => $extra, 'old_diamond' => $current]
            );
            // giftName is NOT NULL since the gifts' varchar trim (2026_10_28_000100); the removed code wrote no name, the replay names it
            GiftLog::create([
                'giftId' => 0,
                'giftName' => 'QA',
                'roomowner_id' => 0,
                'giftPrice' => $extra,
                'giftNum' => 1,
                'sender_id' => 0,
                'receiver_id' => $salary->user_id,
            ]);
        }
    }

    public function test_differential_old_code_double_counts_new_code_does_not(): void
    {
        $realTotal = 500000;
        $targetDiamonds = 400000;
        $expectedSurplus = $realTotal - $targetDiamonds; // 100000

        // ── BEFORE: the removed code path ──
        $before = $this->buildTargetCompletionFixture($realTotal, $targetDiamonds);
        $this->legacyProcessSingleSalary($before['salary'], $before['target'], $before['month'], $before['year']);

        $beforeGiftLogCount = GiftLog::where('receiver_id', $before['host']->id)->count();
        $beforeSum = (int) GiftLog::where('receiver_id', $before['host']->id)->sum('giftPrice');

        $this->assertSame(2, $beforeGiftLogCount, 'Old code: one real row + one fabricated surplus row.');
        $this->assertSame(
            $realTotal + $expectedSurplus,
            $beforeSum,
            "Old code double-counts: real {$realTotal} + fabricated {$expectedSurplus} = " . ($realTotal + $expectedSurplus) . ', not the true ' . $realTotal
        );

        // ── AFTER: the actual (fixed) job, on an identical but independent fixture ──
        $after = $this->buildTargetCompletionFixture($realTotal, $targetDiamonds);
        (new ProcessTargetDiamonds($after['target']))->handle();

        $afterGiftLogCount = GiftLog::where('receiver_id', $after['host']->id)->count();
        $afterSum = (int) GiftLog::where('receiver_id', $after['host']->id)->sum('giftPrice');

        $this->assertSame(1, $afterGiftLogCount, 'Fixed code: only the one real row — no synthetic row is ever written.');
        $this->assertSame(
            $realTotal,
            $afterSum,
            "Fixed code: SUM(giftPrice) stays the true {$realTotal}, no double count."
        );

        $after['salary']->refresh();
        $this->assertSame(1, (int) $after['salary']->is_finished, 'The salary must still be closed out exactly like before.');

        $carriedForward = MonthlyDiamondReceive::where('user_id', $after['host']->id)
            ->where('agency_id', $after['agencyId'])
            ->where('month', $after['month'])
            ->where('year', $after['year'])
            ->value('monthly_diamond_received');

        $this->assertSame(
            $expectedSurplus,
            (int) $carriedForward,
            'The surplus above the completed tier is still carried forward for next-tier progress — computed at read time, never via a fake gift row.'
        );

        // Documented numbers for the report:
        //   BEFORE (old code):  gift_logs rows=2, SUM(giftPrice)=600000 (WRONG, +100000 phantom)
        //   AFTER  (fixed code): gift_logs rows=1, SUM(giftPrice)=500000 (correct, matches real total)
        $this->assertSame(600000, $beforeSum);
        $this->assertSame(500000, $afterSum);
    }
}

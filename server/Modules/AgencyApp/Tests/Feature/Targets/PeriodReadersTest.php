<?php

namespace Modules\AgencyApp\Tests\Feature\Targets;

use Modules\AgencyApp\Entities\Agency;
use App\Models\User;
use Modules\AgencyApp\Entities\UserTarget;
use Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod;
use Modules\AgencyApp\Support\TargetPeriod;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

/**
 * The three agency-profile "Targets" grids, and the one claim that has to hold
 * before any of them ships:
 *
 *   UNDER THE DEFAULT MONTHLY PERIOD THE SCREEN IS UNCHANGED.
 *
 * agency_target_period is 'monthly' on all five live clients, so every line of
 * this change is dead code today and its only job is to stay dead. The proof is
 * split the way the change is:
 *
 *   1. AgencyTargetPeriod::scopeWindow() appends NOTHING under monthly -
 *      asserted on the compiled SQL string AND the bindings array, which is the
 *      strongest form of "the screen runs the query it always ran".
 *   2. The eager load gained orderByDesc('period_start'). Ordering can only
 *      change which row targets->first() returns if the filtered set can hold
 *      two rows; user_target_period_unique forbids that, and test 3 makes the
 *      database say so rather than taking the index name on trust.
 *
 * Together those two cover the whole diff: the grids are
 *   old query + scopeWindow (no-op) + an order over a one-row set.
 *
 * WHY THIS NEEDS A REAL MySQL CONNECTION (RegressionTestCase enforces it). Test 3
 * asks the server itself to reject a duplicate row; only the real UNIQUE index
 * can do that, and sqlite would hand back a false green.
 */
class PeriodReadersTest extends AgencyRegressionTestCase
{
    private int $agencyId;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['user_target', 'settings'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }

        if (!Schema::hasColumn('user_target', 'period_start')) {
            $this->markTestSkipped('user_target.period_start missing - run the period-window migration.');
        }

        $this->agencyId = $this->insertAgency();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Cache::flush();

        parent::tearDown();
    }

    private function setPeriod(string $type): void
    {
        DB::table('settings')->updateOrInsert(
            ['key' => AgencyTargetPeriod::SETTING_KEY],
            ['value' => $type, 'created_at' => now(), 'updated_at' => now()]
        );
        Cache::flush();
    }

    private function seedHost(): User
    {
        return $this->makeUser([
            'agency_id' => $this->agencyId,
            'type_user' => 1,
        ]);
    }

    private function seedTargetRow(User $host, string $periodType, string $start, string $end, int $diamonds): int
    {
        return DB::table('user_target')->insertGetId([
            'user_id' => $host->id,
            'agency_id' => $this->agencyId,
            'add_month' => (int) Carbon::parse($start)->month,
            'add_year' => (int) Carbon::parse($start)->year,
            'period_type' => $periodType,
            'period_start' => $start,
            'period_end' => $end,
            'user_diamonds' => $diamonds,
            'created_at' => $start . ' 12:00:00',
            'updated_at' => $start . ' 12:00:00',
        ]);
    }

    /** The predicate all three grids carried before this change. */
    private function baseTargetQuery(int $month, int $year)
    {
        return UserTarget::query()
            ->where('agency_id', $this->agencyId)
            ->where('add_month', $month)
            ->where('add_year', $year);
    }

    /**
     * The grid exactly as Modules/AgencyApp/Http/Controllers/Admin/AgencyController.php:166-190,
     * Concerns/AgencyPortalTrait.php:245-270 and
     * Modules/Bd/Http/Controllers/Portal/AgencyController.php:187-212 now build it. The three
     * are character-identical apart from indentation, so one copy stands for
     * all three.
     */
    private function gridAfter(Agency $agency, int $month, int $year)
    {
        $agencyId = $this->agencyId;

        return $agency
            ->members()
            ->whereHas('targets', function ($query) use ($agencyId, $month, $year) {
                AgencyTargetPeriod::scopeWindow(
                    $query
                        ->where('agency_id', $agencyId)
                        ->where('add_month', $month)
                        ->where('add_year', $year),
                    $month,
                    $year
                );
            })
            ->with(['targets' => function ($query) use ($agencyId, $month, $year) {
                AgencyTargetPeriod::scopeWindow(
                    $query
                        ->where('agency_id', $agencyId)
                        ->where('add_month', $month)
                        ->where('add_year', $year),
                    $month,
                    $year
                )->orderByDesc('period_start')->orderByDesc('id');
            }])
            ->paginate(10, ['*'], 'target_page');
    }

    /** The same grid as it stood before this change. */
    private function gridBefore(Agency $agency, int $month, int $year)
    {
        $agencyId = $this->agencyId;

        return $agency
            ->members()
            ->whereHas('targets', function ($query) use ($agencyId, $month, $year) {
                $query
                    ->where('agency_id', $agencyId)
                    ->where('add_month', $month)
                    ->where('add_year', $year);
            })
            ->with(['targets' => function ($query) use ($agencyId, $month, $year) {
                $query
                    ->where('agency_id', $agencyId)
                    ->where('add_month', $month)
                    ->where('add_year', $year);
            }])
            ->paginate(10, ['*'], 'target_page');
    }

    // ------------------------------------------------------------------ 1

    /** Under monthly the helper hands the query back with nothing appended. */
    public function test_scope_window_appends_nothing_under_monthly(): void
    {
        $this->setPeriod(TargetPeriod::MONTHLY);

        $base = $this->baseTargetQuery(9, 2026);
        $sql = $base->toSql();
        $bindings = $base->getBindings();

        $scoped = AgencyTargetPeriod::scopeWindow($this->baseTargetQuery(9, 2026), 9, 2026);

        $this->assertSame($sql, $scoped->toSql(), 'monthly must not change the compiled SQL.');
        $this->assertSame($bindings, $scoped->getBindings(), 'monthly must not change the bindings.');
    }

    /** An unset / empty / junk setting is monthly, and therefore also a no-op. */
    public function test_scope_window_appends_nothing_when_the_setting_is_missing_or_junk(): void
    {
        $sql = $this->baseTargetQuery(9, 2026)->toSql();

        foreach ([null, '', 'quarterly'] as $value) {
            DB::table('settings')->where('key', AgencyTargetPeriod::SETTING_KEY)->delete();

            if ($value !== null) {
                $this->setPeriod($value);
            }

            Cache::flush();

            $scoped = AgencyTargetPeriod::scopeWindow($this->baseTargetQuery(9, 2026), 9, 2026);

            $this->assertSame(
                $sql,
                $scoped->toSql(),
                'setting ' . var_export($value, true) . ' must resolve to monthly.'
            );
        }
    }

    /** On a short period it appends the window, and only the window. */
    public function test_scope_window_appends_the_window_on_a_daily_period(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 30, 10));
        $this->setPeriod(TargetPeriod::DAILY);

        $scoped = AgencyTargetPeriod::scopeWindow($this->baseTargetQuery(9, 2026), 9, 2026);

        $this->assertStringContainsString('period_start', $scoped->toSql());
        $this->assertSame(
            ['2026-09-30', '2026-09-30'],
            array_slice($scoped->getBindings(), -2),
            'the daily window is one day, so both bounds are that day.'
        );
    }

    // ------------------------------------------------------------------ 2

    /**
     * The live case: monthly rows, monthly setting, the grid the screen runs.
     * Same hosts, same order, same page total, and the same row
     * targets->first() lands on - before and after.
     */
    public function test_monthly_grid_returns_identical_rows_before_and_after(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 15, 10));
        $this->setPeriod(TargetPeriod::MONTHLY);

        $agency = Agency::query()->findOrFail($this->agencyId);

        $expected = [];
        foreach ([111, 222, 333] as $diamonds) {
            $host = $this->seedHost();
            // The month being asked about, plus a neighbouring month that has
            // to stay out of the answer.
            $expected[$host->id] = $this->seedTargetRow($host, 'monthly', '2026-09-01', '2026-09-30', $diamonds);
            $this->seedTargetRow($host, 'monthly', '2026-08-01', '2026-08-31', $diamonds * 10);
        }

        // A member of the same agency with no row in September at all: the
        // whereHas has to keep excluding them.
        $this->seedHost();

        $before = $this->gridBefore($agency, 9, 2026);
        $after = $this->gridAfter($agency, 9, 2026);

        $this->assertSame($before->total(), $after->total());
        $this->assertSame(3, $after->total(), 'the host with no September row must not appear.');
        $this->assertSame(
            $before->pluck('id')->all(),
            $after->pluck('id')->all(),
            'the hosts the grid lists must not move.'
        );

        foreach ($after as $member) {
            $this->assertCount(1, $member->targets, 'monthly holds one row per host per month.');
            $this->assertSame(
                $expected[$member->id],
                $member->targets->first()->id,
                'targets->first() must still land on the September row.'
            );
        }

        $this->assertSame(
            $before->mapWithKeys(fn ($m) => [$m->id => $m->targets->first()->id])->all(),
            $after->mapWithKeys(fn ($m) => [$m->id => $m->targets->first()->id])->all()
        );
    }

    // ------------------------------------------------------------------ 3

    /**
     * Why the added orderByDesc cannot move a monthly number: under monthly the
     * filtered set is one row, because the database refuses a second.
     */
    public function test_a_monthly_window_cannot_hold_two_rows_for_one_host(): void
    {
        $host = $this->seedHost();
        $this->seedTargetRow($host, 'monthly', '2026-09-01', '2026-09-30', 111);

        $this->expectException(QueryException::class);

        $this->seedTargetRow($host, 'monthly', '2026-09-01', '2026-09-30', 999);
    }

    // ------------------------------------------------------------------ 4

    /** The defect itself: thirty daily windows behind one screen row. */
    public function test_daily_period_narrows_thirty_windows_to_the_current_one(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 30, 10));
        $this->setPeriod(TargetPeriod::DAILY);

        $agency = Agency::query()->findOrFail($this->agencyId);
        $host = $this->seedHost();

        for ($day = 1; $day <= 30; $day++) {
            $date = sprintf('2026-09-%02d', $day);
            $this->seedTargetRow($host, 'daily', $date, $date, $day * 100);
        }

        $before = $this->gridBefore($agency, 9, 2026);
        $this->assertCount(30, $before->first()->targets, 'the shape this change is about.');

        $after = $this->gridAfter($agency, 9, 2026);
        $member = $after->first();

        $this->assertCount(1, $member->targets);
        $this->assertSame('2026-09-30', Carbon::parse($member->targets->first()->period_start)->toDateString());
        $this->assertSame(3000, (int) $member->targets->first()->user_diamonds);
    }

    /**
     * A host whose only window in the month is an earlier day drops out of the
     * daily grid - which is correct, and is exactly why item 2 exists: the
     * screen is a window report, not a month report.
     */
    public function test_daily_grid_excludes_a_host_with_no_row_in_the_current_window(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 30, 10));
        $this->setPeriod(TargetPeriod::DAILY);

        $agency = Agency::query()->findOrFail($this->agencyId);
        $host = $this->seedHost();
        $this->seedTargetRow($host, 'daily', '2026-09-03', '2026-09-03', 500);

        $this->assertSame(1, $this->gridBefore($agency, 9, 2026)->total());
        $this->assertSame(0, $this->gridAfter($agency, 9, 2026)->total());
    }

    // ------------------------------------------------------------------ 5

    /** The honest-naming half of item 2. */
    public function test_window_label_is_null_under_monthly(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 15, 10));
        $this->setPeriod(TargetPeriod::MONTHLY);

        $this->assertNull(AgencyTargetPeriod::windowLabel(9, 2026));
        $this->assertNull(AgencyTargetPeriod::windowLabel(8, 2026));
    }

    /** Under a short period an old month's report is ONE window, and says so. */
    public function test_window_label_names_the_last_window_of_an_earlier_month(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 15, 10));
        $this->setPeriod(TargetPeriod::DAILY);

        $this->assertSame('2026-09-15', AgencyTargetPeriod::windowLabel(9, 2026));
        $this->assertSame('2026-08-31', AgencyTargetPeriod::windowLabel(8, 2026));

        $this->setPeriod(TargetPeriod::FIFTEEN_DAYS);

        $this->assertSame('2026-08-16 - 2026-08-31', AgencyTargetPeriod::windowLabel(8, 2026));
    }
}

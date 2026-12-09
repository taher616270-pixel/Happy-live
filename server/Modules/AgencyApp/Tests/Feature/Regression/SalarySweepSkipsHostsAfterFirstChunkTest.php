<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use Modules\AgencyApp\Console\UpdateUserSalaries;
use App\Models\User;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Entities\UsersJoinedAgency;
use Carbon\Carbon;
use Illuminate\Console\OutputStyle;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * UserEarningsTrait::calculateUserSalary() sweeps every agency host whose
 * target_earning_needs_update flag is raised, and the work it does per host CLEARS that
 * flag (HostEarningsService::calculateTarget:94, `$user->target_earning_needs_update =
 * false`).
 *
 * The sweep used to paginate that query with chunk(), which is OFFSET-based:
 *
 *     page 1 -> ORDER BY users.id LIMIT 500 OFFSET 0
 *     page 2 -> ORDER BY users.id LIMIT 500 OFFSET 500
 *
 * Between the two pages the 500 hosts of page 1 leave the WHERE, so page 2's
 * OFFSET 500 counts into a result set that is 500 rows shorter and lands past
 * the hosts that shifted up into those positions. With 1000 eligible hosts the
 * sweep stops dead after 500; with 501 it processes 500 and drops the last one.
 *
 * What that costs depends on which scheduler is running:
 *   - users:update-salaries (Kernel.php:114) runs every ten minutes, so the
 *     skipped hosts are picked up on a later pass — late, not lost.
 *   - users:reset-monthly-diamond (Kernel.php:37) runs ONCE a month and closes
 *     the previous period (ResetUserMonthlyDiamond.php:52). There is no second
 *     pass. Every host the OFFSET jumped over never has that month settled:
 *     no user_target_earnings row, no salary, nothing in the agency's totals.
 *
 * On the demo (7 hosts) one page covers everyone and the fault is invisible.
 * It only appears on a client with real head-count, which is precisely where
 * it is unaffordable.
 *
 * The sweep now uses chunkById() — keyset pagination (WHERE id > lastId) that
 * remembers where it stopped instead of counting rows that are no longer
 * there. Same ORDER BY users.id ASC that chunk() already enforced, same batch
 * size, same per-host arithmetic.
 */
class SalarySweepSkipsHostsAfterFirstChunkTest extends AgencyRegressionTestCase
{
    /**
     * The sweep batches 500 at a time. 501 eligible hosts is the smallest
     * fixture that forces a second page, and under OFFSET pagination it is the
     * 501st host that vanishes.
     */
    private const HOST_COUNT = 501;

    private const MONTH = 7;

    private const YEAR = 2026;

    protected function setUp(): void
    {
        parent::setUp();

        // Same landmine as SalarySweepFailureIsNotSilentTest: this fixture's
        // whole design depends on self::MONTH/YEAR being read as "the period
        // we are standing in" (calculateUserSalary()'s $isCurrentPeriod
        // branch, which is the only one that filters on target_earning_needs_update=1
        // at all - a month close walks every eligible host regardless).
        // Hardcoded against the real wall clock, this silently flipped
        // branches the moment the calendar crossed into the month after
        // MONTH/YEAR (observed 2026-10-01, no code change involved) and the
        // sweep started touching every host instead of only the dirty one.
        // Pinned here instead so the fixture's own month is permanently "now"
        // for every run.
        Carbon::setTestNow(Carbon::create(self::YEAR, self::MONTH, 15, 12, 0, 0, 'UTC'));

        foreach (['user_target_earnings', 'users_joined_agencies'] as $table) {
            if (!Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in meow_qa_test.");
            }
        }

        // The sweep is schema-wide. Park every host this test did not create so
        // the page boundary falls exactly where the fixture puts it and the
        // assertions describe our own rows; DatabaseTransactions rolls it back.
        User::query()->where('target_earning_needs_update', 1)->update(['target_earning_needs_update' => 0]);

        // The trait does no work at all unless this entry is truthy.
        Cache::forever('host_agency', true);

        // Same disease HIGH-4 already fixed in 12 other tests (fifth
        // adversarial review, sixth pass, 2026-09-24): this fixture seeds no
        // tier at all, so every host here falls into calculateRegularTarget()'s
        // "no target matched" branch, which calls RegularTarget::
        // resolveWeights() unconditionally - without these three settings it
        // sums to 0, not 100, and every host in the sweep throws instead of
        // being settled, which is exactly what this file's own assertions
        // (host ids actually visited) depend on not happening.
        foreach (['diamonds' => '100', 'hours' => '0', 'days' => '0'] as $key => $value) {
            DB::table('settings')->where('key', $key)->delete();
            DB::table('settings')->insert(['key' => $key, 'value' => $value]);
            Cache::forget($key);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Cache::flush();
        parent::tearDown();
    }

    /**
     * Both schedulers reach the trait through a Command — that is what supplies
     * $this->error(). Use the real one so the sweep runs exactly as wired.
     */
    private function salaryCommand(): UpdateUserSalaries
    {
        $command = new UpdateUserSalaries();
        $command->setLaravel($this->app);
        $command->setOutput(new OutputStyle(new ArrayInput([]), new BufferedOutput()));

        return $command;
    }

    /**
     * Insert the hosts with one statement rather than the factory: the factory
     * fires the User observer (uid draw, profile + settings rows) and the
     * letter-avatar hook, which at this head-count would dominate the runtime
     * and write 501 avatar files that no transaction rolls back. The sweep
     * reads none of that — only agency_id, type_user and target_earning_needs_update.
     *
     * @return int[] host ids, ascending — the order the sweep must follow
     */
    private function seedHosts(int $agencyId, int $count): array
    {
        $token = substr(md5(uniqid('', true)), 0, 8);
        $now   = now();
        $rows  = [];

        for ($i = 1; $i <= $count; $i++) {
            $rows[] = [
                'name'              => "QA-SWEEP-{$token}-{$i}",
                'email'             => "qa-sweep-{$token}-{$i}@utd.test",
                // 9 digits, outside the 7–8 digit range UserObserver draws
                // from, so it cannot collide with a real row.
                'uid'              => '9' . str_pad((string) $i, 8, '0', STR_PAD_LEFT),
                'agency_id'         => $agencyId,
                'type_user'         => 1,
                'is_host'           => 1,
                'target_earning_needs_update' => 1,
                'monthly_days'      => 0,
                'status'            => 1,
                'created_at'        => $now,
                'updated_at'        => $now,
            ];
        }

        DB::table('users')->insert($rows);

        $ids = User::query()
            ->where('agency_id', $agencyId)
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $this->assertCount($count, $ids, 'fixture sanity: the seeded hosts must be the only members of this agency.');

        $joins = [];
        foreach ($ids as $id) {
            $joins[] = [
                'agency_id'  => $agencyId,
                'user_id'    => $id,
                'type'       => UsersJoinedAgency::JOINED_AS_MEMBER,
                'join_date'  => Carbon::create(self::YEAR, 1, 1, 0, 0, 0, 'UTC'),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::table('users_joined_agencies')->insert($joins);

        return $ids;
    }

    /**
     * The regression itself. One sweep, 501 eligible hosts, and every one of
     * them must come out settled.
     *
     * Before the fix this stops with the 501st host untouched: still flagged,
     * with no salary row for the period — the state a monthly close-out would
     * have left it in permanently.
     */
    public function test_a_single_sweep_settles_every_eligible_host_not_just_the_first_page(): void
    {
        $agencyId = $this->insertAgency();
        $hostIds  = $this->seedHosts($agencyId, self::HOST_COUNT);

        $this->salaryCommand()->calculateUserSalary(month: self::MONTH, year: self::YEAR);

        $settled = UserTargetEarning::query()
            ->whereIn('user_id', $hostIds)
            ->where('month', self::MONTH)
            ->where('year', self::YEAR)
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $missed = array_values(array_diff($hostIds, $settled));

        $this->assertSame(
            [],
            $missed,
            count($missed) . ' of ' . self::HOST_COUNT . ' hosts were never calculated by the sweep. '
            . 'OFFSET pagination over a query whose own filter the loop clears skips rows: '
            . 'page 2 asked for OFFSET 500 of a result set that had just lost 500 rows. '
            . 'Under users:reset-monthly-diamond — which runs once a month — these hosts '
            . 'never get that month settled at all.'
        );

        $stillFlagged = User::query()->whereIn('id', $hostIds)->where('target_earning_needs_update', 1)->count();

        $this->assertSame(
            0,
            $stillFlagged,
            "{$stillFlagged} hosts still carry target_earning_needs_update=1 after a full sweep, "
            . 'which means the sweep never reached them.'
        );
    }

    /**
     * chunkById() orders by users.id ASC — the same order chunk() already
     * enforced through enforceOrderBy(), so the switch changes which hosts get
     * processed, not the sequence they are processed in.
     *
     * user_target_earnings rows are written one per host as the sweep walks it, so
     * their auto-increment ids preserve the processing order.
     */
    public function test_the_sweep_still_walks_hosts_in_ascending_id_order(): void
    {
        $agencyId = $this->insertAgency();
        $hostIds  = $this->seedHosts($agencyId, 12);

        $this->salaryCommand()->calculateUserSalary(month: self::MONTH, year: self::YEAR);

        $processedInWriteOrder = UserTargetEarning::query()
            ->whereIn('user_id', $hostIds)
            ->where('month', self::MONTH)
            ->where('year', self::YEAR)
            ->orderBy('id')
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $this->assertSame(
            $hostIds,
            $processedInWriteOrder,
            'Hosts must still be settled in ascending id order; the pagination changed, the ordering must not.'
        );
    }

    /**
     * The sweep must stay narrow. Reaching every eligible host is not a licence
     * to widen the WHERE — a host outside an agency, or one with nothing new to
     * settle must still be left alone, or the monthly job
     * would rewrite settled rows and mint salaries for accounts that earn none.
     */
    public function test_the_sweep_still_touches_only_eligible_hosts(): void
    {
        $agencyId = $this->insertAgency();

        $eligible   = $this->seedHosts($agencyId, 1)[0];
        $noAgency   = $this->seedOneHost(['agency_id' => 0, 'type_user' => 1, 'target_earning_needs_update' => 1]);
        // a member of an agency is a host whatever his label (owner 11-14: users.type_user is a label of the roles, agencies 1.7.66)
        $staleLabel = $this->seedOneHost(['agency_id' => $agencyId, 'type_user' => 0, 'target_earning_needs_update' => 1]);
        $notFlagged = $this->seedOneHost(['agency_id' => $agencyId, 'type_user' => 1, 'target_earning_needs_update' => 0]);

        $this->salaryCommand()->calculateUserSalary(month: self::MONTH, year: self::YEAR);

        $settled = UserTargetEarning::query()
            ->whereIn('user_id', [$eligible, $noAgency, $staleLabel, $notFlagged])
            ->where('month', self::MONTH)
            ->where('year', self::YEAR)
            ->orderBy('user_id')
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $this->assertSame([$eligible, $staleLabel], $settled, 'Only the flagged members of an agency may be settled by the sweep.');
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function seedOneHost(array $attributes): int
    {
        $token = substr(md5(uniqid('', true)), 0, 12);

        return DB::table('users')->insertGetId(array_merge([
            'name'         => "QA-SWEEP-{$token}",
            'email'        => "qa-sweep-{$token}@utd.test",
            'is_host'      => 1,
            'monthly_days' => 0,
            'status'       => 1,
            'created_at'   => now(),
            'updated_at'   => now(),
        ], $attributes));
    }
}

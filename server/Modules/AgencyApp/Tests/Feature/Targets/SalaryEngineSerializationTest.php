<?php

namespace Modules\AgencyApp\Tests\Feature\Targets;

use Modules\AgencyApp\Console\UpdateUserSalaries;
use Modules\AgencyApp\Entities\TargetGeneration;
use App\Models\User;
use Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod;
use Modules\AgencyApp\Services\Earnings\TargetEarningCloseLedger;
use Modules\AgencyApp\Support\TargetPeriod;
use Carbon\Carbon;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Sleep;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

/**
 * voice-room/meow-live-backend#210.
 *
 * Measured on a client, 2026-09-20 18:40:05-18:40:11: the period had just been
 * switched to fifteen_days, and on the next ten-minute mark agencies:close-target-window
 * (settling 09-01..09-15) and users:update-salaries (opening 09-16..09-30) walked
 * the same hosts - all under BD 20/40 - in the same six seconds. They deadlocked
 * each other inside the engine: 8 of 38 hosts lost by the sweep, every one
 * "Deadlock found" on the bd_monthly_earnings FOR UPDATE (recovered at 18:50 through the
 * dirty bit), and 7 lost by the close pass - hosts 143, 150, 155, 159, 168, 177,
 * 183 - which nothing ever brought back: their 09-01 window has no row today.
 *
 * Pinned here:
 *   1. no scheduled pass enters the engine while another holds it;
 *   2. a host a closing pass lost to a lock conflict is settled, for THAT
 *      window, by the very next sweep;
 *   3. a host the sweep lost comes back next pass, and every pass reports its
 *      duration.
 *
 * The lost host is lost the way production lost it: another writer holds
 * bd_monthly_earnings (a real InnoDB lock, taken on a second MySQL connection) while
 * the pass reaches the host's BD, and the pass's transaction fails on it.
 */
class SalaryEngineSerializationTest extends AgencyRegressionTestCase
{
    private const TIER_DIAMONDS = 500000;

    private const CLOSED_WINDOW = '2026-09-01';

    private const CLAIM = 'earnings:target-window-closed:fifteen_days:2026-09-15 23:59:59';

    /** An agency with a BD: its hosts' transactions go through bd_monthly_earnings. */
    private int $bdAgencyId;

    /** An agency with no BD: its hosts never touch bd_monthly_earnings. */
    private int $plainAgencyId;

    private ?Connection $otherWriter = null;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['targets', 'user_target_earnings', 'settings', 'live_times', 'users_joined_agencies', 'gift_logs', 'bd_monthly_earnings', 'admin_users'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }

        // Every other eligible host in the schema is parked so the passes below
        // describe this fixture only; DatabaseTransactions rolls it back.
        User::query()->where('target_earning_needs_update', 1)->update(['target_earning_needs_update' => 0]);

        $this->setSetting('timezone', 'UTC');
        $this->setSetting('diamonds', '100');
        $this->setSetting('hours', '0');
        $this->setSetting('days', '0');
        $this->setSetting('agency_target_diamonds_per_usd', '1000');
        $this->setSetting('all_target_or_nothing', 'false');
        $this->setSetting(AgencyTargetPeriod::SETTING_KEY, TargetPeriod::FIFTEEN_DAYS);

        Cache::put('host_agency', true);

        $bdId = DB::table('admin_users')->insertGetId([
            'email'   => 'bd210_' . uniqid(),
            'password'   => Hash::make('bd-210-fixture'),
            'name'       => 'BD #210 fixture',
            'type'       => 'bd',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->bdAgencyId    = $this->insertAgency(['bd_id' => $bdId, 'status' => 1]);
        $this->plainAgencyId = $this->insertAgency(['bd_id' => 0, 'status' => 1]);

        TargetGeneration::startNew([[
            'diamonds'      => self::TIER_DIAMONDS,
            'usd'           => 20,
            'agency_share'  => 10,
            'db_percentage' => 3,
            'hours'         => 0,
            'days'          => 0,
            'moment'        => '0,0,0',
            'reel'          => '0,0,0',
        ]], Carbon::create(2020, 1, 1));
    }

    protected function tearDown(): void
    {
        $this->releaseBdSalaries();
        Carbon::setTestNow();
        Cache::flush();

        parent::tearDown();
    }

    private function setSetting(string $key, string $value): void
    {
        DB::table('settings')->updateOrInsert(
            ['key' => $key],
            ['value' => $value, 'created_at' => now(), 'updated_at' => now()]
        );
        \App\Helpers\Common::forgetSettingCaches($key);
    }

    private function seedHost(int $agencyId): User
    {
        $host = $this->makeUser([
            'agency_id'         => $agencyId,
            'type_user'         => 1,
            'monthly_days'      => 0,
            'target_earning_needs_update' => 0,
        ]);

        DB::table('users_joined_agencies')->insert([
            'agency_id'  => $agencyId,
            'user_id'    => $host->id,
            'type'       => 1,
            'join_date'  => Carbon::parse('2025-01-01', 'UTC'),
            'created_at' => Carbon::parse('2025-01-01', 'UTC'),
            'updated_at' => Carbon::parse('2025-01-01', 'UTC'),
        ]);

        return $host->fresh();
    }

    private function receiveGift(User $host, int $diamonds, string $at): void
    {
        DB::table('gift_logs')->insert([
            'giftId'       => 1, 'giftName' => 'QA',
            'roomowner_id' => $host->id,
            'giftNum'      => 1,
            'giftPrice'    => $diamonds,
            'sender_id'    => $host->id,
            'receiver_id'  => $host->id,
            'agency_id'    => $host->agency_id,
            'created_at'   => Carbon::parse($at, 'UTC'),
            'updated_at'   => Carbon::parse($at, 'UTC'),
        ]);

        DB::table('users')->where('id', $host->id)->update(['target_earning_needs_update' => 1]);
    }

    /**
     * Another writer inside bd_monthly_earnings, on its own MySQL connection, holding
     * the locks a pass needs to write the BD's monthly row. The pass under test
     * gives up on it after one second instead of fifty.
     */
    private function holdBdSalariesFromAnotherWriter(): void
    {
        config(['database.connections.mysql_other_writer' => config('database.connections.mysql')]);

        $this->otherWriter = DB::connection('mysql_other_writer');
        $this->otherWriter->beginTransaction();
        $this->otherWriter->select('SELECT id FROM bd_monthly_earnings WHERE month = 9 AND year = 2026 FOR UPDATE');

        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
    }

    private function releaseBdSalaries(): void
    {
        if ($this->otherWriter === null) {
            return;
        }

        $this->otherWriter->rollBack();
        DB::purge('mysql_other_writer');
        $this->otherWriter = null;

        DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
    }

    private function row(User $host, string $periodStart): ?object
    {
        return DB::table('user_target_earnings')
            ->where('user_id', $host->id)
            ->where('period_type', TargetPeriod::FIFTEEN_DAYS)
            ->where('period_start', $periodStart)
            ->first();
    }

    /**
     * The shape of 2026-09-20 18:40, made deterministic: a pass is inside the
     * engine (it holds the lock) when agencies:close-target-window fires. It must wait
     * for it and, when it cannot get it, leave the window unclaimed for its
     * next run - not walk the same hosts alongside it.
     */
    public function test_close_window_does_not_enter_the_engine_while_another_pass_holds_it(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-10 12:00:00', 'UTC'));
        $host = $this->seedHost($this->bdAgencyId);
        $this->receiveGift($host, self::TIER_DIAMONDS, '2026-09-10 12:00:00');

        Carbon::setTestNow(Carbon::parse('2026-09-16 00:00:00', 'UTC'));

        // block() sleeps between attempts; the fake advances the frozen clock
        // by each sleep, so the wait runs its full course in no real time.
        Sleep::fake(true, true);

        $sweep = Cache::lock(UpdateUserSalaries::LOCK, 1800);
        $this->assertTrue($sweep->get(), 'Sanity: the running sweep holds the salary engine lock.');

        Artisan::call('agencies:close-target-window');

        $this->assertNull(
            $this->row($host, self::CLOSED_WINDOW),
            'agencies:close-target-window ran the engine while users:update-salaries was inside it - '
            . 'two passes over the same hosts at once is what deadlocked on a client.'
        );
        $this->assertFalse(
            Cache::has(self::CLAIM) || DB::table('target_earning_window_closes')->where('window_start', self::CLOSED_WINDOW)->exists(),
            'A close pass that did not run must not spend the window\'s once-only claim.'
        );

        $sweep->release();
        Sleep::fake(false);

        Artisan::call('agencies:close-target-window');

        $this->assertNotNull(
            $this->row($host, self::CLOSED_WINDOW),
            'Once the engine is free, the next run settles the window it had to leave.'
        );
    }

    /**
     * A host the close pass lost to a lock conflict on bd_monthly_earnings must be
     * settled for the CLOSED window by the next users:update-salaries run,
     * and paid exactly what a twin with the same diamonds got on time.
     */
    public function test_a_host_the_close_pass_lost_is_settled_for_that_window_by_the_next_sweep(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-10 12:00:00', 'UTC'));
        $lost = $this->seedHost($this->bdAgencyId);
        $twin = $this->seedHost($this->plainAgencyId);

        $this->receiveGift($lost, self::TIER_DIAMONDS, '2026-09-10 12:00:00');
        $this->receiveGift($twin, self::TIER_DIAMONDS, '2026-09-10 12:00:00');

        Carbon::setTestNow(Carbon::parse('2026-09-16 00:00:00', 'UTC'));

        $this->holdBdSalariesFromAnotherWriter();
        Artisan::call('agencies:close-target-window');
        $this->releaseBdSalaries();

        $this->assertNull($this->row($lost, self::CLOSED_WINDOW), 'Sanity: the lock conflict cost the close pass this host.');
        $paid = $this->row($twin, self::CLOSED_WINDOW);
        $this->assertNotNull($paid, 'Sanity: the rest of the close pass runs.');
        $this->assertGreaterThan(0.0, (float) $paid->earning_usd, 'Sanity: the twin cleared the tier.');

        // The other writer is long gone and the ordinary ten-minute sweep comes
        // round. Nothing else will ever look at the 09-01 window again: its
        // claim is spent and the dirty bit only reaches 09-16.
        Carbon::setTestNow(Carbon::parse('2026-09-16 00:10:00', 'UTC'));
        $exit = Artisan::call('users:update-salaries');

        $settled = $this->row($lost, self::CLOSED_WINDOW);

        $this->assertNotNull(
            $settled,
            'The host the close pass lost was never settled for the window he was lost from '
            . '(seven hosts on a client have no 09-01 row to this day).'
        );
        $this->assertSame((float) self::TIER_DIAMONDS, (float) $settled->achieved_diamond);
        $this->assertSame(
            round((float) $paid->earning_usd, 4),
            round((float) $settled->earning_usd, 4),
            'Settled late, paid the same as the twin settled on time.'
        );
        $this->assertSame(0, $exit, 'Nothing is left unsettled, so the sweep reports success.');
        $this->assertTrue(TargetEarningCloseLedger::open()->isEmpty(), 'Nothing left open.');
    }

    /**
     * The sweep's own lost host comes back on the next pass, and every pass
     * writes one timestamped line with its duration to the command output the
     * scheduler appends to update-user-salaries.log - the figure #210 could
     * not answer because a successful pass printed nothing at all.
     */
    public function test_every_sweep_pass_reports_its_duration_and_a_lost_host_is_back_next_pass(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-20 18:40:00', 'UTC'));
        $lost = $this->seedHost($this->bdAgencyId);
        $this->receiveGift($lost, self::TIER_DIAMONDS, '2026-09-20 12:00:00');

        $this->holdBdSalariesFromAnotherWriter();
        $exit = Artisan::call('users:update-salaries');
        $output = Artisan::output();
        $this->releaseBdSalaries();

        $this->assertSame(1, $exit, 'A pass that lost a host is not a success.');
        $this->assertMatchesRegularExpression(
            '/\[2026-09-20 18:40:00\] salary pass sweep period=2026-09 attempted=1 failed=1 duration_ms=\d+/',
            $output,
            'Each pass must say when it ran, how many hosts it attempted and lost, and how long it took.'
        );
        $this->assertNull($this->row($lost, '2026-09-16'), 'Sanity: the lock conflict cost the sweep this host.');
        $this->assertSame(1, (int) User::whereKey($lost->id)->value('target_earning_needs_update'), 'The lost host stays queued.');

        Carbon::setTestNow(Carbon::parse('2026-09-20 18:50:00', 'UTC'));
        $exit = Artisan::call('users:update-salaries');

        $this->assertSame(0, $exit);
        $this->assertMatchesRegularExpression(
            '/\[2026-09-20 18:50:00\] salary pass sweep period=2026-09 attempted=1 failed=0 duration_ms=\d+/',
            Artisan::output()
        );
        $row = $this->row($lost, '2026-09-16');
        $this->assertNotNull($row, 'The next pass picked the lost host up.');
        $this->assertSame((float) self::TIER_DIAMONDS, (float) $row->achieved_diamond);
    }

    /**
     * Review LOW-5: a host that fails every time (a negative monthly counter -
     * MySQL 1264 on the unsigned diamond columns) is retried a bounded number
     * of times, then given up on: out of the register, into a record the
     * morning report shows, loud on the tick it happens. And the admin confirm
     * button's sweep (--skip-backlog, an HTTP request) never runs the backlog.
     */
    public function test_a_host_that_always_fails_is_given_up_on_after_bounded_retries_and_never_from_the_admin_path(): void
    {
        $this->setSetting(AgencyTargetPeriod::SETTING_KEY, TargetPeriod::MONTHLY);

        Carbon::setTestNow(Carbon::parse('2026-08-10 12:00:00', 'UTC'));
        $broken = $this->seedHost($this->plainAgencyId);
        DB::table('monthly_diamond_receives')->insert([
            'user_id' => $broken->id, 'agency_id' => $this->plainAgencyId, 'monthly_diamond_received' => -1,
            'month' => '8', 'year' => '2026', 'old_diamond' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('users')->where('id', $broken->id)->update(['target_earning_needs_update' => 1]);

        // The August close loses him.
        Carbon::setTestNow(Carbon::parse('2026-09-01 00:00:00', 'UTC'));
        $this->assertSame(1, Artisan::call('users:reset-monthly-diamond'));

        $register = TargetEarningCloseLedger::open();
        $this->assertCount(1, $register, 'Sanity: the month close recorded the host it lost.');
        $entry = $register->first();
        $this->assertSame($broken->id, (int) $entry->user_id);
        $this->assertSame(TargetPeriod::MONTHLY, $entry->period_type);
        $this->assertSame('2026-08-01', $entry->window_start);

        // The admin path does not touch the backlog.
        Carbon::setTestNow(Carbon::parse('2026-09-01 00:05:00', 'UTC'));
        Artisan::call('users:update-salaries', ['--skip-backlog' => true]);
        $this->assertEquals(
            $register->toArray(),
            TargetEarningCloseLedger::open()->toArray(),
            'The admin confirm button ran the retry backlog inside an HTTP request.'
        );

        for ($tick = 1; $tick <= UpdateUserSalaries::MAX_UNSETTLED_ATTEMPTS; $tick++) {
            Carbon::setTestNow(Carbon::parse('2026-09-01 00:00:00', 'UTC')->addMinutes(10 * $tick));
            $exit = Artisan::call('users:update-salaries');
            $this->assertSame(1, $exit, "Tick {$tick}: a host still failing is not a success.");
        }

        $this->assertSame(
            true,
            TargetEarningCloseLedger::open()->isEmpty(),
            'A host that fails every time is retried forever.'
        );
        $gaveUp = TargetEarningCloseLedger::gaveUp();
        $this->assertSame([$broken->id], $gaveUp->pluck('user_id')->map(fn ($id) => (int) $id)->all(), 'Given up on - and on record.');
        $this->assertSame(8, (int) $gaveUp->first()->month);
        $this->assertSame(UpdateUserSalaries::MAX_UNSETTLED_ATTEMPTS, (int) $gaveUp->first()->attempts);

        Carbon::setTestNow(Carbon::parse('2026-09-01 01:10:00', 'UTC'));
        $this->assertSame(0, Artisan::call('users:update-salaries'), 'Once given up on, the sweep stops failing on him.');

        Artisan::call('appgo:watch-disk');
        $this->assertStringContainsString((string) $broken->id, Artisan::output(), 'The morning report names him.');
    }

    /**
     * Fourth review, M2: a close pass killed mid-way (a container restart
     * during a deploy at a window boundary). The claim was a Cache::add taken
     * before the pass, so the window read "closed" and the hosts the dead pass
     * never reached were never calculated and never recorded. The claim is in
     * target_earning_window_closes now, 'running' until the pass runs through, and the
     * next run resumes it.
     */
    /**
     * Fourth review: the code before the DB gate wrote its cache marker BEFORE
     * the pass. On the first run after the switch-over there is a marker and
     * no DB row - that marker proves a pass started, not that it finished.
     */
    public function test_a_legacy_cache_marker_without_a_db_row_is_not_taken_as_closed(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-10 12:00:00', 'UTC'));
        $reached = $this->seedHost($this->plainAgencyId);
        $neverReached = $this->seedHost($this->plainAgencyId);
        $this->receiveGift($reached, self::TIER_DIAMONDS, '2026-09-10 12:00:00');
        $this->receiveGift($neverReached, self::TIER_DIAMONDS, '2026-09-10 12:00:00');

        Carbon::setTestNow(Carbon::parse('2026-09-16 00:00:00', 'UTC'));
        Cache::put(self::CLAIM, true, now()->addDays(40));
        $dead = new \Modules\AgencyApp\Console\CloseTargetWindow();
        $dead->setLaravel($this->app);
        $dead->setOutput(new \Illuminate\Console\OutputStyle(new \Symfony\Component\Console\Input\ArrayInput([]), new \Symfony\Component\Console\Output\BufferedOutput()));
        $dead->calculateUserSalary(anchor: Carbon::parse('2026-09-15 23:59:59', 'UTC'), onlyHostIds: [$reached->id]);
        $paid = $this->row($reached, self::CLOSED_WINDOW);
        $this->assertFalse(DB::table('target_earning_window_closes')->where('window_start', self::CLOSED_WINDOW)->exists(), 'Sanity: old code, no DB row.');

        Carbon::setTestNow(Carbon::parse('2026-09-16 00:40:00', 'UTC'));
        $this->assertSame(0, Artisan::call('agencies:close-target-window'));

        $this->assertNotNull($this->row($neverReached, self::CLOSED_WINDOW), 'The legacy switch-over closed a window whose pass never finished.');
        $this->assertSame(
            round((float) $paid->earning_usd, 4),
            round((float) $this->row($reached, self::CLOSED_WINDOW)->earning_usd, 4),
            'The host the old pass already settled is neither paid twice nor taken back.'
        );
        $this->assertSame('closed', DB::table('target_earning_window_closes')->where('window_start', self::CLOSED_WINDOW)->value('status'));
    }

    public function test_a_close_pass_killed_mid_way_is_resumed_by_the_next_run(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-10 12:00:00', 'UTC'));
        $reached = $this->seedHost($this->plainAgencyId);
        $neverReached = $this->seedHost($this->plainAgencyId);
        $this->receiveGift($reached, self::TIER_DIAMONDS, '2026-09-10 12:00:00');
        $this->receiveGift($neverReached, self::TIER_DIAMONDS, '2026-09-10 12:00:00');

        // The dead pass: it claimed the window (the old cache marker and the
        // new row both, whichever the code in place writes), settled the first
        // host, and the process was killed before the second.
        Carbon::setTestNow(Carbon::parse('2026-09-16 00:00:00', 'UTC'));
        Cache::put(self::CLAIM, true, now()->addDays(40));
        DB::table('target_earning_window_closes')->insert([
            'period_type' => TargetPeriod::FIFTEEN_DAYS, 'window_start' => self::CLOSED_WINDOW, 'window_end' => '2026-09-15',
            'status' => 'running', 'runs' => 1, 'started_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $dead = new \Modules\AgencyApp\Console\CloseTargetWindow();
        $dead->setLaravel($this->app);
        $dead->setOutput(new \Illuminate\Console\OutputStyle(new \Symfony\Component\Console\Input\ArrayInput([]), new \Symfony\Component\Console\Output\BufferedOutput()));
        $dead->calculateUserSalary(anchor: Carbon::parse('2026-09-15 23:59:59', 'UTC'), onlyHostIds: [$reached->id]);
        $paid = $this->row($reached, self::CLOSED_WINDOW);
        $this->assertNotNull($paid, 'Sanity: the dead pass settled the first host.');
        $this->assertNull($this->row($neverReached, self::CLOSED_WINDOW), 'Sanity: and died before the second.');

        // The engine lock of the dead process has expired; the next tick.
        Carbon::setTestNow(Carbon::parse('2026-09-16 00:40:00', 'UTC'));
        $this->assertSame(0, Artisan::call('agencies:close-target-window'));

        $resumed = $this->row($neverReached, self::CLOSED_WINDOW);
        $this->assertNotNull($resumed, 'A host the killed close pass never reached was never settled.');
        $this->assertSame((float) self::TIER_DIAMONDS, (float) $resumed->achieved_diamond);
        $this->assertSame(
            round((float) $paid->earning_usd, 4),
            round((float) $this->row($reached, self::CLOSED_WINDOW)->earning_usd, 4),
            'The host the dead pass already settled is neither paid twice nor taken back.'
        );
        $this->assertSame(1, DB::table('user_target_earnings')->where('user_id', $reached->id)->where('period_start', self::CLOSED_WINDOW)->count());
        $this->assertSame('closed', DB::table('target_earning_window_closes')->where('window_start', self::CLOSED_WINDOW)->value('status'));
    }

    /** M2: the database is the gate - a cache flush does not re-open a closed window. */
    public function test_a_cache_flush_does_not_let_a_closed_window_be_closed_again(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-10 12:00:00', 'UTC'));
        $host = $this->seedHost($this->plainAgencyId);
        $this->receiveGift($host, self::TIER_DIAMONDS, '2026-09-10 12:00:00');

        Carbon::setTestNow(Carbon::parse('2026-09-16 00:00:00', 'UTC'));
        Artisan::call('agencies:close-target-window');
        $this->assertStringContainsString('salary pass close-window', Artisan::output(), 'Sanity: the window was closed once.');
        $this->assertSame('closed', DB::table('target_earning_window_closes')->where('window_start', self::CLOSED_WINDOW)->value('status'));

        Artisan::call('cache:clear');
        Cache::put('host_agency', true);

        Carbon::setTestNow(Carbon::parse('2026-09-16 00:10:00', 'UTC'));
        Artisan::call('agencies:close-target-window');

        $this->assertStringNotContainsString(
            'salary pass close-window',
            Artisan::output(),
            'A cache flush let agencies:close-target-window close an already closed window again.'
        );
    }
}

<?php

namespace Modules\AgencyApp\Console;

use Modules\AgencyApp\Traits\Earnings\UserEarningsTrait;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class UpdateUserSalaries extends Command
{
    use UserEarningsTrait;

    /**
     * THE SALARY ENGINE LOCK, not only this command's (#210). Every scheduled
     * pass of calculateUserSalary() holds it - this sweep, agencies:close-target-window
     * and users:reset-monthly-diamond - so no two of them are ever inside the
     * engine at once.
     *
     * Two passes over the same hosts deadlock inside the engine, and no lock
     * ORDER can prevent it. A host's transaction does locking reads for rows
     * that may not exist yet (its window's user_target_earnings row, the BD's
     * bd_monthly_earnings month row), which take GAP locks two transactions can both
     * hold, and then inserts into those gaps; and UserEarningsObserver locks
     * agency_target_earnings BEFORE bd_monthly_earnings when it creates a salary row but
     * AFTER it when it updates one. Reproduced locally with the two real
     * commands started together over 40 hosts under one BD: 4 of 10 runs lost
     * hosts, on "select * from bd_monthly_earnings ... for update" (the production
     * statement), "insert into bd_monthly_earnings", "update agency_target_earnings" and a
     * user_target_earnings insert-intention against a user_target gap; with this lock
     * shared, 10 of 10 clean. Measured on a client 2026-09-20 18:40:05-11:
     * agencies:close-target-window (settling 09-01..09-15) and this sweep (opening
     * 09-16..09-30) walked the same hosts in the same six seconds - 8 of 38
     * lost here, 7 there.
     */
    public const LOCK = 'users:update-salaries:running';

    /**
     * Distinct from Command::SUCCESS (0), returned when the lock above is
     * already held (adversarial review 2026-09-23): TargetController::confirm()
     * calls this command via Artisan::call() to settle the OLD ladder's window
     * before inserting a new generation, and used to treat any exit code that
     * was not itself an exception as "the sweep ran" - SUCCESS is exactly what
     * a skipped run also returns, so confirm() could not tell "settled" from
     * "a scheduled sweep held the lock and nothing happened" and inserted the
     * new generation either way. A caller that only checks for non-zero would
     * still treat this as failure-shaped and correctly refuse to proceed.
     */
    public const SKIPPED = 3;

    /**
     * Last instant a round of this command actually ran to completion — not
     * whether every host in it succeeded (calculateUserSalary() already
     * reports that through $this->salaryFailures and the exit code). Stored
     * forever, never on the 30-minute lock's own TTL, so a cache flush cannot
     * make a live sweep look dead; only the absence of a fresh write does
     * that. appgo:watch-disk (Kernel.php ->dailyAt('06:00')) reads it and
     * flags anything older than 30 minutes — this command used to be able to
     * stop firing with nothing to say so (#189), the gap the open-my-store
     * screen used to paper over by recalculating inline on every visit.
     */
    public const HEARTBEAT_KEY = 'earnings:salary-sweep-heartbeat';

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'users:update-salaries {--skip-backlog : leave the month close and the closing-pass retries to the scheduler}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'add user achievements after 30 day';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        // Held by the command itself, not only by the scheduler's
        // withoutOverlapping(): the targets confirm button runs this through
        // Artisan::call, which never sees the scheduler's mutex, and ran a
        // second sweep over the same hosts while the scheduled one was mid-way
        // (voice-room/meow-live-backend#106). Skipping is safe - the sweep
        // already running recalculates every dirty host. Same 30 minutes as
        // the scheduler's expiry, so a killed run cannot silence it for longer.
        $lock = Cache::lock(self::LOCK, 1800);

        if (! $lock->get()) {
            Log::info('users:update-salaries skipped: another sweep holds ' . self::LOCK);
            $this->info('users:update-salaries is already running - skipped.');

            return self::SKIPPED;
        }

        try {
            // First what the closing passes left behind (#210): the hosts they
            // lost, for the window they were lost from, then last month's close
            // if nothing has closed it yet - before this pass touches the new
            // month. In that order so a host the month close loses is retried
            // on the next tick, not burned against its own throttle key now.
            // Not from the admin confirm button (--skip-backlog): that is an
            // HTTP request, and the backlog is the scheduler's job.
            $unsettled = [];

            if (! $this->option('skip-backlog')) {
                $unsettled = $this->settleUnsettledClosingPasses();
                $unsettled += $this->settlePendingMonthClose();
            }

            $this->calculateUserSalary();

            // Written whether or not individual hosts failed: a round that ran
            // and logged per-host errors is still proof the command itself is
            // alive, which is the only thing this stamp answers.
            Cache::forever(self::HEARTBEAT_KEY, now()->toISOString());
        } finally {
            $lock->release();
        }

        // A sweep that could not calculate a host has not done its job. It used
        // to return SUCCESS anyway, so the only trace was a Log::error line in a
        // file the daily disk guard deletes — nothing a supervisor, a health
        // check or the next morning could see. The exit code is the one signal
        // that survives the log rotation.
        if ($this->salaryFailures !== [] || $unsettled !== []) {
            return Command::FAILURE;
        }

//        $this->info(now()->toDateTimeString() . ' '. $this->signature . ' Run successful...');

        return Command::SUCCESS;
    }


}

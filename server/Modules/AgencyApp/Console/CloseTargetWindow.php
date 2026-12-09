<?php

namespace Modules\AgencyApp\Console;

use Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod;
use Modules\AgencyApp\Services\Earnings\TargetEarningCloseLedger;
use Modules\AgencyApp\Support\TargetPeriod;
use Modules\AgencyApp\Traits\Earnings\UserEarningsTrait;
use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Settle a target window once, at the moment it ends.
 *
 * WHY IT HAS TO EXIST. The salary engine is reached only through
 * `users:update-salaries`, which fires on the ten-minute mark and only over
 * hosts carrying target_earning_needs_update = 1 — a bit raised by receiving a gift and
 * by nothing else. Two things therefore fall outside every window:
 *
 *   The last ten minutes. 23:50 is the final sweep that can still see today.
 *   A gift at 23:55 raises the bit, and the 00:00 sweep spends that bit on
 *   TOMORROW, because the engine derives its bounds from "now". Measured in
 *   tests/Feature/Targets/DailyWindowIntegrityTest: a host one diamond short of
 *   a $100.00 tier at 23:50 who clears it at 23:55 closed the day on 499,999
 *   diamonds and $0.00.
 *
 *   The hours after the last gift. The live hours stored in the salary row are
 *   the hours as of the last gift, not as of the window's end. Same test: a
 *   host who was gifted at 08:00 with one hour live and then streamed five more
 *   closed the day on achieved_hours = 1 and $55.00 instead of 6 and $75.00.
 *
 * MONTHLY ALREADY HAS ONE, and that is why this command refuses to run on it.
 * `users:reset-monthly-diamond` recalculates the month that ended at 00:00 on
 * the 1st, which is exactly this pass under a different name. Doing it twice is
 * two chances to restate a row that has already been paid out. The period
 * setting defaults to monthly and is monthly on every live client today, so on
 * the five databases this command starts life as a no-op and moves no figure
 * that exists.
 *
 * IT NEVER REACHES FURTHER BACK THAN ONE WINDOW. The window it settles is
 * derived from the clock — the one whose last instant is one second before the
 * current window's first — so a run can only ever touch the window that has
 * just ended. Windows that closed before this command shipped are history and
 * stay exactly as they are; repairing those retroactively changes amounts hosts
 * have already been credited with, which is the owner's decision and not the
 * scheduler's.
 */
class CloseTargetWindow extends Command
{
    use UserEarningsTrait;

    protected $signature = 'agencies:close-target-window {--wait=300 : seconds to wait for the salary engine lock}';

    /** the old name keeps working (cron / runbooks); an alias is not a command of the `targets` namespace (ArtisanNamespaces skips aliases) */
    protected $aliases = ['targets:close-window'];

    protected $description = 'Recalculate every agency host for the target window that has just ended';

    public function handle(): int
    {
        $type = AgencyTargetPeriod::type();

        if ($type === TargetPeriod::MONTHLY) {
            return Command::SUCCESS;
        }

        // One second before the current window opened = the last instant of the
        // window that just closed. Derived from TargetPeriod so it cannot
        // disagree with the engine about where the boundary is.
        [$currentStart] = TargetPeriod::bounds($type);
        $closedAt = $currentStart->copy()->subSecond();

        // Once per window, not once per run, and the gate is the database
        // (target_earning_window_closes), not the cache (#210, fourth review, M2). The
        // claim used to be a Cache::add taken BEFORE the pass: a process killed
        // mid-pass (a container restart during a deploy at a window boundary)
        // left the window claimed with hosts never calculated and never
        // recorded, and a cache flush let a closed window be closed again.
        [$windowStart, $windowEnd] = AgencyTargetPeriod::bounds($closedAt, $type);
        $windowStart = $windowStart->format('Y-m-d');
        $windowEnd   = $windowEnd->format('Y-m-d');

        if (TargetEarningCloseLedger::windowClose($type, $windowStart)?->status === TargetEarningCloseLedger::STATUS_CLOSED) {
            return Command::SUCCESS;
        }

        // The salary engine lock, shared with users:update-salaries and
        // users:reset-monthly-diamond (UpdateUserSalaries::LOCK says which
        // deadlock it prevents). All of them fire on the ten-minute mark, so
        // this pass waits its turn instead of skipping: the wait is one sweep,
        // seconds on every client measured. Not acquired in time means not
        // claimed either, so the next tick settles the window.
        $lock = Cache::lock(UpdateUserSalaries::LOCK, 1800);

        try {
            $lock->block((int) $this->option('wait'));
        } catch (LockTimeoutException) {
            Log::warning('agencies:close-target-window did not get the salary engine lock; the next run settles the window', [
                'period_type' => $type,
                'window_end'  => $closedAt->toDateTimeString(),
            ]);
            $this->warn('agencies:close-target-window: salary engine busy - window left for the next run.');

            return UpdateUserSalaries::SKIPPED;
        }

        try {
            $claim = TargetEarningCloseLedger::windowClose($type, $windowStart);

            if ($claim?->status === TargetEarningCloseLedger::STATUS_CLOSED) {
                return Command::SUCCESS;
            }

            // No DB row means the window was never proven closed. The old
            // cache marker is NOT taken as proof: the code before this gate
            // wrote it BEFORE the pass, so a pass killed mid-way left the
            // marker and unpaid hosts (fourth review, #210). The pass is run
            // instead - idempotent and floored, so a window the old code did
            // finish costs one extra pass and pays nothing twice.

            // 'running' found here means a pass died on this window: this run
            // holds the engine lock, so nothing else is on it. The pass is run
            // again from the top - idempotent (same rows, same ledger, the
            // wallet moves by the difference) and floored, so what the dead
            // pass already wrote is neither paid twice nor taken back.
            if ($claim !== null) {
                Log::warning('agencies:close-target-window resuming a window whose previous pass never finished', [
                    'period_type'  => $type,
                    'window_start' => $windowStart,
                    'runs'         => (int) $claim->runs,
                    'started_at'   => $claim->started_at,
                ]);
            }

            TargetEarningCloseLedger::claimWindow($type, $windowStart, $windowEnd);

            $this->calculateUserSalary(anchor: $closedAt);

            // Closed once the pass ran through, failed hosts or not: those
            // are in target_earning_unsettled_hosts, and retried from there.
            TargetEarningCloseLedger::markWindowClosed($type, $windowStart, $windowEnd);
        } finally {
            $lock->release();
        }

        if ($this->salaryFailures !== []) {
            // The marker stays claimed on purpose. Re-running the whole pass
            // ten minutes later to retry a handful of hosts would drag every
            // host of the client through it again. The dirty bit cannot bring
            // them back either - it only reaches the window that is open now -
            // so calculateUserSalary() has recorded them against THIS window
            // in target_earning_unsettled_hosts, and the next users:update-salaries
            // run settles exactly them (salary:unsettled lists them)
            // (#210: seven hosts lost here on a client 2026-09-20 never came back).
            Log::critical('agencies:close-target-window left hosts uncalculated for a window that has closed', [
                'period_type' => $type,
                'window_end'  => $closedAt->toDateTimeString(),
                'failed'      => count($this->salaryFailures),
                'user_ids'    => array_keys($this->salaryFailures),
                'errors'      => $this->salaryFailures,
            ]);

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}

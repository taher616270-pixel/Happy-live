<?php

namespace Modules\AgencyApp\Console;

use App\Models\User;
use Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod;
use Modules\AgencyApp\Services\Earnings\TargetEarningCloseLedger;
use Modules\AgencyApp\Support\TargetPeriod;
use Modules\AgencyApp\Traits\Earnings\UserEarningsTrait;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Settle one host for one CLOSED window, by hand, through the same engine the
 * scheduled passes use (voice-room/meow-live-backend#210) - the tool a host
 * the retry gave up on (salary:unsettled) is settled with once the cause is
 * fixed. Same arithmetic, same floors (HostEarningsService never takes back
 * money a row already paid), same salary engine lock; it only picks WHICH
 * host and WHICH window. The matching target_earning_unsettled_hosts row is marked
 * settled when the engine succeeds.
 *
 * It refuses an open window - the ordinary sweep owns that - and a window
 * start that is not the start of a window of that period type.
 */
class SettleSalaryHost extends Command
{
    use UserEarningsTrait;

    protected $signature = 'salary:settle-host
        {user_id : the host}
        {--window-start= : first day of the closed window, Y-m-d}
        {--period= : period type the window ran on (daily, weekly, fifteen_days, monthly); defaults to the live one}
        {--wait=60 : seconds to wait for the salary engine lock}';

    protected $description = 'Settle one host for one closed target window through the salary engine';

    public function handle(): int
    {
        $userId = (int) $this->argument('user_id');
        $period = $this->option('period') ?: AgencyTargetPeriod::type();

        if (! in_array($period, TargetPeriod::TYPES, true)) {
            $this->error("Unknown period type '{$period}'.");

            return Command::INVALID;
        }

        if (! $this->option('window-start') || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->option('window-start'))) {
            $this->error('--window-start=Y-m-d is required.');

            return Command::INVALID;
        }

        [$start, $end] = AgencyTargetPeriod::bounds(Carbon::parse($this->option('window-start'), config('app.timezone')), $period);

        if ($start->format('Y-m-d') !== $this->option('window-start')) {
            $this->error(sprintf('%s is not the start of a %s window (that day belongs to %s..%s).', $this->option('window-start'), $period, $start->format('Y-m-d'), $end->format('Y-m-d')));

            return Command::INVALID;
        }

        if ($end->greaterThanOrEqualTo(now())) {
            $this->error('That window is still open; the ten-minute sweep settles it.');

            return Command::INVALID;
        }

        if (\App\Support\FeatureCalls::call('unit_targets.is_unit', false) || ! Cache::get('host_agency')) {
            $this->error('The tiered salary engine is not running (unit system on, or host_agency off).');

            return Command::FAILURE;
        }

        $host = User::query()->whereKey($userId)->where('agency_id', '!=', 0)->first();

        if ($host === null) {
            $this->error("User {$userId} is not an agency host; the engine prices a host against the agency he is in now.");

            return Command::FAILURE;
        }

        $row = DB::table('target_earning_unsettled_hosts')->where([
            'user_id'      => $userId,
            'window_start' => $start->format('Y-m-d'),
            'period_type'  => $period,
        ])->first();

        $moved = TargetEarningCloseLedger::agencyMismatch(
            $userId,
            (int) $host->agency_id,
            $row?->agency_id !== null ? (int) $row->agency_id : null,
            $end->format('Y-m-d')
        );

        if ($moved !== null) {
            // Refused, and the record stays exactly as open (or given up) as it
            // was - never settled - with the reason on it (#210, M1).
            if ($row !== null) {
                TargetEarningCloseLedger::flag((int) $row->id, $moved);
            }

            $this->error("Refused: {$moved}.");

            return Command::FAILURE;
        }

        // Replay exactly what the closing pass ran with when there is a record
        // of it; otherwise the window's own last instant, which is what
        // agencies:close-target-window anchors on.
        $anchor = $row !== null ? TargetEarningCloseLedger::anchorOf($row) : $end->copy();
        [$month, $year] = $row !== null
            ? [(int) $row->month, (int) $row->year]
            : AgencyTargetPeriod::filedMonth($start);

        $lock = Cache::lock(UpdateUserSalaries::LOCK, 1800);

        try {
            $lock->block((int) $this->option('wait'));
        } catch (LockTimeoutException) {
            $this->error('The salary engine is busy; try again in a minute.');

            return UpdateUserSalaries::SKIPPED;
        }

        try {
            $this->calculateUserSalary($month, $year, $anchor, [$userId], $period);
        } finally {
            $lock->release();
        }

        if (! in_array($userId, $this->salaryAttempted, true)) {
            $this->error('Another pass is on this host right now; try again in a minute.');

            return UpdateUserSalaries::SKIPPED;
        }

        if ($this->salaryFailures !== []) {
            if ($row !== null) {
                TargetEarningCloseLedger::markFailedAttempt((int) $row->id, (int) $row->attempts, $this->salaryFailures[$userId], $row->gave_up_at !== null);
            }

            return Command::FAILURE;
        }

        if ($row !== null) {
            TargetEarningCloseLedger::markSettled([(int) $row->id]);
        }

        $salary = DB::table('user_target_earnings')
            ->where('user_id', $userId)
            ->where('period_type', $period)
            ->where('period_start', $start->format('Y-m-d'))
            ->orderByDesc('earning_usd')
            ->first(['id', 'earning_usd', 'achieved_diamond']);

        $this->info(sprintf(
            'Settled user %d for %s %s..%s: user_target_earnings #%s, earning_usd=%s, achieved_diamond=%s%s.',
            $userId,
            $period,
            $start->format('Y-m-d'),
            $end->format('Y-m-d'),
            $salary->id ?? '-',
            $salary->earning_usd ?? '-',
            $salary->achieved_diamond ?? '-',
            $row !== null ? ', record #' . $row->id . ' marked settled' : ''
        ));

        return Command::SUCCESS;
    }
}

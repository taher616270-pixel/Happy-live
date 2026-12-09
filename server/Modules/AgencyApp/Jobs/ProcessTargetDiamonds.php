<?php

namespace Modules\AgencyApp\Jobs;

use Illuminate\Database\Eloquent\Model;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Entities\MonthlyDiamondReceive;
use Modules\AgencyApp\Support\TargetPeriod;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class ProcessTargetDiamonds implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;

    public $backoff = [60, 120, 300];

    /** a level of the ladder (Contracts\TargetLadder): the model the ladder's owner gives */
    protected Model $target;

    public function __construct(Model $target)
    {
        $this->target = $target;
    }


    public function handle()
    {
        $this->processSalaries();
    }


    protected function processSalaries(): void
    {
        $target = $this->target;
        // UserTargetEarning.month/year are written by HostEarningsService against the
        $now = Carbon::now();
        $month = $now->month;
        $year = $now->year;

        // Monthly rows only. Closing a row is half of an act whose other half is
        // consuming the tier from monthly_diamond_receives, and only a monthly
        // window is scored from that counter. A daily or weekly window is scored
        // from the gift ledger, which nothing here consumes, so closing its row
        // made the next sweep open a second row for the same window and the
        // creating observer credited the whole tier again
        // (voice-room/meow-live-backend#106). Those windows end at their own
        // boundary; the next window gets a row of its own.
        $salaries = UserTargetEarning::where('target_id', $target->id)
            ->where('period_type', TargetPeriod::MONTHLY)
            ->where('is_finished', false)
            ->where('month', $month)
            ->where('year', $year)
            ->get();

        foreach ($salaries as $salary) {
            $this->processSingleSalary($salary, $target, $month, $year);
        }
    }


    protected function processSingleSalary(UserTargetEarning $salary, Model $target, int $month, int $year): void
    {
        // Closing the salary row and consuming its tier from the monthly
        // counter are one accounting act, so they commit together or not at
        // all. They used to be two autocommitted statements: a crash between
        // them left the row closed with the tier never consumed, which is the
        // same end state as the exact-hit bug fixed below — the next
        // HostEarningsService pass re-matches the tier and pays it again.
        DB::transaction(function () use ($salary, $target, $month, $year) {
            // the user first, then the row: the order a transfer locks in (Youssef 11-13); a host moved meanwhile is not consumed here
            $agencyNow = (int) \App\Models\User::query()->whereKey($salary->user_id)->lockForUpdate()->value('agency_id');
            $claimed = UserTargetEarning::whereKey($salary->getKey())
                ->where('is_finished', false)
                ->lockForUpdate()
                ->first();

            if (! $claimed || (int) $claimed->user_agency_id !== $agencyNow) {
                return;
            }

            $agencyId = $claimed->user_agency_id;
            // what a transfer carried into this window, read under the lock: the tier is taken from the carried diamonds first, then
            // from this agency's counter, so the next row does not pay the same tier again from the carried ones
            $carry = \Modules\AgencyApp\Services\Earnings\HostTransferCarry::of(
                (int) $claimed->user_id, $agencyNow, (string) $claimed->period_type, Carbon::parse($claimed->period_start)->format('Y-m-d'), true
            );
            $current_diamond_record = MonthlyDiamondReceive::where('user_id', $claimed->user_id)
                ->where('agency_id', $agencyId)
                ->where('month', $month)
                ->where('year', $year)
                ->lockForUpdate()
                ->first();

            $current_diamond = $current_diamond_record->monthly_diamond_received ?? 0;
            $target_diamond = $target->diamonds ?? 0;
            $fromCarry = min((float) $target_diamond, (float) $carry['diamonds']);
            $fromCounter = $target_diamond - $fromCarry;

            if ($fromCarry > 0 && $current_diamond < $fromCounter) {
                // the carried diamonds and this agency's do not reach the tier together: nothing is consumed and the row stays open
                return;
            }

            $claimed->is_finished = 1;
            $claimed->closed_by = UserTargetEarning::CLOSED_BY_TARGET_CONSUMED;
            $claimed->consumed_carried_diamonds = (float) $claimed->consumed_carried_diamonds + $fromCarry;
            // the carried pay goes with the consumed tier: the window's next row earns a tier from new diamonds in full, as a host who never moved does
            $claimed->consumed_carried_paid_host = bcadd((string) (float) $claimed->consumed_carried_paid_host, $carry['paid']['host'], 4);
            $claimed->consumed_carried_paid_agency = bcadd((string) (float) $claimed->consumed_carried_paid_agency, $carry['paid']['agency'], 4);
            $claimed->consumed_carried_paid_bd = bcadd((string) (float) $claimed->consumed_carried_paid_bd, $carry['paid']['bd'], 4);
            $claimed->save();

            $extra_diamond = max($current_diamond - $fromCounter, 0);

            if ($current_diamond_record && $current_diamond >= $fromCounter) {
                MonthlyDiamondReceive::updateOrCreate(
                    [
                        'user_id' => $claimed->user_id,
                        'agency_id' => $agencyId,
                        'month' => $month,
                        'year' => $year,
                    ],
                    [
                        'monthly_diamond_received' => $extra_diamond,
                        'old_diamond' => $current_diamond,
                    ]
                );
            }
        });
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('ProcessTargetDiamonds permanently failed', [
            'target_id' => $this->target->id ?? null,
            'error' => $exception->getMessage(),
        ]);
    }
}

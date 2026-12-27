<?php

namespace Modules\AgencyApp\Services\Earnings;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Entities\UserTargetEarning;

/**
 * What has to happen before a new ladder takes effect (owner, 2026-09-23:
 * "الفترة الحالية تتقفل وكل واحد ياخد نصيبه زي ما هو... ومن لحظة تفعيل
 * فترة جديدة، الحساب يبدأ من الصفر"): one sweep under the OLD ladder, the
 * open tiered windows closed under it, the ladder's diamond counter reset,
 * and only then the writer's own work - all under one lock, in one
 * transaction. Extracted from TargetController::settleOpenWindowThenRun()
 * so the target settings page and the tier form share the one sequence.
 *
 * Under the unit system there is no open tiered window to settle: the
 * writer runs in a transaction and nothing else.
 *
 * @throws LadderChangeBusy when a settlement is already running, or the sweep refused to run
 */
final class LadderChangeSettlement
{
    public const LOCK = 'targets:confirm-update:running';

    public static function settleOpenWindowsThenRun(callable $afterSettle): mixed
    {
        $lock = Cache::lock(self::LOCK, 300);

        if (! $lock->get()) {
            throw new LadderChangeBusy(__('update_start'));
        }

        try {
            $sweepExitCode = Artisan::call('users:update-salaries', ['--skip-backlog' => true]);

            if ($sweepExitCode === \Modules\AgencyApp\Console\UpdateUserSalaries::SKIPPED) {
                throw new LadderChangeBusy(__('update_start'));
            }

            if (\App\Support\FeatureCalls::call('unit_targets.is_unit', false)) {
                return DB::transaction($afterSettle);
            }

            return DB::transaction(function () use ($afterSettle) {
                $editedAt = now();
                $periodType = AgencyTargetPeriod::type();

                $affectedHosts = self::closeOpenTieredWindowsForLadderChange();

                $result = $afterSettle();

                TargetLadderCounterReset::apply($affectedHosts, $editedAt, $periodType);

                return $result;
            });
        } finally {
            $lock->release();
        }
    }

    /**
     * Close every open tiered row of the current window as CLOSED_BY_TARGET_LADDER_CHANGED
     * (permanent: a window priced by a ladder that no longer exists is a frozen fact) and
     * name the hosts whose counter the reset has to correct.
     *
     * @return list<array{user_id: int, agency_id: int}>
     */
    public static function closeOpenTieredWindowsForLadderChange(): array
    {
        $periodType = AgencyTargetPeriod::type();
        [$windowStart] = AgencyTargetPeriod::bounds();

        $windowScope = function ($query) use ($periodType, $windowStart) {
            $query->where('period_type', $periodType)
                ->where('period_start', $windowStart->format('Y-m-d'));
        };

        $affectedHosts = UserTargetEarning::query()
            ->where($windowScope)
            ->where(function ($query) {
                $query->where('is_finished', 0)
                    ->orWhere('closed_by', UserTargetEarning::CLOSED_BY_AGENCY_CHANGE)
                    ->orWhere('closed_by', UserTargetEarning::REOPENED_AFTER_AGENCY_CHANGE)
                    ->orWhere('closed_by', UserTargetEarning::CLOSED_BY_SYSTEM_SWITCH)
                    ->orWhere('closed_by', UserTargetEarning::CLOSED_BY_TRANSFERRED);
            })
            ->select(['user_id', 'user_agency_id'])
            ->distinct()
            ->get()
            ->map(fn ($row) => ['user_id' => (int) $row->user_id, 'agency_id' => (int) $row->user_agency_id])
            ->all();

        UserTargetEarning::query()
            ->where($windowScope)
            ->where('is_finished', 0)
            ->update([
                'is_finished' => 1,
                'closed_by' => UserTargetEarning::CLOSED_BY_TARGET_LADDER_CHANGED,
            ]);
        // a moved host's earlier rows of the window carry nothing past a ladder change: the ladder is the last word on the window (Youssef 11-13)
        UserTargetEarning::query()
            ->where($windowScope)
            ->where('closed_by', UserTargetEarning::CLOSED_BY_TRANSFERRED)
            ->update(['closed_by' => UserTargetEarning::CLOSED_BY_TARGET_LADDER_CHANGED]);

        return $affectedHosts;
    }
}

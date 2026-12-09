<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Services\Agencies;

use App\Models\User;
use Modules\Gifts\Support\GiftLedger\GiftLedger;
use Illuminate\Support\Facades\Auth;
use Modules\AgencyApp\Entities\AgencyUserJob;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Entities\UsersJoinedAgency;

/**
 * What ends when a host's term in an agency ends (he is kicked, leaves, or an admin moves him): the one place every path takes it from.
 * The three steps are independent writes; the caller opens the transaction.
 */
final class HostTermCloser
{
    /** the host's open earnings row of this month in `$agencyId` is finished: it will not grow in an agency he is leaving */
    /**
     * Closes the host's open salary rows of this month in the agency he leaves: every one of them, of any period, locked (it used to take the
     * first one, unlocked). `$closedBy`: agency_change when he leaves (a return to the same agency reopens the row), transferred when he
     * moves to another agency (owner 11-13: the next agency's row carries the window on, HostTransferCarry; such a row is never reopened).
     */
    public static function finishThisMonthsEarnings(User $user, $agencyId, string $closedBy = UserTargetEarning::CLOSED_BY_AGENCY_CHANGE): void
    {
        // the user first, then the rows: the order the salary pass and the confirm lock in (Youssef 11-13)
        User::query()->whereKey($user->id)->lockForUpdate()->value('id');
        if ($closedBy === UserTargetEarning::CLOSED_BY_TRANSFERRED) {
            self::settleTheAgencyHeLeaves($user, $agencyId);
        }
        $rows = UserTargetEarning::query()
            ->where('user_id', $user->id)
            ->where('user_agency_id', $agencyId)
            ->where('month', now()->month)
            ->where('year', now()->year)
            ->where('is_finished', 0)
            ->lockForUpdate()
            ->get();
        foreach ($rows as $row) {
            $row->update(['is_finished' => 1, 'closed_by' => $closedBy]);
        }
    }

    /**
     * Before a transfer closes his rows: a salary pass of the agency he leaves, under his lock (Youssef's R1, the coordinator 11-13). The
     * diamonds that agency counted since its last pass are in his row before it is closed. That agency is paid its share of what came down
     * while he was there, and the whole of his progress goes with him (HostTransferCarry reads the closed rows, never another agency's
     * counter). Under the unit system the pass does nothing (HostEarningsService::calculateTarget).
     */
    private static function settleTheAgencyHeLeaves(User $user, $agencyId): void
    {
        $fresh = User::query()->find($user->id);
        if ($fresh === null || (int) $fresh->agency_id <= 0 || (int) $fresh->agency_id !== (int) $agencyId || ! \Illuminate\Support\Facades\Cache::get('host_agency')) {
            return;
        }
        $month = (int) now()->month;
        $year = (int) now()->year;
        (new \Modules\AgencyApp\Services\Earnings\HostEarningsService($fresh, month: $month, year: $year))->calculateTarget($month, $year);
    }

    /** the gift rows the agency counted for him are finished (the gifts feature answers) and his jobs in it are gone */
    public static function closeGiftLogsAndJobs(User $user, $agencyId): void
    {
        app(GiftLedger::class)->closeAgencyLogs((int) $user->id, $agencyId === null ? null : (int) $agencyId);
        AgencyUserJob::where(['user_id' => $user->id, 'agency_id' => $agencyId])->delete();
    }

    /** an admin moved him: his open join row of the old agency gets its leave date, and one is written when there was none */
    public static function closePreviousJoinByAdmin(User $user, $agencyId): void
    {
        $open = UsersJoinedAgency::where([
            'user_id' => $user->id,
            'agency_id' => $agencyId,
        ])->whereNull('leave_date')->first();

        if (!$open) {
            UsersJoinedAgency::create([
                'user_id' => $user->id,
                'agency_id' => $agencyId,
                'type' => 2,
                'join_date' => now(),
                'leave_date' => now(),
                'status' => 'change agency by admin',
                'kicked_by_admin' => Auth::id(),
            ]);

            return;
        }

        $open->update([
            'leave_date' => now(),
            'status' => 'change agency by admin',
            'kicked_by_admin' => Auth::id(),
        ]);
    }
}

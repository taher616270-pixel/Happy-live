<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Services\Agencies;

use App\Models\User;
use Modules\AgencyApp\Entities\Agency;
use Modules\AgencyApp\Entities\UsersJoinedAgency;

/**
 * Moving every member of a host agency to another one, its owner excepted (the owner stays with his agency): the admin's "move the members"
 * and the deletion of an agency that has members both go through here, so a member's month is closed and reopened in one way only.
 */
final class AgencyMembersMove
{
    /** the members who would move (the owner is not one of them) */
    public static function count(int $fromAgencyId): int
    {
        return self::members($fromAgencyId)->count();
    }

    /** moves them; answers how many moved. The caller runs it inside its transaction */
    public static function moveAll(int $fromAgencyId, int $toAgencyId): int
    {
        // locked through the agency's index alone, the owner taken out after: with a condition on the id as well (`id != owner`) MySQL may
        // read the users by their primary key and lock every row it passes, the BD's app user among them (Adam 11-13: a BD's deletion holding
        // him while it waited for the BD this deletion held, a deadlock)
        $ownerId = (int) (Agency::withoutGlobalScopes()->where('id', $fromAgencyId)->value('app_owner_id') ?? 0);
        $users = User::query()->where('agency_id', $fromAgencyId)->lockForUpdate()->get()
            ->reject(fn (User $user) => (int) $user->id === $ownerId)->sortBy('id')->values();
        if ($users->isEmpty()) {
            return 0;
        }

        UsersJoinedAgency::where('agency_id', $fromAgencyId)
            ->whereNull('leave_date')
            ->whereIn('user_id', $users->pluck('id'))
            ->update(['leave_date' => now(), 'status' => 'change agency by admin']);

        foreach ($users as $user) {
            HostTermCloser::finishThisMonthsEarnings($user, $user->agency_id, \Modules\AgencyApp\Entities\UserTargetEarning::CLOSED_BY_TRANSFERRED);
            HostTermCloser::closeGiftLogsAndJobs($user, $fromAgencyId);
            // no HostAgencyRules here: the owner of the agency left is not among them (taken out above), and anyone else here is a host now
            // and stays a host, so his label (users.type_user) does not change. A member who owns another host agency already breaks the
            // rule (a host elsewhere); moving him does not make it worse, and refusing him would stop the admin's move and an agency's deletion
            $user->agency_id = $toAgencyId;
            $user->save();

            $joined = UsersJoinedAgency::where(['user_id' => $user->id, 'agency_id' => $toAgencyId])->whereNull('leave_date')->first();
            if (! $joined) {
                UsersJoinedAgency::create(['user_id' => $user->id, 'agency_id' => $toAgencyId, 'type' => 2, 'join_date' => now(), 'status' => 'Joined']);
            }
        }

        return $users->count();
    }

    private static function members(int $fromAgencyId)
    {
        $ownerId = Agency::withoutGlobalScopes()->where('id', $fromAgencyId)->value('app_owner_id');

        return User::query()->where('agency_id', $fromAgencyId)->when($ownerId, fn ($q) => $q->where('id', '!=', $ownerId));
    }
}

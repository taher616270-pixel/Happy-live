<?php

namespace Modules\AgencyApp\Services;

use App\Models\User;

/** The reads and writes on users that only the agencies make (members of an agency, the manager flag, the host type). Moved as it was from the base UserRepository. */
class AgencyUsers
{
    /** the user's label (users.type_user) follows his roles: written by UserRoles::sync, the one writer */
    public function updateTypeUser($user)
    {
        \Modules\AgencyApp\Support\Roles\UserRoles::syncModel($user);
    }

    public function findUsersByAgencyIdI($agencyId)
    {
        return User::where('agency_id', $agencyId)->withSum([
            'monthlyDiamondReceive as monthly_diamond_received' => function ($q) use ($agencyId) {
                $q->where('agency_id', $agencyId)
                    ->where('month', now()->month)
                    ->where('year', now()->year);
            }
        ], 'monthly_diamond_received')->orderBy('monthly_diamond_received', 'desc');
    }

    public function getIdsByAgencyId($agencyId)
    {
        return User::query()->where('agency_id', $agencyId)->pluck("id")->toArray();
    }

    public function getAgencyManagerByFilter($keyword)
    {
        return User::query()
            ->tap(fn ($q) => \App\Support\UserPayload::preload($q, 'avatar'))
            ->with(['ownAgency.members' => fn ($q) => \App\Support\UserPayload::preload($q, 'avatar')])
            ->select('*')->selectRaw("((LENGTH(" . \App\Support\Identity\UserNumber::column() . ") - LENGTH(REPLACE(" . \App\Support\Identity\UserNumber::column() . ", ?, ''))) / CHAR_LENGTH(" . \App\Support\Identity\UserNumber::column() . ")) * 100 AS matching_percentage", [$keyword])->has('ownAgency')->where(function ($q) use ($keyword) {
            $q->where(\App\Support\Identity\UserNumber::column(), 'like', \App\Support\IdSearch::contains($keyword))
                ->orWhereHas('ownAgency', function ($query) use ($keyword) {
                    $query->where('id', 'like', \App\Support\IdSearch::contains($keyword));
                });
        })->orderBy('matching_percentage', 'desc')->take(10)->get();
    }

    public function getUsersByJoinAgency($agencyId)
    {
        return User::where("agency_id", $agencyId)->whereMonth("join_agency_date", date("m"))->get();
    }

    public function getByHost($agencyId, $hostId = null)
    {
        $hosts = User::where("agency_id", $agencyId);
        if ($hostId != null) {
            $hosts = $hosts->where("id", $hostId);
        }
        return $hosts->get();
    }

    public function updateManager($userId)
    {
        User::where('id', $userId)->update([
            'is_manger' => true,
        ]);
        return true;
    }

    public function countByAgencyId($agencyId)
    {
        return User::where('agency_id', $agencyId)->count();
    }
}

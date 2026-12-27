<?php

namespace Modules\AgencyApp\Services\Agencies;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Who counts as a charge (shipping) agency's owner: the app_owner of a live agencies.type = 2 row, nothing else (owner 11-14: the roles are
 * read where they are true; users.type_user 3/4 is a label and made a user a charge agent with no agency). One answer for every rule that
 * treats them apart (games visibility; Charge King, which they can neither rank in nor claim).
 */
class ChargeAgents
{
    public function isChargeAgent(User $user): bool
    {
        return $user->getKey() !== null && DB::table('agencies')
            ->where('type', 2)
            ->where('app_owner_id', $user->getKey())
            ->whereNull('deleted_at')
            ->exists();
    }

    /** Narrows a users query to everyone who is NOT a charge agent. */
    public function exclude(Builder $users): Builder
    {
        return $users
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))
                ->from('agencies')
                ->whereColumn('agencies.app_owner_id', 'users.id')
                ->where('agencies.type', 2)
                ->whereNull('agencies.deleted_at'));
    }
}

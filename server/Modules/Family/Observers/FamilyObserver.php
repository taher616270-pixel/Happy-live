<?php

namespace Modules\Family\Observers;

use App\Models\User;
use Modules\Family\Entities\Family;
use Modules\Family\Entities\FamilyUser;

class FamilyObserver
{
    /**
     * Handle the Family "deleted" event.
     *
     * @return void
     */
    public function deleted(Family $family)
    {
        $owner = User::find($family->user_id);
        \App\Support\FeatureCalls::call('milestones.revoke', null, $owner, 'family-owner');
        info('create family-owner milestone');
        User::query()->where('family_id', $family->id)->update(['family_id' => null]);
        FamilyUser::query()->where('family_id', $family->id)->delete();
    }
}

<?php

namespace Modules\Family\Listeners;

use App\Events\Users\UserDeleting;
use Modules\Family\Entities\FamilyReport;
use Modules\Family\Entities\FamilyUser;

/** The families feature removes its own membership rows and reports of a hard-deleted user. A soft delete keeps them. */
final class DeleteFamilyUsersOfDeletedUser
{
    public function handle(UserDeleting $event): void
    {
        if ($event->hard) {
            FamilyUser::where('user_id', $event->userId)->delete();
            FamilyReport::where('reporter_id', $event->userId)->delete();
        }
    }
}

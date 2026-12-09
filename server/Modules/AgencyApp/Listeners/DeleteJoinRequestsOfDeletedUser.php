<?php

namespace Modules\AgencyApp\Listeners;

use App\Events\Users\UserDeleting;
use Modules\AgencyApp\Entities\AgencyJoinRequest;

/** The agencies feature removes the join requests of a hard-deleted user (UserObserver used to name AgencyJoinRequest). A soft delete keeps them, as before. */
final class DeleteJoinRequestsOfDeletedUser
{
    public function handle(UserDeleting $event): void
    {
        if ($event->hard) {
            AgencyJoinRequest::query()->where('user_id', $event->userId)->delete();
        }
    }
}

<?php

declare(strict_types=1);

namespace Modules\Profile\Listeners;

use App\Events\Users\UserDeleting;
use Modules\Profile\Entities\Profile;

/** base.user_deleted (first half): a hard delete takes the profile row with the user; a soft delete keeps it (he can be restored). */
final class DeleteProfileRowOfRemovedUser
{
    public function handle(UserDeleting $event): void
    {
        if ($event->hard) {
            Profile::query()->where('user_id', $event->userId)->delete();
        }
    }
}

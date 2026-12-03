<?php

namespace Modules\Mall\Listeners;

use App\Events\Users\UserDeleting;
use Modules\Mall\Models\Pack;

/** The store removes its own rows about a hard-deleted user (UserObserver used to name Pack). A soft delete keeps them, as before. */
final class DeleteUserPacks
{
    public function handle(UserDeleting $event): void
    {
        if ($event->hard) {
            Pack::where('user_id', $event->userId)->delete();
        }
    }
}

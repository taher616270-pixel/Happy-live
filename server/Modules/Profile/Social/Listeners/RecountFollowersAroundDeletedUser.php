<?php

namespace Modules\Profile\Social\Listeners;

use App\Events\Users\UserDeleted;
use App\Events\Users\UserDeleting;
use Modules\Profile\Social\Support\UserFollowHelper;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * social: when an account is deleted, everyone who followed it or was followed by it must be recounted, otherwise their
 * Followers / Following / Friends keep counting a person nobody can see.
 *
 * Soft delete: the follows rows stay, the counters exclude deleted_at accounts, so one recount after the commit is enough.
 * Hard delete: the base removes the follows rows right after UserDeleting, so the neighbours are remembered first.
 * (A ban does not change the counters: the lists show banned accounts, so UserBanChanged needs no listener.)
 */
class RecountFollowersAroundDeletedUser
{
    private static function key(int $userId): string
    {
        return 'social:follow-neighbours:' . $userId;
    }

    public function handleDeleting(UserDeleting $event): void
    {
        if ($event->hard) {
            // a TTL cache, not a static: an Octane worker lives for days and a rolled-back delete would never clean a static
            Cache::put(self::key($event->userId), UserFollowHelper::connectedIds($event->userId), 600);
        }
    }

    public function handleDeleted(UserDeleted $event): void
    {
        if ($event->hard) {
            $ids = Cache::pull(self::key($event->userId), []);
            // follows has no foreign key: the feature removes the edges of a hard-deleted account itself
            DB::table('follows')->where('user_id', $event->userId)->orWhere('followed_user_id', $event->userId)->delete();
            UserFollowHelper::recalcIds($ids);

            return;
        }

        UserFollowHelper::recalcAroundUser($event->userId);
    }
}

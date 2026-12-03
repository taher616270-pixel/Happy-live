<?php

namespace Modules\Profile\Social\Listeners;

use Modules\Profile\Social\Events\UserBlocked;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Profile\Social\Entities\Follow;
use Modules\Profile\Social\Entities\Friendship;
use Modules\Profile\Social\Support\UserFollowHelper;

/**
 * Blocking somebody ends the follows and the friendship between the two, in both directions, and the numbers on both profiles are counted again.
 * The block is this feature's own (social_blocks); this feature cleans its own follow rows.
 *
 * The block service fires the event inside the transaction that saves the block: the rows go with it (saved together or not at all), and the
 * recount waits for the commit (a row lock held until an outer commit makes two blockers of each other deadlock).
 */
class ClearFollowsBetweenBlockedPair
{
    public function handle(UserBlocked $event): void
    {
        Follow::query()->where('user_id', $event->blockerId)->where('followed_user_id', $event->blockedId)->delete();
        Follow::query()->where('user_id', $event->blockedId)->where('followed_user_id', $event->blockerId)->delete();
        $wereFriends = Friendship::between($event->blockerId, $event->blockedId)->delete() > 0;

        $recount = function () use ($event, $wereFriends): void {
            UserFollowHelper::recalcIds([$event->blockerId, $event->blockedId]);
            foreach ([$event->blockerId, $event->blockedId] as $id) {
                Cache::forget("data_user_{$id}");
            }
            if ($wereFriends) {
                event('social.unfriended', [$event->blockerId, $event->blockedId]);
            }
        };

        DB::transactionLevel() > 0 ? DB::afterCommit($recount) : $recount();
    }
}

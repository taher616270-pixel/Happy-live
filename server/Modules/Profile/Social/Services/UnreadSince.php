<?php

namespace Modules\Profile\Social\Services;

use App\Models\User;
use App\Models\UserCounter;
use App\Services\UserCounterServices;
use Carbon\Carbon;
use Modules\Profile\Social\Entities\Follow;
use Modules\Profile\Social\Entities\Friendship;
use Modules\Profile\Social\Entities\ProfileVisitor;

/**
 * The red dots of the follow lists: how many new followers / new friends / new visitors since the user last opened that list.
 * The unread-counter registry (UnreadCounters) asks for them by type; without
 * this feature they are not in the counters at all.
 */
final class UnreadSince
{
    /** @param  string  $type  followeds | followers | friend | visitor */
    public static function count(string $type, User $user, $date): int
    {
        return match ($type) {
            // 'followeds' counts the follows that point AT the user; 'followers' (no list asks for it today) the user's own follows
            'followeds' => Follow::where('followed_user_id', $user->id)->where('created_at', '>', $date)->count(),
            'followers' => Follow::where('user_id', $user->id)->where('created_at', '>', $date)->count(),
            'friend' => self::friends($user, $date),
            'visitor' => ProfileVisitor::where('user_id', $user->id)->where('created_at', '>', $date)->count(),
            default => 0,
        };
    }

    /**
     * A dot counts what is newer than the person's mark of that list, so a person with no mark has no dot at all: my-data answers 0 and the
     * dot the app raised from the realtime event dies at its first refresh. The first new friend or visitor of such a person gives him the
     * mark, one second before itself ($firstAt reads the date of that row, and runs only when there is no mark). A mark he already has
     * stays where it is: only opening the list moves it. (A new follow does the same in FollowJob.)
     *
     * @param  string  $type  friend | visitor
     * @param  \Closure(): mixed  $firstAt  the date of the friendship or the visit row that is new
     */
    public static function startMark(User $user, string $type, \Closure $firstAt): void
    {
        if (UserCounter::query()->where('user_id', $user->id)->where('type', $type)->exists()) {
            return;
        }
        (new UserCounterServices)->UpgradeDateForType($user, $type, Carbon::parse($firstAt() ?? now())->subSecond());
    }

    private static function friends(User $user, $date): int
    {
        return Friendship::of((int) $user->id)->where('created_at', '>', $date)->count();
    }
}

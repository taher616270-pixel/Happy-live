<?php

declare(strict_types=1);

namespace Modules\Profile\Social\Api;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * PORT (base and features -> social): "who follows whom" for everything that is not the social feature itself: the
 * feeds of moments and reels, the chat's friend tab, the agency dashboards, the user payloads. Those never read the `follows` table
 * nor name the social feature: they ask this port. The social feature binds its implementation; a base without it gets
 * NullSocialGraph (nobody follows anybody; every list is empty, every flag is false, every count is 0).
 *
 * "Friends" are the people who asked and accepted a friend request (a relation of its own, independent of following: a friend need not
 * be followed and a follower is not a friend).
 */
interface SocialGraph
{
    /**
     * Ids the user follows, newest follow first; `$limit` > 0 keeps only that many newest (cut in the query).
     *
     * @return list<int>
     */
    public function followedIds(int $userId, int $limit = 0): array;

    /**
     * Ids of the users that follow the user, newest follow first.
     *
     * @return list<int>
     */
    public function followerIds(int $userId): array;

    /**
     * Ids of the user's friends (accepted friend requests), newest first.
     *
     * @return list<int>
     */
    public function friendIds(int $userId): array;

    /**
     * Of $ids, the ones $userId follows (one query for a whole page).
     *
     * @param  list<int|string>  $ids
     * @return list<int>
     */
    public function followedAmong(int $userId, array $ids): array;

    /**
     * Of $ids, the ones that are friends of $userId (one query for a whole page).
     *
     * @param  list<int|string>  $ids
     * @return list<int>
     */
    public function friendsAmong(int $userId, array $ids): array;

    /** does $userId follow $otherId (an active follow). A person does not follow himself: a caller whose screen shows it otherwise says so itself. */
    public function isFollowing(int $userId, int $otherId): bool;

    /** are the two friends (a friend request of one was accepted by the other, and it was not undone) */
    public function isFriend(int $a, int $b): bool;

    /** users query: the user's friends (for a search or a picker that adds its own filters and paginates). */
    public function friendsOf(int $userId): Builder;

    /** users query: the users that follow the user. */
    public function followersOf(int $userId): Builder;

    /**
     * Live numbers from the follow rows (accounts that were deleted are not counted).
     *
     * @return array{fans:int,followings:int,friends:int}
     */
    public function counts(int $userId): array;

    /**
     * What the agency dashboards show for a set of hosts inside a period: follows (rows pointing at a host, plus the active follows
     * a host made) and friends (the friendships that touch a host), counted by the day the follow row / the friendship was created.
     *
     * @param  list<int|string>  $userIds
     * @return array{follows:int,friends:int}
     */
    public function countsBetween(array $userIds, CarbonInterface $from, CarbonInterface $to): array;

    /** how many follows the user made inside the period (the "followers" number the monthly host cards have always shown) */
    public function followsMadeBetween(int $userId, CarbonInterface $from, CarbonInterface $to): int;

    /**
     * Adds a followers_count column to a users query (the panel dashboard's most followed accounts). Without the feature the column is 0.
     */
    public function withFollowerCount(Builder $users): Builder;
}

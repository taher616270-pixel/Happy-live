<?php

declare(strict_types=1);

namespace Modules\Profile\Social\Api;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** No social feature on this server: nobody follows anybody. */
final class NullSocialGraph implements SocialGraph
{
    public function followedIds(int $userId, int $limit = 0): array
    {
        return [];
    }

    public function followerIds(int $userId): array
    {
        return [];
    }

    public function friendIds(int $userId): array
    {
        return [];
    }

    public function followedAmong(int $userId, array $ids): array
    {
        return [];
    }

    public function friendsAmong(int $userId, array $ids): array
    {
        return [];
    }

    public function isFollowing(int $userId, int $otherId): bool
    {
        return false;
    }

    public function isFriend(int $a, int $b): bool
    {
        return false;
    }

    public function friendsOf(int $userId): Builder
    {
        return User::query()->whereRaw('1 = 0');
    }

    public function followersOf(int $userId): Builder
    {
        return User::query()->whereRaw('1 = 0');
    }

    public function counts(int $userId): array
    {
        return ['fans' => 0, 'followings' => 0, 'friends' => 0];
    }

    public function countsBetween(array $userIds, CarbonInterface $from, CarbonInterface $to): array
    {
        return ['follows' => 0, 'friends' => 0];
    }

    public function followsMadeBetween(int $userId, CarbonInterface $from, CarbonInterface $to): int
    {
        return 0;
    }

    public function withFollowerCount(Builder $users): Builder
    {
        $query = $users->getQuery();
        if ($query->columns === null) {
            $users->select($users->getModel()->getTable() . '.*');
        }

        return $users->addSelect(DB::raw('0 as followers_count'));
    }
}

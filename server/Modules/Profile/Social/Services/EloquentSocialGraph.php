<?php

declare(strict_types=1);

namespace Modules\Profile\Social\Services;

use Modules\Profile\Social\Api\SocialGraph;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Modules\Profile\Social\Entities\Follow;
use Modules\Profile\Social\Entities\Friendship;
use Modules\Profile\Social\Repositories\FollowRepository;
use Modules\Profile\Social\Support\UserFollowHelper;

/**
 * The follow rows, answered to the base and to the other features (PORT SocialGraph). "Live" = the other account was not deleted.
 * A friend is somebody you and he agreed to be (a friend request and its acceptance); following has no part in it.
 */
final class EloquentSocialGraph implements SocialGraph
{
    public function followedIds(int $userId, int $limit = 0): array
    {
        return $this->ints(Follow::query()->whereHas('followed')->where('user_id', $userId)->orderByDesc('created_at')->when($limit > 0, fn ($q) => $q->limit($limit))->pluck('followed_user_id'));
    }

    public function followerIds(int $userId): array
    {
        return $this->ints(Follow::query()->whereHas('follower')->where('followed_user_id', $userId)->orderByDesc('created_at')->pluck('user_id'));
    }

    public function friendIds(int $userId): array
    {
        return $this->ints($this->friendsOf($userId)->pluck('users.id'));
    }

    public function followedAmong(int $userId, array $ids): array
    {
        if ($userId <= 0 || $ids === []) {
            return [];
        }

        return $this->ints(Follow::query()->where('user_id', $userId)->where('status', 1)->whereIn('followed_user_id', $ids)->pluck('followed_user_id'));
    }

    public function friendsAmong(int $userId, array $ids): array
    {
        if ($userId <= 0 || $ids === []) {
            return [];
        }
        // a friendship is one row with the smaller id first: the viewer is on one side, the page's people on the other
        $asA = DB::table('f_profile__friendships')->where('user_a_id', $userId)->whereIn('user_b_id', $ids)->pluck('user_b_id');
        $asB = DB::table('f_profile__friendships')->where('user_b_id', $userId)->whereIn('user_a_id', $ids)->pluck('user_a_id');

        return $this->ints($asA->merge($asB)->unique()->values());
    }

    public function isFollowing(int $userId, int $otherId): bool
    {
        if ($userId <= 0 || $otherId <= 0) {
            return false;
        }

        return Follow::query()->where('user_id', $userId)->where('followed_user_id', $otherId)->where('status', 1)->exists();
    }

    public function isFriend(int $a, int $b): bool
    {
        if ($a <= 0 || $b <= 0 || $a === $b) {
            return false;
        }

        return Friendship::between($a, $b)->exists();
    }

    public function friendsOf(int $userId): Builder
    {
        // no join: the callers add their own where on id / name / uid and select users.id, so no column of another table may be in the way
        return User::query()
            ->where(fn (Builder $q) => $q
                ->whereIn('users.id', fn (QueryBuilder $s) => $s->select('user_b_id')->from('f_profile__friendships')->where('user_a_id', $userId))
                ->orWhereIn('users.id', fn (QueryBuilder $s) => $s->select('user_a_id')->from('f_profile__friendships')->where('user_b_id', $userId)))
            ->orderByDesc(DB::table('f_profile__friendships as o')->selectRaw('MAX(o.created_at)')
                ->where(fn ($q) => $q->where(fn ($p) => $p->whereColumn('o.user_a_id', 'users.id')->where('o.user_b_id', $userId))
                    ->orWhere(fn ($p) => $p->whereColumn('o.user_b_id', 'users.id')->where('o.user_a_id', $userId))));
    }

    public function followersOf(int $userId): Builder
    {
        return User::query()
            ->whereIn('users.id', fn (QueryBuilder $q) => $q->select('f.user_id')->from('follows as f')->where('f.followed_user_id', $userId))
            ->orderByDesc(DB::table('follows as o')->selectRaw('MAX(o.created_at)')->whereColumn('o.user_id', 'users.id')->where('o.followed_user_id', $userId));
    }

    public function counts(int $userId): array
    {
        $row = DB::selectOne(
            'SELECT ' . UserFollowHelper::fansSql('u') . ' AS fans, ' . UserFollowHelper::followingsSql('u') . ' AS followings, '
            . UserFollowHelper::friendsSql('u') . ' AS friends FROM users u WHERE u.id = ?',
            [$userId]
        );

        return [
            'fans' => (int) ($row->fans ?? 0),
            'followings' => (int) ($row->followings ?? 0),
            'friends' => (int) ($row->friends ?? 0),
        ];
    }

    public function countsBetween(array $userIds, CarbonInterface $from, CarbonInterface $to): array
    {
        $repo = app(FollowRepository::class);

        return [
            'follows' => (int) $repo->countFollows($userIds, $from, $to),
            'friends' => (int) $repo->countFriends($userIds, $from, $to),
        ];
    }

    public function followsMadeBetween(int $userId, CarbonInterface $from, CarbonInterface $to): int
    {
        return Follow::query()->where('user_id', $userId)->whereBetween('created_at', [$from, $to])->count();
    }

    public function withFollowerCount(Builder $users): Builder
    {
        return $users->withCount('followers');
    }

    /** @return list<int> */
    private function ints(iterable $ids): array
    {
        $out = [];
        foreach ($ids as $id) {
            $out[] = (int) $id;
        }

        return $out;
    }
}

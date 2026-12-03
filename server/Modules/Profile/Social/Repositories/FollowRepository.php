<?php

namespace Modules\Profile\Social\Repositories;

use App\Models\User;
use Modules\Profile\Social\Entities\Follow;
use Modules\Profile\Social\Entities\Friendship;

class FollowRepository
{
    public function findFollow($userId, $followedUserId)
    {
        return Follow::where('user_id', $userId)
            ->where('followed_user_id', $followedUserId)
            ->first();
    }

    /** how many times a follow writes its row when the row it meets is gone again before it can read it */
    private const WRITES = 3;

    public function createFollow($data)
    {
        for ($write = 1; ; $write++) {
            try {
                return Follow::create($data);
            } catch (\Illuminate\Database\QueryException $e) {
                // uniq_follow_pair: a concurrent double-tap is idempotent, the existing follow is returned.
                if (($e->errorInfo[1] ?? null) !== 1062) {
                    throw $e;
                }
                $existing = Follow::where('user_id', $data['user_id'])
                    ->where('followed_user_id', $data['followed_user_id'])
                    ->first();
                if ($existing) {
                    return $existing;
                }
                // an unfollow took the row of the other tap in the moment between the refusal and the read: this tap asked to follow, so it writes its own
                if ($write >= self::WRITES) {
                    throw $e;
                }
            }
        }
    }

    public function updateFollowStatus($follow, $status)
    {
        $follow->status = $status;
        $follow->save();
    }

    public function deleteFollow($userId, $followedUserId)
    {
        return Follow::where('user_id', $userId)
            ->where('followed_user_id', $followedUserId)
            ->delete();
    }

    public function findUserById($userId)
    {
        return User::find($userId);
    }

    public function getFollowing(User $user, array $with, $keyword)
    {
        return $user->following()->with($with)->when(trim((string) $keyword) !== '', fn ($q) => $q->fitterByUid($keyword))->orderBy('users.id')->paginate(12);
    }

    public function getFollowers(User $user, array $with, $keyword)
    {
        return $user->followerss()->with($with)->when(trim((string) $keyword) !== '', fn ($q) => $q->fitterByUid($keyword))->orderBy('users.id')->paginate(12);
    }

    public function getFriends(User $user, array $with, $keyword)
    {
        return app(\Modules\Profile\Social\Api\SocialGraph::class)->friendsOf((int) $user->id)->with($with)->when(trim((string) $keyword) !== '', fn ($q) => $q->fitterByUid($keyword))->orderBy('users.id')->paginate(10);
    }

    /**
     * Follows and friendships created inside a period for a set of users - the two numbers on the agency dashboards (a month for the
     * agency report, a day for the host's daily report).
     */
    public function countFollows($userIds, $from, $to)
    {
        return Follow::query()->where(fn($q) => $q->whereIn('followed_user_id', $userIds)
            ->orWhere(fn($q2) => $q2->whereIn('user_id', $userIds)->where('status', 1)))
            ->whereBetween('created_at', [$from, $to])->count();
    }

    public function countFriends($userIds, $from, $to)
    {
        return Friendship::query()->where(fn($q) => $q->whereIn('user_a_id', $userIds)->orWhereIn('user_b_id', $userIds))
            ->whereBetween('created_at', [$from, $to])->count();
    }
}

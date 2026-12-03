<?php

namespace Modules\Profile\Social\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * users.number_of_fans / number_of_followings / number_of_friends are a cache of the follows table, never an
 * accumulator: every write recomputes the three numbers from follows inside ONE statement (no read-then-write in PHP,
 * so two concurrent follows cannot overwrite each other with a stale count), under a row lock on the user.
 *
 * The definitions match what the lists show, so the number on the profile equals the rows behind it:
 *   fans       = edges pointing at the user whose follower is a live (not soft-deleted) account
 *   followings = edges leaving the user whose target is a live account
 *   friends    = the friendships (accepted requests) the user is in, counterpart live; following has no part in it
 */
class UserFollowHelper
{
    /**
     * SET clause shared by the single-user write, the bulk command and the dry-run, so they can never disagree.
     * The live-user filter is a derived table (not a plain JOIN users) so MySQL does not reject the statement with
     * error 1093 when it runs inside UPDATE users.
     */
    public static function setSql(string $alias = 'u'): string
    {
        return "
            {$alias}.number_of_fans = " . self::fansSql($alias) . ",
            {$alias}.number_of_followings = " . self::followingsSql($alias) . ",
            {$alias}.number_of_friends = " . self::friendsSql($alias);
    }

    public static function fansSql(string $alias = 'u'): string
    {
        return "(
                SELECT COUNT(*) FROM follows f
                JOIN (SELECT id FROM users WHERE deleted_at IS NULL) lu ON lu.id = f.user_id
                WHERE f.followed_user_id = {$alias}.id
            )";
    }

    public static function followingsSql(string $alias = 'u'): string
    {
        return "(
                SELECT COUNT(*) FROM follows f
                JOIN (SELECT id FROM users WHERE deleted_at IS NULL) lu ON lu.id = f.followed_user_id
                WHERE f.user_id = {$alias}.id
            )";
    }

    public static function friendsSql(string $alias = 'u'): string
    {
        return "(
                (SELECT COUNT(*) FROM f_profile__friendships fa
                    JOIN (SELECT id FROM users WHERE deleted_at IS NULL) lua ON lua.id = fa.user_b_id
                    WHERE fa.user_a_id = {$alias}.id)
                + (SELECT COUNT(*) FROM f_profile__friendships fb
                    JOIN (SELECT id FROM users WHERE deleted_at IS NULL) lub ON lub.id = fb.user_a_id
                    WHERE fb.user_b_id = {$alias}.id)
            )";
    }

    public static function updateCounts(User $user): void
    {
        $run = function () use ($user) {
            self::recalcIds([$user->id]);

            $fresh = DB::table('users')->where('id', $user->id)
                ->first(['number_of_fans', 'number_of_followings', 'number_of_friends']);

            if ($fresh) {
                $user->setRawAttributes(array_merge($user->getAttributes(), (array) $fresh), true);
            }
        };

        // Inside a caller's transaction (block/unblock) the row lock would live until that outer commit, and two callers
        // locking the same two users in opposite order deadlock. Run the recount after the outer commit instead.
        DB::transactionLevel() > 0 ? DB::afterCommit($run) : $run();
    }

    /**
     * Recompute the three counters of every id in one locked transaction per user (the row lock serialises two
     * writers of the same user, and the snapshot of the recount is taken after the lock is held).
     *
     * @param  array<int,int|string>  $ids
     */
    public static function recalcIds(array $ids): void
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids); // fixed lock order: two callers touching the same users can never wait on each other in a cycle

        foreach ($ids as $id) {
            if ($id <= 0) {
                continue;
            }
            DB::transaction(function () use ($id) {
                DB::table('users')->where('id', $id)->lockForUpdate()->value('id');
                DB::update('UPDATE users u SET ' . self::setSql('u') . ' WHERE u.id = ?', [$id]);
            });
        }
    }

    /** @return array<int,int> every account on the other end of an edge with this user */
    public static function connectedIds(int $userId): array
    {
        return DB::table('follows')->where('user_id', $userId)->pluck('followed_user_id')
            ->merge(DB::table('follows')->where('followed_user_id', $userId)->pluck('user_id'))
            ->merge(DB::table('f_profile__friendships')->where('user_a_id', $userId)->pluck('user_b_id'))
            ->merge(DB::table('f_profile__friendships')->where('user_b_id', $userId)->pluck('user_a_id'))
            ->unique()->values()->all();
    }

    /**
     * After an account disappears from the lists (soft delete, ban, hard delete) every account it was connected to
     * must be recounted, otherwise their numbers keep counting a person nobody can see. Call it AFTER the change.
     */
    public static function recalcAroundUser(int $userId): int
    {
        $ids = self::connectedIds($userId);

        self::recalcIds($ids);

        return count($ids);
    }
}

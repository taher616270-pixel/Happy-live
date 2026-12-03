<?php

declare(strict_types=1);

namespace Modules\Profile\Social\Services;

use Modules\Profile\Social\Api\ProfileVisits;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use App\Services\UserCounterServices;
use Modules\Profile\Social\Jobs\UserVisitJob;
use Modules\Profile\Social\Repositories\ProfileVisitorRepository;

/** Who looked at whose profile (PORT ProfileVisits): one row per visitor and visited, its visit time moved by every visit, counted once a day. */
final class EloquentProfileVisits implements ProfileVisits
{
    /** the user privilege "hide my profile visits" */
    public const HIDE_VISITS = 19;

    public function __construct(private readonly ProfileVisitorRepository $visits)
    {
    }

    /** the screen's visit: the rule runs in a queued job, so the profile opens without waiting for it */
    public function queueVisit(int $visitorId, int $userId): void
    {
        dispatch(new UserVisitJob($visitorId, $userId));
    }

    public function recordVisit(User $visitor, User $user): void
    {
        $this->visit($visitor, $user);
    }

    /** the plain profile read is the same rule as the other two ways in */
    public function logVisit(User $user, int $visitorId): void
    {
        $visitor = User::query()->find($visitorId);
        if ($visitor !== null) {
            $this->visit($visitor, $user);
        }
    }

    /**
     * THE rule of a visit, whichever way it came in. The pair keeps one row. Every visit moves the visit time of that row and sends the
     * visited user a push. The first visit of a day is the one that counts: it moves the day the row counts from (created_at, what the
     * red dot of the list counts after) and sends the counter event; a later visit of the same day counts nothing more. The bell keeps
     * one row of the visitor for the day (SocialNotifier::visitProfile): a return moves it to now and makes it unread again. The visitor's
     * "hide my visits" privilege leaves no trace at all.
     */
    public function visit(User $visitor, User $user): void
    {
        if ((int) $visitor->id === (int) $user->id) {
            return;
        }
        // the VISITOR's privilege hides the visit
        if (\App\Support\FeatureCalls::call('vip.privilege_has', false, $visitor, 19)) {
            return;
        }

        $firstOfTheDay = $this->stamp((int) $user->id, (int) $visitor->id);

        app(SocialNotifier::class)->visitProfile($user, $visitor);
        if ($firstOfTheDay) {
            // a person who never opened the visitors list has no mark, so no dot: this first visit gives him the mark
            UnreadSince::startMark($user, 'visitor', fn () => DB::table('profile_visitors')->where('user_id', $user->id)->where('visitor_id', $visitor->id)->value('created_at'));
            (new UserCounterServices)->eventUser($user, 'visit-profile');
        }
    }

    public function count(int $userId): int
    {
        // the visitors who still have an account (the same set the lists show)
        return (int) DB::table('profile_visitors as pv')
            ->join('users as v', 'v.id', '=', 'pv.visitor_id')
            ->whereNull('v.deleted_at')
            ->where('pv.user_id', $userId)
            ->count();
    }

    public function countBetween(array $userIds, CarbonInterface $from, CarbonInterface $to): int
    {
        return (int) $this->visits->countBetween($userIds, $from, $to);
    }

    /**
     * Writes this visit on the pair's one row, in ONE statement, and says whether it is the first of the day. The first visit ever inserts
     * the row; for a row that exists the statement moves the visit time and, when the row does not count from today yet, the day it counts
     * from as well. MySQL runs the assignments of ON DUPLICATE KEY UPDATE one after the other and the first one reads created_at before the
     * second changes it: it leaves "was this day already counted" in the session variable @visit_counted, read right after on the same
     * connection. The unique key of the pair and the lock of the statement make two visits at the same moment one row and exactly one
     * first-of-the-day; a deadlock between three of them is retried.
     */
    private function stamp(int $userId, int $visitorId): bool
    {
        $now = now();
        $dayStart = $now->copy()->startOfDay();

        return DB::transaction(function () use ($userId, $visitorId, $now, $dayStart): bool {
            $changed = DB::affectingStatement(
                'INSERT INTO profile_visitors (user_id, visitor_id, created_at, updated_at) VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                    updated_at = IF((@visit_counted := (created_at >= ?)) IS NULL, updated_at, VALUES(updated_at)),
                    created_at = IF(@visit_counted, created_at, VALUES(created_at))',
                [$userId, $visitorId, $now, $now, $dayStart]
            );

            // 1 = the row was new; otherwise the answer is the variable the statement just set
            return $changed === 1 || ! (bool) DB::selectOne('SELECT @visit_counted AS counted')->counted;
        }, 3);
    }
}

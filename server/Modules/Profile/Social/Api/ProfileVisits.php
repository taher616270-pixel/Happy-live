<?php

declare(strict_types=1);

namespace Modules\Profile\Social\Api;

use App\Models\User;
use Carbon\CarbonInterface;

/**
 * PORT (base -> social): "who looked at whose profile". The base shows a profile and says a visit happened; the social feature keeps the
 * rows (`profile_visitors`), tells the visited user and counts them. A base without the feature (NullProfileVisits) keeps nothing, so a
 * profile shows 0 visitors and looking at one is not remembered.
 */
interface ProfileVisits
{
    /**
     * A visit seen on the profile screen: written by a queued job. The three ways in are ONE rule: the pair keeps one row, every visit moves its
     * visit time and pushes the visited user, the first visit of a day is the one that counts (the counter), the bell keeps one row of the
     * visitor for the day (a return moves it and makes it unread again), and the visitor's hide-visits privilege leaves no trace.
     */
    public function queueVisit(int $visitorId, int $userId): void;

    /** A visit seen on the v2 profile screen: written now, by the same rule. */
    public function recordVisit(User $visitor, User $user): void;

    /** A visit of the plain profile read: written now, by the same rule. */
    public function logVisit(User $user, int $visitorId): void;

    /** how many people looked at this user's profile */
    public function count(int $userId): int;

    /**
     * Visits to any of these users inside a period (the agency dashboards).
     *
     * @param  list<int|string>  $userIds
     */
    public function countBetween(array $userIds, CarbonInterface $from, CarbonInterface $to): int;
}

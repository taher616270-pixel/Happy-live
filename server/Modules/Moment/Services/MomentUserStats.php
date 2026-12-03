<?php

declare(strict_types=1);

namespace Modules\Moment\Services;

use DateTimeInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What the base asks the moments about one user, through FeatureCalls (the base never reads moment tables):
 *  - moments.user_statistic: how many moments the user posted, and how many likes and comments he made on moments, today ($type 0),
 *    between two dates ($type 1) or ever (any other $type). It was a base helper reading the user's moment relations.
 *  - the views his moments collected: the moments' share of the total views on his profile (UserPayload 'total_views').
 */
final class MomentUserStats
{
    public const STATISTIC = 'moments.user_statistic';

    /** @return array{upload:int,likes:int,comments:int} */
    public function statistic(int $userId, int $type, DateTimeInterface $start, DateTimeInterface $end): array
    {
        $range = $type === 0 ? getToday() : ($type === 1 ? [$start, $end] : null);

        return [
            'upload' => $this->count(DB::table('moment'), $userId, 'moment.created_at', $range),
            'likes' => $this->count(DB::table('moment_user_likes'), $userId, 'moment_user_likes.created_at', $range),
            'comments' => $this->count(DB::table('moment_user_comments'), $userId, 'moment_user_comments.created_at', $range),
        ];
    }

    public function views(int $userId): int
    {
        return (int) DB::table('moment')->where('user_id', $userId)->sum('views_count');
    }

    private function count(Builder $query, int $userId, string $dateColumn, ?array $range): int
    {
        $query->where($query->from . '.user_id', $userId);
        if ($range !== null) {
            $query->whereBetween($dateColumn, $range);
        }

        return (int) $query->count();
    }
}

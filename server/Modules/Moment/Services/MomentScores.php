<?php

namespace Modules\Moment\Services;

use Illuminate\Support\Facades\DB;

/**
 * The stored counts, points and score of each moment (f_moments__scores), so a request reads the best moments from an index and never scores the table.
 *
 * Kept three ways, none of which reads a whole table:
 *  - an event on a moment (a like, a comment, a share, a gift) moves its counter by one statement (keep) and renews that row's points and score;
 *  - the scheduled rescore renews the score of the recent moments, which falls with the age, and counts their counters again so any drift is mended;
 *  - recount counts one moment from its rows (a repair, and what the tests use after they write rows by hand).
 * Everything that walks many rows does it in slices of ids, so no statement holds the moment table.
 */
class MomentScores
{
    private const SLICE = 2000;

    /**
     * What the models call when something happens to a moment: its counters move by $deltas (column => +1 or -1) and its points and score follow.
     * A failure here is reported and never undoes the like.
     *
     * @param array<string,int> $deltas
     */
    public static function keep(int $momentId, array $deltas = []): void
    {
        try {
            app(self::class)->bump($momentId, $deltas);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** @param array<string,int> $deltas */
    public function bump(int $momentId, array $deltas = []): void
    {
        DB::table('f_moments__scores')->insertOrIgnore(['moment_id' => $momentId]);
        $set = [];
        $bindings = [];
        foreach (['likes_n', 'comments_n', 'shares_n', 'gift_coins', 'gifts_n'] as $column) {
            if (($deltas[$column] ?? 0) !== 0) {
                $set[] = "{$column} = greatest(cast({$column} as signed) + ?, 0)";
                $bindings[] = (int) $deltas[$column];
            }
        }
        if ($set !== []) {
            DB::update('update f_moments__scores set ' . implode(', ', $set) . ' where moment_id = ?', [...$bindings, $momentId]);
        }
        $this->recompute($momentId, $momentId);
    }

    /** the counters of one moment are counted from their rows and its points and score written; a moment that is gone has no row */
    public function recount(int $momentId): void
    {
        if (! DB::table('moment')->where('id', $momentId)->exists()) {
            DB::table('f_moments__scores')->where('moment_id', $momentId)->delete();

            return;
        }
        DB::table('f_moments__scores')->insertOrIgnore(['moment_id' => $momentId]);
        $this->recountSlice($momentId, $momentId);
        $this->recompute($momentId, $momentId);
    }

    /**
     * The scheduled renewal: the moments from $sinceId on (the recent ones: the caller finds the first id of the window) get a row if they have none,
     * their counters are counted again and their points and score renewed, slice by slice. Without $sinceId it is every moment (the migration's one pass).
     */
    public function rescore(?int $sinceId = null): int
    {
        $from = $sinceId ?? (int) DB::table('moment')->min('id');
        $max = (int) DB::table('moment')->max('id');
        $done = 0;
        for ($low = $from; $low <= $max; $low += self::SLICE) {
            $high = $low + self::SLICE - 1;
            DB::table('f_moments__scores')->insertUsing(
                ['moment_id'],
                DB::table('moment as m')->whereBetween('m.id', [$low, $high])
                    ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('f_moments__scores as s')->whereColumn('s.moment_id', 'm.id'))
                    ->select('m.id'),
            );
            $this->recountSlice($low, $high);
            $done += $this->recompute($low, $high);
        }

        return $done;
    }

    /** the first id of the moments created within the rescore window (null when there is none) */
    public function windowStart(): ?int
    {
        $id = DB::table('moment')->where('created_at', '>=', now()->subDays(MomentFeedRanking::RESCORE_DAYS))->min('id');

        return $id === null ? null : (int) $id;
    }

    private function recountSlice(int $low, int $high): void
    {
        DB::update(
            'update f_moments__scores s set'
            . ' s.likes_n = (select count(*) from moment_user_likes x where x.moment_id = s.moment_id),'
            . ' s.comments_n = (select count(*) from moment_user_comments x where x.moment_id = s.moment_id),'
            . ' s.shares_n = (select count(*) from f_moments__shares x where x.moment_id = s.moment_id),'
            . ' s.gift_coins = (select coalesce(sum(x.coins), 0) from f_moments__gift_values x where x.moment_id = s.moment_id),'
            . ' s.gifts_n = (select coalesce(sum(x.num), 0) from moment_user_gifts x where x.moment_id = s.moment_id)'
            . ' where s.moment_id between ? and ?',
            [$low, $high],
        );
    }

    /** the points and score of the rows of a slice, from their counters, the views of the moment and its age; one statement */
    private function recompute(int $low, int $high): int
    {
        $now = now();
        [$gift, $giftBindings] = MomentFeedRanking::giftPointsSql('s.gift_coins');
        $points = 's.likes_n * ? + s.comments_n * ? + s.shares_n * ? + m.views_count * ? + ' . $gift;
        $pointBindings = [MomentFeedRanking::LIKE, MomentFeedRanking::COMMENT, MomentFeedRanking::SHARE, MomentFeedRanking::VIEW, ...$giftBindings];

        return DB::update(
            'update f_moments__scores s join moment m on m.id = s.moment_id set s.points = ' . $points
            . ', s.score = (' . $points . ') / pow(greatest(timestampdiff(second, m.created_at, ?), 0) / 3600 + ?, ?), s.scored_at = ? where s.moment_id between ? and ?',
            [...$pointBindings, ...$pointBindings, $now, MomentFeedRanking::AGE_OFFSET_HOURS, MomentFeedRanking::AGE_EXPONENT, $now, $low, $high],
        );
    }
}

<?php

namespace Modules\Ranking\Repositories;

use Carbon\Carbon;
use App\Models\User;
use Modules\Ranking\Ports\RankedRow;
use Modules\Ranking\Ports\RankingSources;
use Modules\Ranking\Ports\ScoreHistories;

class RankingRepository
{
    /**
     * Hydrate a unified-ranking topN result (RankingScoreService::topN) into
     * GiftLog-shaped collection items the existing RankingService::transformData
     * + prepareResponse pipeline already consume, preserving the /api/ranking
     * response contract.
     *
     * member ids are user ids for wealth|charm|games|lucky. One WHERE id IN (<=10) with a limited
     * eager-load, then re-ordered to the Redis (score-desc) order. Cached briefly
     * (the set is identical for every requester).
     *
     * @param array<int, array{member:string, score:float}> $topN
     * @return \Illuminate\Support\Collection of GiftLog with ->exp and ->{relation}
     */
    public function hydrateRanking(array $topN, string $relation, int $class): \Illuminate\Support\Collection
    {
        if (empty($topN)) {
            return collect();
        }

        $ids = array_map(fn ($r) => (int) $r['member'], $topN);
        $signature = implode(',', $ids);
        $cacheKey = 'rank:hydrate:' . $class . ':' . md5($signature);

        $users = \Cache::remember($cacheKey, 20, function () use ($ids, $class) {
            return User::query()
                ->whereIn('id', $ids)
                ->with($this->hydrateUserRelations($class))
                ->get()
                ->keyBy('id');
        });

        $result = collect();
        foreach ($topN as $row) {
            $user = $users[(int) $row['member']] ?? null;
            if (!$user) {
                continue;
            }

            $item = new RankedRow();
            $item->user_id = (int) $row['member'];
            $item->exp = (float) $row['score'];
            $item->setRelation($relation, $user);
            $result->push($item);
        }

        return $result;
    }

    /**
     * Hydrate an agency-ranking topN (member = agency_id, score = total gifts) through
     * the source the agencies feature registered for the 'agency' section (an empty
     * page when nobody did): ->total_gifts = Redis score, ->ranker = the agency.
     * Returned as a LengthAwarePaginator (page 1, perPage = limit) so the
     * {data, links, meta} envelope of the board is unchanged.
     *
     * @param array<int, array{member:string, score:float}> $topN
     */
    public function hydrateAgencyRanking(array $topN): \Illuminate\Pagination\LengthAwarePaginator
    {
        return app(RankingSources::class)->hydrate('agency', $topN);
    }

    /**
     * Hydrate avatars/covers for the home top-ranking strip from a unified-ranking
     * topN (member = user id).
     * One WHERE id IN with only the avatar/cover relation, preserving Redis order.
     * The avatar is the profile's.
     *
     * @param array<int, array{member:string, score:float}> $topN
     */
    public function topRankingAvatars(array $topN): \Illuminate\Support\Collection
    {
        if (empty($topN)) {
            return collect();
        }

        $ids = array_map(fn ($r) => (int) $r['member'], $topN);

        $users = User::query()
            ->whereIn('id', $ids)
            ->select('id')
            ->with('profile:user_id,avatar')
            ->get()
            ->keyBy('id');

        $result = collect();
        foreach ($topN as $row) {
            $user = $users[(int) $row['member']] ?? null;
            if (!$user) {
                continue;
            }
            $value = optional($user->profile)->avatar;
            if ($value) {
                $result->push($value);
            }
        }

        return $result;
    }

    /**
     * Limited eager-load for the hydrated ranking cards. Matches the relations
     * RankingService::transformData reads (profile/vip/manager/levels/country/
     * medals) so it never lazy-loads per row.
     */
    private function hydrateUserRelations(int $class): array
    {
        $relations = [
            'profile:user_id,avatar,birthday',
            // the VIP's own relation eager-loads OVip (the level's row); the plate comes from the store call, so nothing here reads it
            'UserVip' => fn ($q) => $q->select(['id', 'user_id', 'expire', 'level', 'is_used'])->without('OVip'),
            'country:id,name,iso,flag',
            'medals' => fn ($q) => $q->where('picked', true)
                ->with([
                    'achievementLevel' => fn ($q) => $q->select(['id', 'valid_image'])
                        ->with('achievement:id,name,type'),
                ])
                ->limit(5),
        ];

        return \Modules\Ranking\Support\UserRelations::loadable($relations);
    }

    /**
     * Inclusive [start, end] window for a unified-ranking period in the configured
     * timezone, the weekly bucket from Sunday. Mirrors
     * RankingScoreService::bucketToken boundaries so backfill rebuilds the SAME
     * bucket the live ZINCRBYs write into.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public function rankingPeriodWindow(string $period): array
    {
        // Delegate to RankingScoreService::periodWindow — the SINGLE source of truth
        // bucketToken() also derives from — so the window this backfill SUMs is
        // provably the same bucket the live ZINCRBYs write into (the week is
        // Sunday to Saturday).
        return app(\Modules\Ranking\Services\RankingScoreService::class)->periodWindow($period);
    }

    /**
     * The points of a board section in a window, per member [member => score], asked of the features that produce them through
     * the ScoreHistory port (the ranking never reads their tables). A section nobody serves is empty. The bounds are brought to
     * config('app.timezone') first: the period window is in the panel timezone, the rows' created_at in the storage one, and
     * without this the current hour falls outside the window.
     *
     * $to null = no upper bound; $fromExclusive = rows STRICTLY after $from (the gap tail and the incremental delta use it so
     * two windows are disjoint at a watermark: no row is counted twice).
     *
     * @return array<int|string, float>
     */
    public function sectionScores(string $section, $from, $to = null, bool $fromExclusive = false): array
    {
        $zone = config('app.timezone');

        return app(ScoreHistories::class)->scores(
            $section,
            Carbon::parse($from)->setTimezone($zone),
            $to === null ? null : Carbon::parse($to)->setTimezone($zone),
            $fromExclusive
        );
    }


    /**
     * Merge two [member => score] maps by summing per member. Used to combine the
     * normal-gift giftPrice base/tail with the lucky turnover base/tail for wealth,
     * so both the backfill and the on-read fallback reconstruct the IDENTICAL value
     * the live ZINCRBYs hold (normal giftPrice + lucky turnover per sender).
     *
     * @param array<int|string, float> $a
     * @param array<int|string, float> $b
     * @return array<int|string, float>
     */
    public function mergeScoreMaps(array $a, array $b): array
    {
        foreach ($b as $member => $score) {
            $a[$member] = ($a[$member] ?? 0.0) + (float) $score;
        }

        return $a;
    }


    /** the sections the on-read fallback rebuilds (the games board waits for the backfill) */
    private const FALLBACK_SECTIONS = ['wealth', 'charm', 'agency', 'lucky'];

    /** the sections a ranking prize is paid on: wealth, charm, games, lucky and agency (the charge board is not a ranking section) */
    private const REWARD_SECTIONS = ['wealth', 'charm', 'games', 'lucky', 'agency'];

    /**
     * On-read DB fallback for a section/period, returned in RankingScoreService::topN
     * shape ([['member'=>string,'score'=>float], ...], score-desc, sliced to $limit).
     *
     * Used ONLY when the live Redis bucket is empty — the hourly bucket rolls every
     * hour and stays empty until the first write or the 15-min backfill, so without
     * this the hourly board is blank for up to 15 min each hour. The same source
     * the backfill uses, cached briefly so a thundering herd at the hour boundary
     * hits the DB once, then the next write/backfill repopulates Redis. The games
     * board has no on-read fallback (it waits for the backfill).
     *
     * @return array<int, array{member:string, score:float}>
     */
    public function fallbackTopN(string $section, string $period, int $limit): array
    {
        $cacheKey = "rank:fallback:{$section}:{$period}:" . $this->rankingPeriodWindow($period)[0]->format('YmdH');

        return \Cache::remember($cacheKey, 30, function () use ($section, $period, $limit) {
            if (! in_array($section, self::FALLBACK_SECTIONS, true)) {
                return [];
            }

            [$start, $end] = $this->rankingPeriodWindow($period);
            $scores = $this->sortLikeRedis($this->sectionScores($section, $start, $end));

            $out = [];
            foreach (array_slice($scores, 0, $limit, true) as $member => $score) {
                if ((float) $score == 0.0 || (string) $member === '0' || $member === '' || $member === null) {
                    continue;
                }
                $out[] = ['member' => (string) $member, 'score' => (float) $score];
            }

            return $out;
        });
    }

    /**
     * The board a RankingReward command pays from (#969), in the order the live
     * board shows it. ONE source for the daily/weekly/monthly commands:
     *   - the points are the ones the producing features report (a gift's giftPrice
     *     is the send total, so the quantity is never counted twice; the lucky host
     *     cut stays out of wealth and the sender's turnover is added instead;
     *     the games board is the coins won), the same answer the live board and
     *     the backfill are built from;
     *   - ties ordered like ZREVRANGE (sortLikeRedis), so the member paid at a
     *     tied rank is the one the board lists there.
     *
     * @return array<int|string, float> ordered [member => score], zero/invalid members dropped
     */
    public function rewardBoard(string $section, $start, $end): array
    {
        $scores = in_array($section, self::REWARD_SECTIONS, true) ? $this->sectionScores($section, $start, $end) : [];

        $scores = array_filter(
            $scores,
            fn ($score, $member) => (float) $score != 0.0 && $member !== null && $member !== '' && (string) $member !== '0',
            ARRAY_FILTER_USE_BOTH
        );

        return $this->sortLikeRedis($scores);
    }


    /**
     * Order a [member => score] map the way RankingScoreService::topN reads it
     * back: ZREVRANGE is score descending and, on equal scores, member bytes
     * descending (ids compare as strings, so "9" sorts above "10"). The board,
     * the on-read fallback and the reward payout must all agree on this, or a
     * tie at the paid rank pays someone the board does not list there.
     *
     * @param  array<int|string, float>  $scores
     * @return array<int|string, float>
     */
    public function sortLikeRedis(array $scores): array
    {
        uksort($scores, function ($a, $b) use ($scores) {
            $byScore = (float) $scores[$b] <=> (float) $scores[$a];

            return $byScore !== 0 ? $byScore : strcmp((string) $b, (string) $a);
        });

        return $scores;
    }
}

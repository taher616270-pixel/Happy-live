<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Services;

use Modules\AgencyApp\Transformers\Api\V1\NewAgencyRankingResource;
use Modules\AgencyApp\Entities\Agency;
use Modules\Ranking\Ports\RankedRow;
use Modules\Ranking\Ports\RankingSource;
use Illuminate\Pagination\LengthAwarePaginator;

/** AGENCIES side of the ranking port: the agency board (class 5), hydrated and shaped exactly as RankingRepository::hydrateAgencyRanking did. */
final class AgencyRankingSource implements RankingSource
{
    public function section(): string
    {
        return 'agency';
    }

    public function hydrate(array $topN): LengthAwarePaginator
    {
        $perPage = max(1, count($topN));

        if (empty($topN)) {
            return new LengthAwarePaginator(collect(), 0, 10, 1, [
                'path' => LengthAwarePaginator::resolveCurrentPath(),
            ]);
        }

        $ids = array_map(fn ($r) => (int) $r['member'], $topN);
        $cacheKey = 'rank:hydrate:agency:' . md5(implode(',', $ids));

        $agencies = \Cache::remember($cacheKey, 20, function () use ($ids) {
            return Agency::query()
                ->whereIn('id', $ids)
                ->with('owner')
                ->select(['id', 'name', 'notice', 'phone', 'img', 'app_owner_id'])
                ->get()
                ->keyBy('id');
        });

        $previousScore = null;

        $result = collect();
        foreach ($topN as $row) {
            $agency = $agencies[(int) $row['member']] ?? null;
            if (!$agency) {
                continue;
            }

            $score = (float) $row['score'];

            $item = new RankedRow();
            $item->total_gifts = $score;
            $item->rank = $result->count() + 1;
            $item->gap_to_above = $previousScore === null
                ? null
                : (int) ceil(max(0.0, $previousScore - $score) + 1);
            $item->setRelation('ranker', $agency);
            $result->push($item);

            $previousScore = $score;
        }

        return new LengthAwarePaginator(
            $result->values(),
            $result->count(),
            $perPage,
            1,
            ['path' => LengthAwarePaginator::resolveCurrentPath()]
        );
    }

    public function present(mixed $rows): mixed
    {
        return NewAgencyRankingResource::collection($rows);
    }
}

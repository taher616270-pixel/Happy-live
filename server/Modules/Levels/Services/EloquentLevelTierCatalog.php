<?php

declare(strict_types=1);

namespace Modules\Levels\Services;

use App\Support\I18n\Translated;
use Modules\Levels\Contracts\LevelTierCatalog;
use Modules\Levels\Contracts\LevelTierData;
use Modules\Levels\Entities\LevelTier;

/**
 * The real level ladders, behind the base's LevelTierCatalog port. Reads LevelTier::getCached() (flushed by
 * LevelTier::flushLevelCaches on every write). Bound `scoped`: one instance per request (Octane and the queue worker reset it),
 * so the ladders are built once per request, not once per question - a list of users asks for two ladders per user. A write
 * inside the same request empties the memo through flush() (called by LevelTier::flushLevelCaches).
 */
final class EloquentLevelTierCatalog implements LevelTierCatalog
{
    /** @var array<int,list<LevelTierData>> this request's ladders, by type */
    private array $ladders = [];

    public function flush(): void
    {
        $this->ladders = [];
    }

    public function byType(int $type): array
    {
        return $this->ladders[$type] ??= LevelTier::getCached()
            ->filter(fn ($t) => (int) $t->type === $type)
            ->sortBy(fn ($t) => (int) $t->level)
            ->values()->pipe(fn ($rows) => $this->dataFor($rows));
    }

    public function find(int $type, int $level): ?LevelTierData
    {
        // the table has no unique key on (type, level): two rows for one level answer with the higher exp, as the query this replaced did (ORDER BY exp DESC)
        $row = LevelTier::getCached()->filter(fn ($t) => (int) $t->type === $type && (int) $t->level === $level)->sortByDesc('exp')->first();

        return $row ? $this->dataFor(collect([$row]))[0] : null;
    }

    public function nextAfter(int $type, int $level): ?LevelTierData
    {
        foreach ($this->byType($type) as $tier) {
            if ($tier->level > $level) {
                return $tier;
            }
        }

        return null;
    }

    /** a tie on exp answers the higher level (owner decision, as the current code does); the DB key (type, exp) makes a tie impossible in practice */
    public function levelForExp(int $type, int|float $exp): ?LevelTierData
    {
        $best = null;
        foreach ($this->byType($type) as $tier) {
            if ($tier->exp <= $exp && ($best === null || $tier->exp >= $best->exp)) {
                $best = $tier;
            }
        }

        return $best;
    }

    /**
     * One lookup for the whole ladder: each name in the reader's language, then the default language (the column), then English.
     *
     * @param  \Illuminate\Support\Collection<int,LevelTier>  $rows
     * @return list<LevelTierData>
     */
    private function dataFor($rows): array
    {
        $locale = app()->getLocale();
        $names = Translated::many($rows, 'name');

        return $rows->map(fn (LevelTier $t) => new LevelTierData((int) $t->id, (int) $t->type, (int) $t->level, $t->exp + 0, $t->img, [$locale => $names[$t->getKey()] ?? '']))->all();
    }
}

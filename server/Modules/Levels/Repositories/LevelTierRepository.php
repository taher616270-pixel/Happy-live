<?php

namespace Modules\Levels\Repositories;

use Illuminate\Support\Facades\Cache;
use Modules\Levels\Entities\LevelTier;

/** The ladders as the level-badge list reads them (GET levels/badges): a short ladder level by level, a long one in chunks of ten. */
class LevelTierRepository
{
    /** A ladder of this many levels or fewer shows every level with its own picture; a longer one is cut in chunks of ten. */
    public const SHOW_EVERY_LEVEL_UP_TO = 30;

    public function getLevelGroups(): array
    {
        return Cache::remember('levels_chunks', 3600, function () {
            return [
                'sender' => $this->mapChunk($this->getLevelsByType(2)),
                'receiver' => $this->mapChunk($this->getLevelsByType(1)),
                'charge' => $this->mapChunk($this->getLevelsByType(5)),
            ];
        });
    }

    private function mapChunk($tiers)
    {
        $size = $tiers->count() <= self::SHOW_EVERY_LEVEL_UP_TO ? 1 : 10;

        return $tiers->chunk($size)->map(function ($chunk) {
            return [
                'minlevel' => $chunk->first()->level,
                'maxlevel' => $chunk->last()->level,
                'badge'    => $chunk->last()->img,
            ];
        })->values()->toArray();
    }

    public function getLevelsByType(int $type)
    {
        return LevelTier::query()->where('type', $type)->orderBy('level')->get();
    }
}

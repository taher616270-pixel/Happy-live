<?php

namespace Modules\Levels\Services;

/**
 * The level badges of the people on a list (sender and receiver ladders), for every screen that lists people (the lists of other features, the charging agents'
 * list, the social lists). Other features ask it by the name levels.list_badges (FeatureCalls); without the levels feature they get two empty lists.
 * It also loads the privilege flags of all the listed people at once, before any of them is drawn.
 */
class ListLevelBadges
{

    /**
     * @param $vipsSenderImages
     * @param $vipsReceivedImages
     * @return array
     */
    public function getLevelsSenderAndReceiver($data): array
    {
        // every list that renders people asks this first: load their privilege flags (kick/ban protection, hidden country...) for all of them at once
        \App\Support\UserPayload::value(null, 'privileges_preload', collect($data)->pluck('id')->filter()->all(), null);

        $vipsSenderImages   = $data->pluck('total_sender_level');
        $vipsReceivedImages = $data->pluck('total_received_level');

        $vipsSenderImages   = $this->getLevel($vipsSenderImages, 2);
        $vipsReceivedImages = $this->getLevel($vipsReceivedImages);
        return [$vipsSenderImages, $vipsReceivedImages];
    }

    /**
     * @param $vipsSenderImages
     * @return \Illuminate\Database\Eloquent\Builder[]|\Illuminate\Database\Eloquent\Collection
     */
    public function getLevel($levelsList, $type = 1)
    {
        $wanted = collect($levelsList)->map(fn ($l) => (int) $l)->all();

        return collect(app(\Modules\Levels\Contracts\LevelTierCatalog::class)->byType((int) $type))
            ->filter(fn ($t) => in_array($t->level, $wanted, true))
            ->map(fn ($t) => (object) ['img' => $t->img, 'level' => $t->level])
            ->values();
    }

}

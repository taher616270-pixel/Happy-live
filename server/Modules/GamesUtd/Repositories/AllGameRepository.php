<?php

namespace Modules\GamesUtd\Repositories;

use Modules\GamesUtd\Entities\AllGame;

class AllGameRepository
{
    public function getAllEnabledGames()
    {
        return AllGame::query()
            ->where(fn($q) => $q->where('url', '!=', null)->where('url', '!=', ''))
            ->where('is_enable', true)
            // The games of a closed studio are not offered.
            ->when(\Modules\GamesUtd\Support\ProviderStudios::closedCodes() !== [], fn ($q) => $q->whereNotIn('provider_code', \Modules\GamesUtd\Support\ProviderStudios::closedCodes()))
            ->get();
    }

    public function findGameById($gameId)
    {
        return AllGame::find($gameId);
    }
}

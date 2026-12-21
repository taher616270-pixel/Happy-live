<?php

namespace Modules\GamesUtd\Support;

use Modules\GamesUtd\Ports\GameTopGamers;
use Modules\GamesUtd\Repositories\CoinGameUserRepository;

/** Today's three biggest winners for the home top-avatars block. No coins, because the block is cached for everyone. */
final class TopGamers implements GameTopGamers
{
    public function topGamers(): array
    {
        return app(CoinGameUserRepository::class)->topThree()->map(fn ($row) => [
            'id' => $row->id,
            'user' => [
                'id' => $row->user?->id ?? 0,
                'uid' => $row->user?->uid ?? 0,
                'name' => $row->user?->name ?? '',
                'image' => \App\Support\Avatar::of($row->user) ?? '',
            ],
        ])->all();
    }
}

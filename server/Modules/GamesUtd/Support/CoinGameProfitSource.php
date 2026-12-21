<?php

namespace Modules\GamesUtd\Support;

use Modules\GamesUtd\Entities\AllGame;
use Modules\Wallet\Support\ProfitSources\ProfitSource;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/** The games' table for the base's profit log: coin_game_users, booked against the player, with the game's name. */
final class CoinGameProfitSource implements ProfitSource
{
    public function table(): string
    {
        return 'coin_game_users';
    }

    public function connection(): ?string
    {
        return null;
    }

    public function userColumn(): string
    {
        return 'user_id';
    }

    public function type(): string
    {
        return 'game';
    }

    public function subType(): string
    {
        return 'coin_game_users';
    }

    public function rows(?CarbonInterface $from, ?CarbonInterface $to): iterable
    {
        $rows = DB::table('coin_game_users')
            ->select('id', 'user_id', 'game_id', 'app_profit_coins', 'created_at')
            ->where('app_profit_coins', '!=', 0)
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from))
            ->when($to, fn ($q) => $q->where('created_at', '<=', $to))
            ->get();

        $names = AllGame::whereIn('id', $rows->pluck('game_id')->filter()->unique()->all())->pluck('name', 'id');

        return $rows->map(fn ($row) => (object) [
            'id' => $row->id,
            'user_id' => $row->user_id,
            'app_profit_coins' => $row->app_profit_coins,
            'created_at' => $row->created_at,
            'itemName' => $names[$row->game_id] ?? '',
        ]);
    }
}

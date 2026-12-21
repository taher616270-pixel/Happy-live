<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\GamesUtd\Support\PlayTotals;

/** All the games a user ever played, the archived rounds included. Bound as scoped: one request asks each number once. */
final class EloquentUserGameStats
{
    /** @var array<int, array{lose: int, win: int}> */
    private array $totals = [];

    public function coinsWon(User $user): int
    {
        return $this->totals($user)['win'];
    }

    public function coinsLost(User $user): int
    {
        return $this->totals($user)['lose'];
    }

    public function rounds(User $user): int
    {
        $count = static fn (string $table) => DB::table($table)->selectRaw('count(*) as n')->where('user_id', $user->getKey());

        return (int) DB::query()->fromSub($count('coin_game_users')->unionAll($count('coin_game_users_archive')), 'plays')->sum('n');
    }

    /** @return array{lose: int, win: int} */
    private function totals(User $user): array
    {
        return $this->totals[(int) $user->getKey()] ??= PlayTotals::sum(only: fn ($part) => $part->where('user_id', $user->getKey()));
    }
}

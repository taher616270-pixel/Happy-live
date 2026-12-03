<?php

declare(strict_types=1);

namespace Modules\Levels\Support;

use App\Models\User;
use Modules\Levels\Contracts\LevelTierCatalog;

/**
 * The wealth level a user counts to and how much of the gap to it is still to earn (it was the User model's next_sender_level_info attribute). It says what
 * the level card and the bar of the gift sheet say: a new account is level 0, which has no row on the ladder, so it counts to the first level from 0 exp;
 * at the top it counts to the top level itself and nothing is left to earn; with no ladder at all, to 0. The share is between 0 and 1 (a stored level that
 * is behind or ahead of the exp until it is set again leaves none, or all, of the gap). Both steps come from the ladder (the catalogue), not from the columns
 * a caller happened to load on the user's level relation (my data loads its id, picture and level only).
 */
final class NextSenderLevelInfo
{
    /** @return array{next_level: int, remaining_exp_ratio: float} */
    public static function of(User $user): array
    {
        $catalog = app(LevelTierCatalog::class);
        $level = (int) ($user->senderLevel?->level ?? 0);
        $next = $catalog->nextAfter(2, $level);

        if (! $next) {
            return ['next_level' => $level, 'remaining_exp_ratio' => 0.0];
        }

        $gap = max($next->exp - ($catalog->find(2, $level)?->exp ?? 0), 1);
        $remaining = max($next->exp - $user->total_sender_diamonds, 0);

        return ['next_level' => $next->level, 'remaining_exp_ratio' => round(min($remaining / $gap, 1), 2)];
    }
}

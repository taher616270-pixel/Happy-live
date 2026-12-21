<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Support;

/**
 * The virtual world on the provider's wire. It calls the same wallet callbacks with this game id: such a call is a
 * purchase, not a bet, so it never reaches the games ranking or profit. It needs the world's own launch token
 * (WorldLaunchToken).
 */
final class WorldGame
{
    public const GAME_ID = 'utd_world';

    public static function is(mixed $gameId): bool
    {
        return is_string($gameId) && $gameId === self::GAME_ID;
    }
}

<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Support\Wave;

/**
 * The session a game token belongs to: one line of f_games_utd__wave_sessions (player, game, environment).
 * `appTokenId` is the app session that opened the game (empty when there was none); the game ends with it.
 */
final class WaveSession
{
    public function __construct(
        public readonly int $id,
        public readonly int $userId,
        public readonly string $gameId,
        public readonly string $env,
        public readonly ?int $appTokenId = null,
    ) {
    }
}

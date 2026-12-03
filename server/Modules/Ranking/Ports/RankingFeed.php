<?php

declare(strict_types=1);

namespace Modules\Ranking\Ports;

/**
 * "Something that scores happened": the base tells the ranking feature without naming it. A gift was booked, a lucky
 * gift was spent, a game was won.
 *
 * Best-effort by contract. Every caller sits after the money committed and wraps the call in its own try/catch, because a
 * Redis blip must never fail a gift or a wallet credit; the ranking feature's own backfill rebuilds any board from the
 * database. The feature binds the real one from its provider; a base without it binds NullRankingFeed and nothing is scored.
 */
interface RankingFeed
{
    /**
     * @param string     $section 'wealth' | 'charm' | 'agency' | 'lucky' | 'games'
     * @param int|string $member  the user id (the agency id for 'agency')
     */
    public function add(string $section, int|string $member, int|float|string $points): void;

    /**
     * Many increments in one flush; the caller has aggregated per member.
     *
     * @param array<string, array<int|string, float>> $bySection [section => [member => points]]
     */
    public function addBatch(array $bySection): void;

    /** A game win credited $coins to $userId (coin_game_users.type = 1). */
    public function gamePlayed(int $userId, int $coins): void;
}

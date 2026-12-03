<?php

declare(strict_types=1);

namespace Modules\Levels\Contracts;

/**
 * The level ladders, read by the base without knowing who keeps them (PORTS-backlog, Mokalled's request).
 *
 * The levels/VIP feature binds the real catalogue from its provider (cached there: the ladders change a few times a
 * year and are read on every profile); a base without it binds NullLevelTierCatalog and every question answers
 * "no such level". Reading only: the ladders are written by their owner.
 */
interface LevelTierCatalog
{
    /** @return list<LevelTierData> the ladder of one type, lowest level first */
    public function byType(int $type): array;

    /** the level of that ladder, or null when it does not exist (a ladder this install never had included) */
    public function find(int $type, int $level): ?LevelTierData;

    /** the level right above $level on that ladder, null at the top or when the ladder is unknown */
    public function nextAfter(int $type, int $level): ?LevelTierData;

    /**
     * the highest ladder step whose start is at most $exp (what `exp <= x ORDER BY exp DESC` asked), null below the first.
     * Two levels starting at the same exp: the HIGHER level answers (what UpdateUserWhenSendGift::getLevel gave with
     * `ORDER BY exp DESC, level DESC`; owner of the lead 2026-10-12: nobody's level changes on the move to the catalogue).
     */
    public function levelForExp(int $type, int|float $exp): ?LevelTierData;
}

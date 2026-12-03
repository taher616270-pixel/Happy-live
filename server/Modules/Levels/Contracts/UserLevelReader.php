<?php

declare(strict_types=1);

namespace Modules\Levels\Contracts;

use App\Models\User;

/**
 * A user's wealth / charm level and its badge, read by the base without knowing which feature keeps the ladders
 * (the levels feature binds the real reader from its provider; whoever else needs a level asks FeatureCalls 'levels.legacy_level' and keeps its own answer for "no levels").
 * The experience is the one stored on the user row (written by levels.award_exp); the reader reads no gift ledger.
 *
 * $type is the ladder (level_tiers.type): 1 receiver ("charm"), 2 sender ("wealth"), 3 the vip flag of a gift (read from the sent side).
 */
interface UserLevelReader
{
    /** the level of that ladder; 0 when the user has none or does not exist. Always by the user's id. */
    public function levelOf(User|int $user, int $type): int;

    /** the badge image of that level (the level above, with the sub level added), '' when there is none. Reading it writes no level log. */
    public function badgeOf(User|int $user, int $type): string;

    /**
     * What Common::getLevel() always answered, kept bit for bit for its remaining callers: a stdClass for an unknown id, the badge when
     * $isImage, the level otherwise (and a level log written on the read, legacy behaviour). The first argument may be an id or - the historical
     * quirk - a model, read as it is. New code calls levelOf()/badgeOf().
     *
     * @deprecated goes with the last caller of Common::getLevel; nobody but that shim calls it (LegacyLevelHasOneCallerTest)
     */
    public function legacyLevel(mixed $user = null, mixed $type = null, bool $isImage = false): mixed;
}

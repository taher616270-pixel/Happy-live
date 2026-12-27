<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Contracts;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The ladder of levels as the agencies' salary engine and reports read it (the agencies split, card 3): the host earnings, the host centre,
 * the agency reports and the portals ask this port, never the ladder's model. Card 4 moves the ladder (Target, TargetGeneration...) to the
 * Targets feature, which then answers this port; the answers here are the very queries the readers made before (no behaviour moves).
 *
 * A level is the ladder row (diamonds, hours, days, level, the amounts TierAmounts reads, the old percentage columns).
 */
interface TargetLadder
{
    /** the levels in force at $at (now when null), ascending by diamonds; empty when no ladder was ever written */
    public function levels(?CarbonInterface $at = null): Collection;

    /** a level by its id, of any generation (a salary row keeps the level it was priced on) */
    public function level(int $id): ?Model;

    /** the first level in force now above $diamonds (the lowest level when $diamonds is null) */
    public function levelAbove(int|float|string|null $diamonds): ?Model;

    /** the level in force now with the highest old percentage (`usd`) under $usd: the agency share of the percentage model */
    public function lastUnderUsd(int|float|string|null $usd): ?Model;

    /** the level a row of $owner names in its $foreignKey (a salary row's target_id, a wallet log's related_id), as a relation of $owner */
    public function levelOf(Model $owner, string $foreignKey): BelongsTo;
}

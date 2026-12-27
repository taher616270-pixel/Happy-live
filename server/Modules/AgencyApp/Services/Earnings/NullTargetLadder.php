<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Services\Earnings;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\AgencyApp\Contracts\TargetLadder;

/**
 * The ladder without the Targets feature (the agencies split, card 4, D2): no level at all - the salary engine prices no level, the host
 * centre and the lists show none. A row that names a level reads it as missing.
 */
final class NullTargetLadder implements TargetLadder
{
    public function levels(?CarbonInterface $at = null): Collection
    {
        return new Collection();
    }

    public function level(int $id): ?Model
    {
        return null;
    }

    public function levelAbove(int|float|string|null $diamonds): ?Model
    {
        return null;
    }

    public function lastUnderUsd(int|float|string|null $usd): ?Model
    {
        return null;
    }

    public function levelOf(Model $owner, string $foreignKey): BelongsTo
    {
        return $owner->belongsTo(get_class($owner), $foreignKey)->whereRaw('1 = 0');
    }
}

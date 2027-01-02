<?php

declare(strict_types=1);

namespace Modules\Targets\Services;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\AgencyApp\Contracts\TargetLadder;
use Modules\Targets\Entities\Target;

/** The ladder read from its tables (the Targets feature answers the agencies' port): each answer is the query its readers made before, word for word. */
final class EloquentTargetLadder implements TargetLadder
{
    public function levels(?CarbonInterface $at = null): Collection
    {
        return Target::currentLadder($at);
    }

    public function level(int $id): ?Model
    {
        return Target::withoutGlobalScopes()->find($id);
    }

    public function levelAbove(int|float|string|null $diamonds): ?Model
    {
        $query = Target::currentLadderQuery();
        if ($diamonds !== null) {
            $query->where('diamonds', '>', $diamonds);
        }

        return $query->orderBy('diamonds')->first();
    }

    public function lastUnderUsd(int|float|string|null $usd): ?Model
    {
        return Target::currentLadderQuery()->where('usd', '<', $usd)->orderBy('usd', 'desc')->first();
    }

    public function levelOf(Model $owner, string $foreignKey): BelongsTo
    {
        return $owner->belongsTo(Target::class, $foreignKey);
    }
}

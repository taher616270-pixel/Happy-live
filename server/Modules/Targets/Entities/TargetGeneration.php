<?php

namespace Modules\Targets\Entities;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * One version of the tier ladder's "when did it start".
 *
 * `targets` is not a single setting that gets superseded, the way
 * unit_target_policies is - it is N rows read TOGETHER as one ladder. This
 * table holds the ONE fact an edit changes ("this version starts at T"),
 * shared by every `targets` row of that edit through `generation_id`, so the
 * fact is never copied and cannot drift between rows the way it would if
 * effective_from lived on `targets` itself. See
 * 2026_09_23_010000_create_target_generations_table for the full reasoning.
 *
 * INSERT-ONLY, same enforcement as UnitTargetPolicy: update()/delete() throw
 * here, and 2026_09_23_030000 backs it with BEFORE UPDATE/DELETE triggers a
 * query-builder write cannot dodge.
 */
class TargetGeneration extends Model
{
    protected $table = 'target_generations';

    protected $guarded = [];

    protected $casts = [
        'effective_from' => 'datetime',
    ];

    /**
     * The id of the generation in force at $at (default: now), or null when
     * the ladder has never had a generation - a fresh install before its
     * first edit and before the one-time backfill script has run.
     *
     * Returns the id, not the model: Target::currentLadder() only ever needs
     * it to filter `targets`, and resolving the model here would be a query
     * neither caller wants.
     */
    public static function inForceIdAt(?CarbonInterface $at = null): ?int
    {
        return static::query()
            ->where('effective_from', '<=', $at ?? Carbon::now())
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->value('id');
    }

    /**
     * Insert a new generation and its full set of tier rows as one version,
     * atomically. $rows is the COMPLETE ladder the new generation prices -
     * not a diff - because a ladder is read as a whole (Target::currentLadder())
     * and a partial generation would answer "which tier" with some tiers
     * missing.
     *
     * $rows are plain attribute arrays for `targets` (diamonds, usd,
     * agency_share, db_percentage, app_profit_percentage, hours, days, ...);
     * `generation_id` and `level` are set here, not by the caller - level
     * always reflects ascending diamond order within the new generation,
     * mirroring Target::resequenceLevels() but scoped to this generation only.
     *
     * @param array<int, array<string, mixed>> $rows
     */
    /** @param int|null $coinRate the coin price the ladder was split at (the target pages); null for a ladder typed in dollars */
    public static function startNew(array $rows, CarbonInterface $effectiveFrom, ?int $createdBy = null, ?int $coinRate = null): self
    {
        return DB::transaction(function () use ($rows, $effectiveFrom, $createdBy, $coinRate) {
            $generation = static::create([
                'effective_from' => $effectiveFrom,
                'created_by' => $createdBy,
            ] + ($coinRate === null ? [] : ['coin_rate' => $coinRate]));

            $ordered = collect($rows)->sortBy('diamonds')->values();

            foreach ($ordered as $index => $row) {
                Target::create(array_merge($row, [
                    'generation_id' => $generation->id,
                    'level' => $index + 1,
                ]));
            }

            return $generation;
        });
    }

    /**
     * Every `targets` row this generation prices, ascending by diamonds.
     */
    public function tiers(): Collection
    {
        return Target::query()
            ->where('generation_id', $this->id)
            ->orderBy('diamonds')
            ->get();
    }

    protected static function booted(): void
    {
        static::updating(function () {
            throw new \DomainException(
                'A target generation is history: it is when a ladder version started pricing tiers. '
                . 'Save a new generation instead.'
            );
        });

        static::deleting(function () {
            throw new \DomainException(
                'A target generation is history: tier rows still point at it by generation_id.'
            );
        });
    }
}

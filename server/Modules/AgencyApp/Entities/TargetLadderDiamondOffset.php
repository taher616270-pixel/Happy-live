<?php

namespace Modules\AgencyApp\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The diamonds the TARGET LADDER has already "reset past", per host, per
 * agency, per day (owner's decision, fifth adversarial review, 2026-09-24).
 *
 * Exact same device as UnitTargetDiamondOffset (2026_09_18_120000), for the
 * identical reason: monthly_diamond_receives is the host's real diamond
 * counter - rankings, reports, host screens - never the target engine's
 * private state. HostEarningsService subtracts the sum of these over its
 * window so a ladder change can zero the TARGET COMPUTATION's starting
 * point without ever touching the raw counter every other feature reads.
 */
class TargetLadderDiamondOffset extends Model
{
    protected $table = 'target_ladder_diamond_offsets';

    protected $guarded = [];

    protected $casts = [
        'user_id' => 'integer',
        'agency_id' => 'integer',
        'offset_date' => 'date',
        'diamonds' => 'integer',
    ];

    /**
     * Add $diamonds to the day's offset (negative to take them back).
     *
     * One atomic upsert, not a read-modify-write - see
     * UnitTargetDiamondOffset::add()'s own docblock for the reasoning,
     * identical here.
     */
    public static function add(int $userId, int $agencyId, string $date, int $diamonds): void
    {
        if ($diamonds === 0) {
            return;
        }

        DB::statement(
            'INSERT INTO target_ladder_diamond_offsets (user_id, agency_id, offset_date, diamonds, created_at, updated_at)'
            . ' VALUES (?, ?, ?, ?, NOW(), NOW())'
            . ' ON DUPLICATE KEY UPDATE diamonds = diamonds + VALUES(diamonds), updated_at = NOW()',
            [$userId, $agencyId, $date, $diamonds]
        );
    }

    /**
     * The diamonds already reset past by a ladder change, for this host in
     * this agency, between two instants. Day-grained: see the migration.
     */
    public static function between(int $userId, int $agencyId, \DateTimeInterface $start, \DateTimeInterface $end): int
    {
        return (int) static::query()
            ->where('user_id', $userId)
            ->where('agency_id', $agencyId)
            ->whereBetween('offset_date', [$start->format('Y-m-d'), $end->format('Y-m-d')])
            ->sum('diamonds');
    }
}

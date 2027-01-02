<?php

namespace Modules\Targets\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The diamonds the unit engine has already paid for, per host, per agency, per
 * day.
 *
 * The tiered engine subtracts the sum of these from the monthly counter before
 * it scores a window, so the two engines can share monthly_diamond_receives
 * without ever paying for the same diamond twice. See the migration for the
 * measured double payment this exists to stop.
 */
class UnitTargetDiamondOffset extends Model
{
    protected $table = 'unit_target_diamond_offsets';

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
     * One atomic upsert, not a read-modify-write: the caller already holds the
     * host's counter lock, but this row is keyed by AGENCY as well, and the
     * same host can be accruing under two agencies across a transfer. ON
     * DUPLICATE KEY UPDATE makes the sum right regardless of who wins.
     */
    public static function add(int $userId, int $agencyId, string $date, int $diamonds): void
    {
        if ($diamonds === 0) {
            return;
        }

        DB::statement(
            'INSERT INTO unit_target_diamond_offsets (user_id, agency_id, offset_date, diamonds, created_at, updated_at)'
            . ' VALUES (?, ?, ?, ?, NOW(), NOW())'
            . ' ON DUPLICATE KEY UPDATE diamonds = diamonds + VALUES(diamonds), updated_at = NOW()',
            [$userId, $agencyId, $date, $diamonds]
        );
    }

    /**
     * The diamonds already paid for as units, for this host in this agency,
     * between two instants. Day-grained: see the migration.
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

<?php

namespace Modules\Targets\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The unpaid carry a switch away from the unit system handed back to the
 * tiered engine, dated the day of the RETURN - never the days the diamonds
 * originally arrived. See the migration
 * for why: those original days belong to a window that is either irrelevant
 * or already closed, and "the carry is never lost" only holds if it lands
 * somewhere still open.
 *
 * ADDED to a window's raw diamond total (HostEarningsService::
 * netDiamondsForWindow()), the mirror of UnitTargetDiamondOffset which is
 * SUBTRACTED - kept as two tables rather than one signed column because the
 * subtraction side treats an already-negative figure as corruption and
 * refuses to let it inflate anything.
 */
class UnitTargetReturnedCarry extends Model
{
    protected $table = 'unit_target_returned_carries';

    protected $guarded = [];

    protected $casts = [
        'user_id' => 'integer',
        'agency_id' => 'integer',
        'credited_date' => 'date',
        'diamonds' => 'integer',
    ];

    /** Credit $diamonds to the day's return (negative to correct a mistake). */
    public static function add(int $userId, int $agencyId, string $date, int $diamonds): void
    {
        if ($diamonds === 0) {
            return;
        }

        DB::statement(
            'INSERT INTO unit_target_returned_carries (user_id, agency_id, credited_date, diamonds, created_at, updated_at)'
            . ' VALUES (?, ?, ?, ?, NOW(), NOW())'
            . ' ON DUPLICATE KEY UPDATE diamonds = diamonds + VALUES(diamonds), updated_at = NOW()',
            [$userId, $agencyId, $date, $diamonds]
        );
    }

    /** The carry returned to this host in this agency, between two instants. Day-grained. */
    public static function between(int $userId, int $agencyId, \DateTimeInterface $start, \DateTimeInterface $end): int
    {
        return (int) static::query()
            ->where('user_id', $userId)
            ->where('agency_id', $agencyId)
            ->whereBetween('credited_date', [$start->format('Y-m-d'), $end->format('Y-m-d')])
            ->sum('diamonds');
    }
}

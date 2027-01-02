<?php

namespace Modules\Targets\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\AgencyApp\Entities\UserTargetEarning;
use App\Models\User;

/**
 * The record of one crossing of the unit line.
 *
 * THIS ROW DOES NOT MOVE MONEY. The dollars are added to a user_target_earnings row
 * and paid by UserEarningsObserver, exactly the way the tiered system pays
 * them; user_target_earning_id names the row that carries them. What lives here is
 * everything that row cannot say: which policy version priced the unit, how
 * many units this crossing paid, and what has since been reversed.
 *
 * THE PRICE IS A SNAPSHOT. unit_target_policy_id is the version, and
 * unit_diamonds / unit_amount / agency_unit_amount / bd_unit_amount are the
 * figures taken from it at that instant. UnitTargetPolicy is insert-only
 * precisely so the version can still be read; the snapshot is here so a payout
 * can be checked without reading it at all, and so a later version can never
 * restate what a past unit was paid at - by construction, not by care.
 *
 * AMOUNTS ARE DERIVED FROM THE LIVE UNIT COUNT. units_count units were paid and
 * reversed_units of them have since been taken back, so what this row is
 * currently worth is (units_count - reversed_units) x the per-unit figures.
 * Storing the totals as well would be a second copy of the same money.
 */
class UnitTargetPayout extends Model
{
    protected $table = 'unit_target_payouts';

    protected $guarded = [];

    /**
     * unit_amount / agency_unit_amount / bd_unit_amount are DECIMAL(20,4) and
     * are deliberately left uncast, so they reach PHP as exact decimal strings
     * for bcmath - the same choice UserTargetEarning and UnitTargetPolicy document.
     */
    protected $casts = [
        'user_id' => 'integer',
        'agency_id' => 'integer',
        'epoch' => 'integer',
        'unit_sequence' => 'integer',
        'units_count' => 'integer',
        'reversed_units' => 'integer',
        'unit_target_policy_id' => 'integer',
        'unit_diamonds' => 'integer',
        'user_target_earning_id' => 'integer',
        'reversed_at' => 'datetime',
    ];

    /** Units of this row that have not been reversed. */
    public function liveUnits(): int
    {
        return max(0, (int) $this->units_count - (int) $this->reversed_units);
    }

    public function policy()
    {
        return $this->belongsTo(UnitTargetPolicy::class, 'unit_target_policy_id');
    }

    public function salaryRow()
    {
        return $this->belongsTo(UserTargetEarning::class, 'user_target_earning_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}

<?php

namespace Modules\Targets\Entities;

use Illuminate\Database\Eloquent\Model;
use App\Models\User;

/**
 * One host's open lifetime diamond counter under the unit target system.
 *
 * NO PERIODS. This is the whole point of the unit system: there is no month,
 * no window and no close. Every diamond the host receives raises
 * counted_diamonds, and the only thing that ever puts it back to zero is a
 * switch of the app-wide target system.
 *
 * PER HOST, NOT PER (HOST, AGENCY) - and that is a decided trade, not an
 * oversight. A host who leaves agency A carrying 7000 of a 10000-diamond unit
 * completes it at agency B, and B is paid the whole agency share of a unit that
 * was mostly earned at A. Splitting the unit would mean paying for part of a
 * unit, which this system is defined not to do; keying the counter by agency
 * would LOSE the carry on every transfer, which breaks the rule the owner cares
 * about most. Decided: "7000 with the old agency, 3000 with the new
 * one - the unit completes and the new agent takes his share; the difference is
 * tiny."
 *
 * THE REMAINDER IS DERIVED, NOT STORED. counted_diamonds is everything counted
 * since the epoch opened and consumed_diamonds is the part of it already turned
 * into paid units, so the carry toward the next unit is the difference. A third
 * column holding it would be a second number for the same fact, and the day the
 * two disagree there is no way to tell which one the host was paid on.
 */
class UnitTargetCounter extends Model
{
    protected $table = 'unit_target_counters';

    protected $guarded = [];

    protected $casts = [
        'user_id' => 'integer',
        'epoch' => 'integer',
        'counted_diamonds' => 'integer',
        'consumed_diamonds' => 'integer',
        'units_paid' => 'integer',
        'next_sequence' => 'integer',
        'opened_at' => 'datetime',
    ];

    /** Diamonds carried toward the unit currently being worked on. */
    public function remainder(): int
    {
        return (int) $this->counted_diamonds - (int) $this->consumed_diamonds;
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}

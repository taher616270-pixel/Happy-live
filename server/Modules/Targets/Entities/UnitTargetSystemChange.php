<?php

namespace Modules\Targets\Entities;

use Illuminate\Database\Eloquent\Model;
use App\Models\Admin;

/**
 * One recorded flip of the app-wide target system.
 *
 * The setting row remembers only the current answer. Which system was live on
 * the day a host was paid decides which rules that payment was made under, so
 * every change is written here as well - by App\Services\Earnings\
 * UnitTargetSystem::switchTo(), in the same transaction as the setting.
 *
 * THERE IS NO MONTHLY-ONLY REQUIREMENT. This class used to refuse a switch TO
 * the unit system unless agency_target_period was already 'monthly' - the
 * rule is the opposite: a switch must never require moving that
 * setting, and the level system may run weekly through a switch to units and
 * back without ever being touched.
 *
 * WHAT THAT GUARD WAS ACTUALLY PROTECTING, AND WHERE IT LIVES NOW:
 *
 *   SETTLING THE OUTGOING TIERED WINDOW (tiered -> unit). SettleTargetSystem
 *   Switch::settleTieredWindows() closes the tiered window open at the
 *   instant of the flip, priced on whatever period it actually ran under.
 *   Reading the LIVE period there would be wrong the moment this guard is
 *   gone (by then agency_target_system already says 'unit'), so from_period
 *   below freezes the real answer at the one moment it is unambiguous -
 *   inside UnitTargetSystem::switchTo()'s own transaction, before the setting
 *   row is touched - and the settle job reads THAT, never AgencyTargetPeriod
 *   ::type() (see HostEarningsService's periodTypeOverride).
 *
 *   THE SUB-MONTHLY DOUBLE-COUNT (unit -> tiered). HostEarningsService::
 *   netDiamondsForWindow() used to skip its unit_target_diamond_offsets
 *   subtraction outright on anything but monthly, reasoning that the
 *   combination could never exist. It can now, and the subtraction itself
 *   turned out to need no such restriction at all - offsets are day-grained
 *   and a window's raw total is already bounded to the same [start, end], so
 *   subtracting is exactly as correct at any period length. Corrected there,
 *   not here.
 *
 * from_period is nullable and unbackfilled: every row written before this
 * migration recorded a switch this guard had already forced under monthly, so
 * a null here means exactly that - see AgencyTargetPeriod::boundsForMonth()'s
 * optional override.
 */
class UnitTargetSystemChange extends Model
{
    protected $table = 'unit_target_system_changes';

    protected $guarded = [];

    public function author()
    {
        return $this->belongsTo(Admin::class, 'changed_by');
    }

    /** The version that was pricing units when the switch was flipped. */
    public function policy()
    {
        return $this->belongsTo(UnitTargetPolicy::class, 'policy_id');
    }
}

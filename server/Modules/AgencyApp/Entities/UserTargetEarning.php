<?php

namespace Modules\AgencyApp\Entities;

use Illuminate\Database\Eloquent\Model;
use App\Models\User;

class UserTargetEarning extends Model
{

    protected $table = 'user_target_earnings';

    /** closed_by: the host left the agency; the window's diamonds were not consumed. */
    public const CLOSED_BY_AGENCY_CHANGE = 'agency_change';

    /** closed_by: the host moved to another agency; the next agency's row carries the window on (HostTransferCarry). Never reopened. */
    public const CLOSED_BY_TRANSFERRED = 'transferred';

    /** closed_by: ProcessTargetDiamonds took the tier out of the monthly counter. */
    public const CLOSED_BY_TARGET_CONSUMED = 'target_consumed';

    /**
     * closed_by: the app-wide target system was switched and this window was
     * settled under the rules it ran under (SettleTargetSystemSwitch, #154).
     *
     * IT CONSUMED NOTHING, which is what makes it reopenable. The window's
     * diamonds are still in the counter they were scored from, so if the switch
     * is reversed inside the same window the row must be REOPENED and credited
     * with the difference - opening a second row beside it makes
     * UserEarningsObserver::creating diff a fresh row against zero and pay the
     * whole window again (measured: host 70.00 -> 140.00 on a
     * tiered -> unit -> tiered round trip inside one month).
     */
    public const CLOSED_BY_SYSTEM_SWITCH = 'system_switch';

    /**
     * closed_by: an admin changed the tier ladder from the panel (fifth
     * adversarial review, 2026-09-23/24 - owner's final rule, third pass: an
     * edit takes effect IMMEDIATELY, never at the start of the next period).
     * "الفترة الحالية تتقفل وكل واحد ياخد نصيبه زي ما هو... ومن لحظة تفعيل
     * فترة جديدة، الحساب يبدأ من الصفر" - close what is running under the
     * ladder it ran under, then start fresh under the new one.
     *
     * PERMANENT. UNLIKE CLOSED_BY_SYSTEM_SWITCH, THIS ROW IS NEVER REOPENED
     * (HostEarningsService::reopenableClosedRow() does not treat this reason
     * as reopenable). The owner settled the "several edits, no new
     * diamonds" question with the DIAMOND COUNTER, not the row: "العدّاد
     * يرجع صفر" (the counter resets to zero) means
     * TargetController::resetTargetDiamondCounterForLadderChange() records a
     * TargetLadderDiamondOffset that zeroes what the ladder computation sees
     * of the host's counter, from this instant on - including diamonds that
     * never reached ANY tier (the owner's own example: 800 diamonds against
     * a 1000-diamond first tier loses that progress, by the rule itself, not
     * by accident). A second edit with no new diamonds then has nothing left
     * to price at all, so it simply never creates a new row - the row this
     * constant closes is the last word on this window, full stop.
     */
    public const CLOSED_BY_TARGET_LADDER_CHANGED = 'ladder_changed';

    /**
     * closed_by on an OPEN row: reopened after an agency change, or after a
     * target-system switch was reversed inside the same window (#154) - NOT
     * after a ladder change (reverted, fifth adversarial review, third pass,
     * 2026-09-24 - see CLOSED_BY_TARGET_LADDER_CHANGED's own docblock). Kept
     * for the rest of the window so its amounts never fall below what was
     * already paid (HostEarningsService::neverBelowWhatWasAlreadyPaid).
     */
    public const REOPENED_AFTER_AGENCY_CHANGE = 'reopened';

    protected $guarded = [];

    /**
     * The identity of the credit this save represents, for the BD ledger
     * (voice-room/meow-live-backend#154).
     *
     * NOT a column - a declared property, so Eloquent never tries to save it,
     * the same device UnitTargetPolicy::$validatedAt uses. UnitTargetLedger
     * sets it before writing a unit payout and UserEarningsObserver hands it to
     * BdAgencyHostEarningsService, which deduplicates on it exactly instead of
     * guessing from the amount - see storeSalaryLine(). It stays null on every
     * tiered write, and the old behaviour with it.
     */
    public ?string $bdEventKey = null;

    // earning_usd / agency_earning_usd / cut_amount / dB / app_profit are decimal(20,4)
    // in the schema and are deliberately left uncast, so they reach PHP as exact
    // decimal strings. A 'double' cast here used to re-introduce binary-float
    // drift on top of the fixed columns and silently defeated the bcmath scale-4
    // arithmetic in WalletHelper::addAllBalancesByDiffs(). Sibling model
    // AgencyTargetEarning casts the same columns the same way (i.e. not at all).
    protected $casts = [
        'extras' => 'json',
        'year' => 'integer',
        'month' => 'integer',
        // pending_earning_usd became DECIMAL(20,4) in 2026_09_28_100300 (was
        // DOUBLE) - PDO always returns DECIMAL columns as strings, and
        // without a cast that surfaces raw (e.g. "10.00000000000000") to
        // the admin panel and API.
        'pending_earning_usd' => 'float',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function agency()
    {
        return $this->belongsTo(Agency::class, 'user_agency_id');
    }

    public function target()
    {
        return app(\Modules\AgencyApp\Contracts\TargetLadder::class)->levelOf($this, 'target_id');
    }

    protected static function booted()
    {
        self::saved(function ($model) {
            if ($model->agency_id) {
                clearAgencyCache($model->agency_id);
            }
        });

        self::deleted(function ($model) {
            if ($model->agency_id) {
                clearAgencyCache($model->agency_id);
            }
        });
    }
}

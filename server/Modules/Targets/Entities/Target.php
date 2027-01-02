<?php

namespace Modules\Targets\Entities;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class Target extends Model
{

    protected $fillable = [
        'id',
        'generation_id',
        'level',
        'diamonds',
        'minuts',
        'days',
        'hours',
        'usd',
        'agency_share',
        'moment',
        'reel',
        'coin',
        'img',
        'app_profit_percentage',
        'db_percentage',
        'host_usd',
        'agency_usd',
        'bd_usd',
        'under_edit',
        'edit_id'
    ];

    protected static function boot()
    {
        parent::boot();

        self::saving(function ($model) {

            // The app share is a figure of the percentage model only: a row written with amounts
            // (no app share) keeps it at 0.
            if (($model->host_usd === null || $model->host_usd === '') && isset($model->usd) && isset($model->agency_share) && isset($model->db_percentage)) {
                $model->app_profit_percentage = 100 - (float) $model->usd - (float) $model->agency_share - (float) $model->db_percentage;
            }

            // THE AMOUNTS ARE WHAT IS STORED AND WHAT IS PAID
            // (TierAmounts is the only pricing path). A writer
            // that still speaks the percentage model - a fixture, an old
            // caller - has its percentages turned into dollars ONCE, here,
            // at the rate in force when the row is written, so the row that
            // lands carries the amounts and nothing downstream ever reads a
            // percentage again. A row that already carries host_usd is
            // taken as typed.
            // ... and only at a rate an admin actually set: with the 1.0 fallback live the row lands with no amounts
            // (it prices nothing - the critical log - until the ladder is re-entered), never with dollars frozen at 1.0.
            if (($model->host_usd === null || $model->host_usd === '') && $model->usd !== null && $model->diamonds !== null
                && \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::isTargetDiamondsPerUsdConfigured()) {
                $derive = fn ($percent) => sprintf('%.4F', \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::getTargetUsd((float) $model->diamonds, (float) ($percent ?? 0)));
                $model->host_usd = $derive($model->usd);
                $model->agency_usd = $derive($model->agency_share);
                $model->bd_usd = $derive($model->db_percentage);
            }
        });

        // The level number always follows the diamonds, ascending, inside ONE generation (fewest diamonds = level 1). It is renumbered after every save or delete with a query update (no model events, so no recursion), on the rows of this generation_id only: rows of older generations are locked by the trigger of 2026_09_23_030000. A generation is numbered once, when it is created (TargetGeneration::startNew), and never again after that.
        self::saved(function ($model) {
            static::resequenceLevels($model->generation_id);
        });

        self::deleted(function ($model) {
            static::resequenceLevels($model->generation_id);
        });
    }

    /**
     * Renumber `level` to match ascending diamond order, WITHIN ONE
     * GENERATION ONLY (lowest diamonds in that generation = level 1).
     *
     * $generationId null means "the legacy, ungenerationed rows" - the state
     * every install is in before 2026_09_23's backfill script runs - never
     * "every row regardless of generation": that would UPDATE rows a past
     * generation's insert-only guard already covers.
     *
     * Uses a query-builder update so it does not fire model events; a
     * re-entrancy guard is kept as a safety net.
     */
    public static function resequenceLevels($generationId = null): void
    {
        static $running = false;
        if ($running) {
            return;
        }
        $running = true;
        try {
            $query = static::query();
            $query = $generationId !== null
                ? $query->where('generation_id', $generationId)
                : $query->whereNull('generation_id');

            $rank = 1;
            foreach ($query->orderBy('diamonds')->orderBy('id')->get(['id', 'level']) as $t) {
                if ((int) $t->level !== $rank) {
                    static::where('id', $t->id)->update(['level' => $rank]);
                }
                $rank++;
            }
        } finally {
            $running = false;
        }
    }

    public function generation()
    {
        return $this->belongsTo(TargetGeneration::class, 'generation_id');
    }

    /**
     * The ladder in force at $at (default: now) - every `targets` row whose generation is the latest one with
     * effective_from <= $at.
     *
     * T IS THE ACCRUAL INSTANT, NOT THE READ INSTANT. It is the same instant the exchange rate and the
     * diamonds/hours/days weights are frozen at (HostEarningsService::resolveRateAndWeights): a read path that prices
     * a PAST window passes the instant of that window, never "now".
     *
     * Returns an EMPTY collection, never null, when no generation exists yet at or before $at. Every reader treats "no
     * target found" as "host below every tier".
     *
     * Ordered by diamonds ASCENDING, the ordering every whole-ladder reader assumes (AgencyService::allTargets, the
     * admin grid). A caller that wants the HIGHEST tier the host cleared (RegularTarget::getTarget()) reverses it
     * itself.
     */
    public static function currentLadder(?CarbonInterface $at = null): Collection
    {
        $generationId = TargetGeneration::inForceIdAt($at ?? Carbon::now());

        if ($generationId === null) {
            return new Collection();
        }

        return static::query()
            ->where('generation_id', $generationId)
            ->orderBy('diamonds')
            ->get();
    }

    /**
     * currentLadder()'s query-builder sibling, for a caller that needs to
     * keep filtering/ordering/limiting beyond what Collection's API offers
     * - Collection has no
     * orderBy(), so `Target::currentLadder()->where(...)->orderBy(...)
     * ->first()` is a fatal error, not a behavior change. Existing readers
     * that only needed where()/first()/last() (both of which Collection does
     * support) were already converted straight onto currentLadder() itself
     * (RegularTarget::getTarget()); this is for the readers that could not
     * be, without touching a single token of their own where/orderBy/first
     * condition - only WHERE THE QUERY STARTS moves to the current
     * generation, exactly as currentLadder() already does.
     *
     * Same "no generation yet" contract as currentLadder(): a query that can
     * never match a row (1 = 0), never a raw `generation_id = NULL`, which
     * would silently match legacy pre-backfill rows instead of nothing.
     */
    public static function currentLadderQuery(?CarbonInterface $at = null): Builder
    {
        $generationId = TargetGeneration::inForceIdAt($at ?? Carbon::now());

        $query = static::query();

        return $generationId === null
            ? $query->whereRaw('1 = 0')
            : $query->where('generation_id', $generationId);
    }

    /**
     * The pending edit staged against THIS tier row, if any.
     *
     * Was `hasOne(TargetEdit::class, 'id', 'edit_id')` - a pointer stored on
     * the row itself, set by TargetController when a tier's own `under_edit`/
     * `edit_id` columns could still be flipped in place. Under the insert-only
     * guard a tier row can never be written to again once it exists,
     * so nothing sets those columns any more; they are left in the schema,
     * unused, rather than dropped (a column something might still read is a
     * separate decision - see 2026_09_14_170000's own reasoning for the same
     * choice about `reel`/`moment`). The relation now matches by target_id,
     * which TargetEdit always carried and which staging a pending edit can
     * still write to without touching `targets` at all.
     */
    public function edit()
    {
        return $this->hasOne(TargetEdit::class, 'target_id', 'id')->where('status', 'pending');
    }

    public  function displayOldNewValue($old, $new, $prefix = '', $isPercentage = false)
    {
        if ($old == $new) {
            $formatted = $isPercentage ? "% {$old}" : "{$prefix}{$old}";
            return "<span style='font-weight:bold;'>{$formatted}</span>";
        }
    
        $oldFormatted = $isPercentage ? "% {$old}" : "{$prefix}{$old}";
        $newFormatted = $isPercentage ? "% {$new}" : "{$prefix}{$new}";
    
        // the panel's colour roles (no fixed colour anywhere) - up is success, down and the struck old value are danger
        $pc = \App\Support\PanelColors::resolved()['light'];
        $color = $new > $old ? $pc['success'] : $pc['danger'];
        $arrow = $new > $old ? '↑' : '↓';
        $arrowIcon =  '🔁';

        return "
            <div style='align-items:center;gap:5px;'>
                <span style='color:{$pc['danger']};text-decoration:line-through;'>{$oldFormatted}</span>
                <span style='display: block;font-size:1.2em;'>$arrowIcon</span>
                <strong style='color:{$color};'>{$newFormatted} {$arrow}</strong>
            </div>
        ";
    }
    
}

<?php

namespace Modules\Targets\Entities;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use App\Models\Admin;

/**
 * One version of the unit target's policy.
 *
 * A UNIT is a fixed number of diamonds a host receives from any source. A
 * version that carries amounts (unit_amount for the host, agency_amount and
 * bd_amount) prices units with them; its percentages are kept for reading. A
 * version with no amounts prices no unit, and the unit system cannot be switched
 * on while it is in force.
 *
 * INSERT-ONLY. A version that has priced a unit is a historical fact, so an
 * UPDATE or a DELETE throws. An edit is a new row with a new effective_from, and
 * each unit is priced by the version in force when it completed, so an edit
 * never alters a past period. The payout row stores the id of the version that
 * priced it rather than re-deriving it at read time.
 */
class UnitTargetPolicy extends Model
{
    protected $table = 'unit_target_policies';

    protected $guarded = [];

    /**
     * The DECIMAL columns are left uncast so they reach PHP as exact strings for
     * the bcmath arithmetic the wallet pays with; a 'double' cast adds float drift.
     */
    protected $casts = [
        'unit_diamonds' => 'integer',
        'effective_from' => 'datetime',
    ];

    public const MAX_PERCENT = 100;

    /** unit_amount is decimal(20,4); agency_percent / bd_percent are decimal(5,2). */
    public const AMOUNT_SCALE = 4;

    public const PERCENT_SCALE = 2;

    /**
     * The largest unit_diamonds accepted: the column is BIGINT UNSIGNED, but every
     * reader counts diamonds in a PHP int, so the ceiling is PHP_INT_MAX. It is a
     * string because a larger value cast to int saturates and compares equal.
     */
    public const MAX_UNIT_DIAMONDS = '9223372036854775807';

    /**
     * The largest value decimal(20,4) holds; above it MySQL raises 1264. The
     * percentages are capped at MAX_PERCENT, well inside decimal(5,2).
     */
    public const MAX_UNIT_AMOUNT = '9999999999999999.9999';

    /**
     * How far the rate a unit pays may move from the version it supersedes, in
     * either direction, before the form asks the operator to confirm it.
     */
    public const SHARP_CHANGE_FACTOR = 5;

    /**
     * Whether the new version moves the rate (dollars per diamond, not the
     * amount alone) more than SHARP_CHANGE_FACTOR away from $previous. A smaller
     * unit at the same amount is a rise too, and it re-measures every carried
     * remainder the moment it takes effect. A first version is never sharp.
     *
     * @param mixed $unitAmount   the new version's host dollars per unit, as
     *        hostDollarsPerUnit() resolves them
     * @param mixed $unitDiamonds the new version's diamonds per unit
     */
    public static function isSharpRateChange($unitAmount, $unitDiamonds, ?self $previous, ?float $rateForPrevious = null): bool
    {
        if (! $previous || ! is_numeric($unitAmount) || ! is_numeric($unitDiamonds)) {
            return false;
        }

        $oldAmount = (float) self::hostDollarsPerUnit($previous->getAttributes(), $rateForPrevious ?? 0.0);
        $oldDiamonds = (float) $previous->unit_diamonds;
        $newDiamonds = (float) $unitDiamonds;

        if ($oldAmount <= 0 || $oldDiamonds <= 0 || $newDiamonds <= 0) {
            return false;
        }

        // Float only here: a ratio compared against a factor, never a figure paid.
        $new = (float) $unitAmount / $newDiamonds;
        $old = $oldAmount / $oldDiamonds;

        return $new > $old * self::SHARP_CHANGE_FACTOR || $new < $old / self::SHARP_CHANGE_FACTOR;
    }

    /**
     * The host's dollars for one unit, whichever shape $attributes is.
     *
     * host_percent set: host_percent% of unit_diamonds / $rate, the conversion
     * the tiered engine uses; $rate <= 0 answers 0 instead of dividing by it.
     * host_percent null: unit_amount is the dollar figure, with no rate involved.
     */
    public static function hostDollarsPerUnit(array $attributes, float $rate): string
    {
        $hostPercent = $attributes['host_percent'] ?? null;

        if ($hostPercent === null || $hostPercent === '') {
            return (string) ($attributes['unit_amount'] ?? '0');
        }

        if ($rate <= 0) {
            return '0';
        }

        $baseUsd = bcdiv((string) ($attributes['unit_diamonds'] ?? 0), (string) $rate, self::AMOUNT_SCALE + 4);

        return bcdiv(bcmul($baseUsd, (string) $hostPercent, self::AMOUNT_SCALE + 4), '100', self::AMOUNT_SCALE);
    }

    /**
     * The instant this row was validated against, for the retroactivity check.
     * A property, not a column: a writer resolves now once, validates against it
     * and hands it to the row, so "start now" is not judged by a second clock. A
     * writer that leaves it null is checked against a fresh now().
     */
    public ?CarbonInterface $validatedAt = null;

    /**
     * The version pricing units at $at (default: now), or null when there is
     * none yet: the latest effective_from at or before it, ties to the later row.
     */
    public static function inForceAt(?CarbonInterface $at = null): ?self
    {
        return static::query()
            ->where('effective_from', '<=', $at ?? Carbon::now())
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * The newest row, in force or not: the version an operator is about to
     * replace. Not latest(), which Eloquent forwards to the query builder.
     */
    public static function newest(): ?self
    {
        return static::query()->orderByDesc('effective_from')->orderByDesc('id')->first();
    }

    /**
     * Null when $attributes are a legal version, otherwise why they are not.
     * Public so the panel can answer with a form error before the insert, instead
     * of the exception booted() throws.
     *
     * host_percent set: host/agency/bd percent of the unit's value, app_percent
     * the remainder (as Target::boot() derives app_profit_percentage).
     * host_percent null: unit_amount is the host's dollars, and the agency and
     * the BD get either agency_amount/bd_amount or a percent of unit_amount.
     *
     * @param CarbonInterface|null $now the instant "not in the past" is judged
     *        against; the caller passes the one it resolved effective_from with.
     */
    public static function rejectionReason(array $attributes, ?CarbonInterface $now = null): ?string
    {
        // To the second on both sides: effective_from is a DATETIME.
        $now = ($now ?? Carbon::now())->copy()->startOfSecond();

        $unitDiamonds = $attributes['unit_diamonds'] ?? null;

        // Digits only: '0.4' would be stored as 0 in a BIGINT and '1e3' depends
        // on who casts it. Surrounding whitespace is trimmed, not refused.
        if (! is_int($unitDiamonds) && ! (is_string($unitDiamonds) && preg_match('/^\d+$/', trim($unitDiamonds)))) {
            return __('unit_target_unit_diamonds_must_be_a_whole_number');
        }

        $unitDiamonds = trim((string) $unitDiamonds);

        if (bccomp($unitDiamonds, '0') <= 0) {
            return __('unit_target_unit_diamonds_must_be_positive');
        }

        // Compared as a decimal string; see MAX_UNIT_DIAMONDS.
        if (bccomp($unitDiamonds, self::MAX_UNIT_DIAMONDS) > 0) {
            return __('unit_target_unit_diamonds_too_large', ['max' => self::MAX_UNIT_DIAMONDS]);
        }

        $hostPercent = $attributes['host_percent'] ?? null;
        $isNewShape = $hostPercent !== null && $hostPercent !== '';

        if ($isNewShape) {
            $shares = [];

            foreach (['host_percent', 'agency_percent', 'bd_percent'] as $column) {
                $percent = $attributes[$column] ?? null;

                if ($reason = self::decimalRejection(
                    $percent,
                    self::PERCENT_SCALE,
                    'unit_target_percent_out_of_range',
                    'unit_target_percent_scale'
                )) {
                    return $reason;
                }

                if (bccomp(trim((string) $percent), (string) self::MAX_PERCENT, self::PERCENT_SCALE) > 0) {
                    return __('unit_target_percent_out_of_range');
                }

                $shares[$column] = self::normalizeDecimal($percent);
            }

            // Zero is legal for the agency and the BD, never for the host, whose
            // share is the unit's price.
            if (bccomp($shares['host_percent'], '0', self::PERCENT_SCALE) <= 0) {
                return __('unit_target_host_percent_must_be_positive');
            }

            // app_percent is the remainder, never an input, so the four shares
            // sum to 100; a negative remainder is refused.
            $appPercent = bcsub('100', bcadd(bcadd($shares['host_percent'], $shares['agency_percent'], self::PERCENT_SCALE), $shares['bd_percent'], self::PERCENT_SCALE), self::PERCENT_SCALE);

            if (bccomp($appPercent, '0', self::PERCENT_SCALE) < 0) {
                return __('unit_target_shares_exceed_100');
            }
        } else {
            $unitAmount = $attributes['unit_amount'] ?? null;

            if ($reason = self::decimalRejection(
                $unitAmount,
                self::AMOUNT_SCALE,
                'unit_target_unit_amount_must_be_positive',
                'unit_target_unit_amount_scale'
            )) {
                return $reason;
            }

            if (bccomp(trim((string) $unitAmount), '0', self::AMOUNT_SCALE) <= 0) {
                return __('unit_target_unit_amount_must_be_positive');
            }

            if (bccomp(trim((string) $unitAmount), self::MAX_UNIT_AMOUNT, self::AMOUNT_SCALE) > 0) {
                return __('unit_target_unit_amount_too_large', ['max' => self::MAX_UNIT_AMOUNT]);
            }

            if (self::carriesAmounts($attributes)) {
                // The amounts shape: every unit pays the host unit_amount, the
                // agency agency_amount and the BD bd_amount, in dollars. Zero is
                // legal for the agency and the BD, never for the host.
                foreach (['agency_amount', 'bd_amount'] as $column) {
                    $amount = $attributes[$column] ?? '0';

                    if ($reason = self::decimalRejection(
                        $amount,
                        self::AMOUNT_SCALE,
                        'unit_target_amount_must_be_a_number',
                        'unit_target_unit_amount_scale'
                    )) {
                        return $reason;
                    }

                    if (bccomp(trim((string) $amount), '0', self::AMOUNT_SCALE) < 0) {
                        return __('unit_target_amount_must_be_a_number');
                    }

                    if (bccomp(trim((string) $amount), self::MAX_UNIT_AMOUNT, self::AMOUNT_SCALE) > 0) {
                        return __('unit_target_unit_amount_too_large', ['max' => self::MAX_UNIT_AMOUNT]);
                    }
                }
            } else {
                foreach (['agency_percent', 'bd_percent'] as $column) {
                    $percent = $attributes[$column] ?? null;

                    if ($reason = self::decimalRejection(
                        $percent,
                        self::PERCENT_SCALE,
                        'unit_target_percent_out_of_range',
                        'unit_target_percent_scale'
                    )) {
                        return $reason;
                    }

                    if (bccomp(trim((string) $percent), (string) self::MAX_PERCENT, self::PERCENT_SCALE) > 0) {
                        return __('unit_target_percent_out_of_range');
                    }
                }
            }
        }

        $effectiveFrom = $attributes['effective_from'] ?? null;

        if (empty($effectiveFrom)) {
            return __('unit_target_effective_from_is_required');
        }

        try {
            $effectiveFrom = $effectiveFrom instanceof CarbonInterface
                ? $effectiveFrom
                : Carbon::parse($effectiveFrom);
        } catch (\Throwable) {
            return __('unit_target_effective_from_is_required');
        }

        if ($effectiveFrom->copy()->startOfSecond()->lt($now)) {
            return __('unit_target_effective_from_is_retroactive');
        }

        return null;
    }

    /**
     * The percent-shaped attributes of this unsaved version, turned into
     * unit_amount (host), agency_amount and bd_amount; the percents stay as
     * history. host_percent null: the percents are of unit_amount. host_percent
     * set: each party's percent of the unit's diamond value at the live rate.
     */
    public function deriveAmountsFromPercents(): void
    {
        // Only at a rate an admin set: without one the version carries no
        // amounts, prices no unit and cannot be switched to.
        if (! \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::isTargetDiamondsPerUsdConfigured()) {
            return;
        }

        $attributes = $this->getAttributes();
        $rate = (float) \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::getTargetDiamondsPerUsd();
        $host = self::hostDollarsPerUnit($attributes, $rate);
        $hostPercent = $attributes['host_percent'] ?? null;
        // A percent that is not a number derives as 0; rejectionReason() has
        // already refused it where it matters.
        $pct = fn ($v) => is_numeric($v = trim((string) ($v ?? ''))) ? $v : '0';
        $attributes['agency_percent'] = $pct($attributes['agency_percent'] ?? null);
        $attributes['bd_percent'] = $pct($attributes['bd_percent'] ?? null);
        $host = trim((string) $host);
        $host = is_numeric($host) ? $host : '0';

        if ($hostPercent !== null && $hostPercent !== '') {
            $baseUsd = $rate > 0 ? bcdiv((string) ($attributes['unit_diamonds'] ?? 0), (string) $rate, self::AMOUNT_SCALE + 4) : '0';
            $agency = bcdiv(bcmul($baseUsd, (string) ($attributes['agency_percent'] ?? 0), self::AMOUNT_SCALE + 4), '100', self::AMOUNT_SCALE);
            $bd = bcdiv(bcmul($baseUsd, (string) ($attributes['bd_percent'] ?? 0), self::AMOUNT_SCALE + 4), '100', self::AMOUNT_SCALE);
        } else {
            $agency = bcdiv(bcmul($host, (string) ($attributes['agency_percent'] ?? 0), self::AMOUNT_SCALE + 2), '100', self::AMOUNT_SCALE);
            $bd = bcdiv(bcmul($host, (string) ($attributes['bd_percent'] ?? 0), self::AMOUNT_SCALE + 2), '100', self::AMOUNT_SCALE);
        }

        $this->setAttribute('unit_amount', bcadd($host, '0', self::AMOUNT_SCALE));
        $this->setAttribute('agency_amount', $agency);
        $this->setAttribute('bd_amount', $bd);
    }

    /** The amounts shape: agency_amount present (bd_amount defaults to 0). */
    public static function carriesAmounts(array $attributes): bool
    {
        $agency = $attributes['agency_amount'] ?? null;

        return $agency !== null && $agency !== '';
    }

    /** Whether this version prices units: only the amounts shape does. */
    public function pricesUnits(): bool
    {
        return self::carriesAmounts($this->getAttributes());
    }

    /**
     * Null when $value is a non-negative decimal the column holds without
     * rounding, otherwise the message to answer with. Only significant decimals
     * count ('1.00000' fits a scale of 4), and anything that is not an int or a
     * string is stringified first, so a float like 4.0E-5 is refused.
     */
    private static function decimalRejection($value, int $scale, string $shapeMessage, string $scaleMessage): ?string
    {
        $value = self::normalizeDecimal($value);

        if (! preg_match('/^\d+(\.\d+)?$/', $value)) {
            return __($shapeMessage);
        }

        if (preg_match('/^\d+\.(\d+)$/', $value, $decimals) && strlen(rtrim($decimals[1], '0')) > $scale) {
            return __($scaleMessage, ['scale' => $scale]);
        }

        return null;
    }

    /**
     * The exact string a validated value is stored as. booted() writes it back
     * before the insert, so the string checked is the string written (trim()
     * also strips a NUL that MySQL would refuse).
     */
    private static function normalizeDecimal($value): string
    {
        return is_int($value) ? (string) $value : (is_string($value) ? trim($value) : (string) $value);
    }

    protected static function booted(): void
    {
        static::creating(function (self $policy) {
            $reason = self::rejectionReason($policy->getAttributes(), $policy->validatedAt);

            if ($reason !== null) {
                throw new \DomainException($reason);
            }

            // A percent-shaped version has its percents turned into amounts once,
            // here, so the stored row prices units (TierAmounts does the same on
            // the tiered side). Then what was validated is written back.
            if (! self::carriesAmounts($policy->getAttributes())) {
                $policy->deriveAmountsFromPercents();
            }

            $amountsShape = self::carriesAmounts($policy->getAttributes());

            foreach (['unit_diamonds', 'agency_percent', 'bd_percent'] as $column) {
                $raw = $policy->getAttributes()[$column] ?? null;
                // The percent columns are NOT NULL history on an amounts-shaped version: 0, never read for pricing.
                if ($amountsShape && $column !== 'unit_diamonds' && ($raw === null || $raw === '')) {
                    $raw = '0';
                }
                $policy->setAttribute($column, self::normalizeDecimal($raw));
            }

            if ($amountsShape) {
                $policy->setAttribute('agency_amount', self::normalizeDecimal($policy->getAttributes()['agency_amount']));
                $policy->setAttribute('bd_amount', self::normalizeDecimal($policy->getAttributes()['bd_amount'] ?? '0'));
            }

            $rawHostPercent = $policy->getAttributes()['host_percent'] ?? null;
            $isNewShape = $rawHostPercent !== null && $rawHostPercent !== '';

            // unit_amount and host_percent stay NULL when absent: a NULL
            // host_percent is what hostDollarsPerUnit() reads unit_amount by.
            if ($isNewShape) {
                $policy->setAttribute('host_percent', self::normalizeDecimal($rawHostPercent));

                // The remainder rejectionReason() already checked is not negative.
                $policy->setAttribute('app_percent', bcsub(
                    '100',
                    bcadd(bcadd($policy->host_percent, $policy->agency_percent, self::PERCENT_SCALE), $policy->bd_percent, self::PERCENT_SCALE),
                    self::PERCENT_SCALE
                ));
            } elseif (($policy->getAttributes()['unit_amount'] ?? null) !== null) {
                $policy->setAttribute('unit_amount', self::normalizeDecimal($policy->getAttributes()['unit_amount']));
            }
        });

        static::updating(function () {
            throw new \DomainException(
                'A unit target policy version is a historical fact: it priced the units completed while it '
                . 'was in force. Save a new version with a new effective_from instead.'
            );
        });

        static::deleting(function () {
            throw new \DomainException(
                'A unit target policy version cannot be deleted: it is the only record of what the units '
                . 'completed while it was in force were paid at.'
            );
        });
    }

    public function author()
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }
}

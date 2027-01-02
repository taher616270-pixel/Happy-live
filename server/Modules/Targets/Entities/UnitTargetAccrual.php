<?php

namespace Modules\Targets\Entities;

use Illuminate\Database\Eloquent\Model;

/**
 * The receipt of one accrual (or one reversal) of diamonds against a host's
 * unit counter.
 *
 * IT EXISTS FOR EXACTLY ONE REASON: a queued job can be delivered twice. The
 * unique index on the sequence of unit_target_payouts stops two writers paying
 * the same unit ORDINAL and is powerless against a replay, which is simply
 * handed the next ordinal. The key here is minted once at dispatch and travels
 * in the job payload, so the second delivery finds its own receipt and does
 * nothing.
 */
class UnitTargetAccrual extends Model
{
    protected $table = 'unit_target_accruals';

    /** Written once and never touched again; there is nothing to update. */
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = [
        'user_id' => 'integer',
        'epoch' => 'integer',
        'diamonds' => 'integer',
        'created_at' => 'datetime',
    ];

    /**
     * The 16 bytes this table stores for a delivery key.
     *
     * THE ONE DEFINITION. The 2026_09_18_130000 migration backfills with
     * UNHEX(LEFT(SHA2(key, 256), 32)), which is this, computed by the server;
     * if the two ever disagree every receipt written before that migration
     * stops matching its own job.
     *
     * Sixteen bytes rather than the key itself because this is the only table
     * in an earlier change that grows with gifts received - see the migration for the
     * measured size.
     */
    public static function digestFor(string $accrualKey): string
    {
        return substr(hash('sha256', $accrualKey, true), 0, 16);
    }
}

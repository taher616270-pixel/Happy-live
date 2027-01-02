<?php

namespace Modules\Targets\Entities;

use Illuminate\Database\Eloquent\Model;

/**
 * A host's place in the settlement of one switch of the target system - see
 * the 2026_11_11_100000 migration.
 */
class TargetSystemSwitchHost extends Model
{
    protected $table = 'f_targets__switch_hosts';

    protected $guarded = [];

    public const TO_UNIT = 'to_unit';

    public const TO_TIERED = 'to_tiered';

    public const PENDING = 'pending';

    public const DONE = 'done';

    public const FAILED = 'failed';

    public const SUPERSEDED = 'superseded';

    /** How many times a failed host is retried by the settlement before it is left to the unsettled-hosts review. */
    public const MAX_ATTEMPTS = 3;

    protected $casts = [
        'change_id' => 'integer',
        'user_id' => 'integer',
        'agency_id' => 'integer',
        'earning_row_id' => 'integer',
        'policy_id' => 'integer',
        'carry_diamonds' => 'integer',
        'net_seen' => 'integer',
        'raw_total_seen' => 'integer',
        'net_previous_pass' => 'integer',
        'attempts' => 'integer',
        'reconcile_passes' => 'integer',
        'settled_at' => 'datetime',
    ];

    public function change()
    {
        return $this->belongsTo(UnitTargetSystemChange::class, 'change_id');
    }

    /** Whether the settlement should still try this host. */
    public function isWorkable(): bool
    {
        return $this->state === self::PENDING
            || ($this->state === self::FAILED && $this->attempts < self::MAX_ATTEMPTS);
    }
}

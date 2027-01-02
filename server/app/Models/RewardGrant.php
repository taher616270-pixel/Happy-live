<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row of the reward engine's ledger (`reward_grants`): a prize actually
 * given to a user, written by App\Rewards\RewardLedger. Read-only in the
 * panel (the user rewards history screen); nothing here writes it.
 */
class RewardGrant extends Model
{
    protected $table = 'reward_grants';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'payload' => 'array',
        'granted_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}

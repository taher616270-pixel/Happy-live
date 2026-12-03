<?php

declare(strict_types=1);

namespace Modules\Live\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One admin of one stream. permissions NULL = every power (the default), a list = exactly those keys.
 *
 * @property int $stream_id
 * @property int $user_id
 * @property array<int, string>|null $permissions
 */
class LiveStreamAdmin extends Model
{
    protected $table = 'f_live__stream_admins';

    protected $guarded = [];

    protected $casts = [
        'permissions' => 'array',
        'assigned_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}

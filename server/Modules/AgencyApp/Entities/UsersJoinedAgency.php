<?php

namespace Modules\AgencyApp\Entities;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Models\User;
use App\Models\Admin;

class UsersJoinedAgency extends Model
{
    use HasFactory;

    /**
     * How the member entered the agency. Written since the table existed and
     * read by nothing until 2026-09-01 -- the value was correct, it just had no
     * consumer. Surfaced now on the join/leave log so the history says whether
     * someone was the owner or a host at the time, instead of leaving the
     * reader to guess it from who owns the agency today.
     *
     * Older rows written before the constants existed carry the same two
     * values; nothing was backfilled because nothing needed to be. A row with
     * neither value is displayed as unknown rather than guessed at.
     */
    public const JOINED_AS_OWNER = 1;

    public const JOINED_AS_MEMBER = 2;

    public function joinedAsLabel(): string
    {
        return match ((int) $this->type) {
            self::JOINED_AS_OWNER  => __('Joined as owner'),
            self::JOINED_AS_MEMBER => __('Joined as member'),
            default                => __('Unknown'),
        };
    }

    protected $guarded = [];

    public function agency()
    {
        return $this->belongsTo(Agency::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function kickedByAdmin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'kicked_by_admin');
    }

    public function kickedByApp(): BelongsTo
    {
        return $this->belongsTo(User::class, 'kicked_by_app');
    }
}

<?php

namespace Modules\Profile\Social\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** sender_id asked receiver_id to be friends. One row per ordered pair; asking again after a decline or a cancel reuses it. */
class FriendRequest extends Model
{
    public const PENDING = 0;

    public const ACCEPTED = 1;

    public const DECLINED = 2;

    public const CANCELLED = 3;

    protected $table = 'f_profile__friend_requests';

    protected $guarded = [];

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'receiver_id');
    }
}

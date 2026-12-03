<?php

namespace Modules\Gifts\Entities;

use Illuminate\Database\Eloquent\Model;
use App\Models\User;

/**
 * One row per receiver of a gift sent. The relations to a place, an agency or a CP couple are the other features' to add (the place, the
 * agency and the CP provider each register theirs on this model); a server without them answers null for them.
 */
class GiftLog extends Model
{
    protected $table = 'gift_logs';

    protected $guarded = [];

    public function gift()
    {
        return $this->belongsTo(Gift::class, 'giftId', 'id');
    }

    public function sender()
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function receiver()
    {
        return $this->belongsTo(User::class, 'receiver_id');
    }
}

<?php

namespace Modules\Invitation\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class UserEarnInvitation extends Model
{
    protected $fillable = ['id', 'parent_id', 'user_id', 'user_charge', 'parent_percentage',
                            'source_type',
                            'amount',
                            'charge_id',
                            'is_claimed',
                            'claimed_at',
                        ];

    public function user()
    {
        return $this->belongsTo(User::class)->with('profile:id,user_id,avatar as image');
    }
}

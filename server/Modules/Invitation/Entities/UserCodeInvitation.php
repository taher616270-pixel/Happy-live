<?php

namespace Modules\Invitation\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class UserCodeInvitation extends Model
{
    protected $fillable = ['id', 'user_id', 'invited_id', 'invited_charge', 'user_percentage'];

    public function invited()
    {
        return $this->belongsTo(User::class, 'invited_id')->with('profile:id,user_id,avatar as image');
    }
}

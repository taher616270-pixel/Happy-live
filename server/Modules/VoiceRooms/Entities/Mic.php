<?php

namespace Modules\VoiceRooms\Entities;

use Illuminate\Database\Eloquent\Model;
use App\Models\User;

class Mic extends Model
{

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}

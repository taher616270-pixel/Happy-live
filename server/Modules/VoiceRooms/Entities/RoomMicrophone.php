<?php

namespace Modules\VoiceRooms\Entities;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\User;

class RoomMicrophone extends Model
{
    use HasFactory;

    protected $fillable = ['room_id', 'user_id', 'position', 'status'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

}

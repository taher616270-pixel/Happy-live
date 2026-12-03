<?php

namespace Modules\VoiceRooms\Entities;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\User;

class RoomTopUser extends Model
{
    use HasFactory;

    public $timestamps = true;

    protected $table = 'room_top_users';

    protected $guarded = [];

    public function user()
    {
        return $this->hasOne(User::class, 'id', 'user_id');
    }
}

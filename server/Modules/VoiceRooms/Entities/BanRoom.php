<?php

namespace Modules\VoiceRooms\Entities;

use Illuminate\Database\Eloquent\Model;
use App\Models\Admin;

class BanRoom extends Model
{

    protected $table = 'bans_rooms';

    protected $guarded = [];

    public function room()
    {
        return $this->hasOne(Room::class, 'id', 'room_id');
    }

    public function staff()
    {
        return $this->belongsTo(Admin::class, 'staff_id');
    }
}

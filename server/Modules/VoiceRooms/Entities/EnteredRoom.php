<?php

namespace Modules\VoiceRooms\Entities;

use Illuminate\Database\Eloquent\Model;

class EnteredRoom extends Model
{

    protected $table = 'entered_rooms';

    protected $guarded = [];

    public function room()
    {
        return $this->belongsTo(Room::class, 'rid', 'id');
    }
}

<?php

namespace Modules\VoiceRooms\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class RoomReport extends Model
{
    /** the kinds a report can have; the app sends the key, the words come from the language files */
    public const TYPES = ['functional_problem', 'suggestion', 'recharge', 'other'];

    protected $table = 'f_voice_rooms__reports';

    protected $fillable = ['reporter_id', 'reported_user_id', 'room_id', 'type', 'details', 'image'];

    public function reporter()
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function reportedUser()
    {
        return $this->belongsTo(User::class, 'reported_user_id');
    }

    public function room()
    {
        return $this->belongsTo(Room::class, 'room_id');
    }
}

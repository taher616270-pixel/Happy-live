<?php

namespace Modules\VoiceRooms\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** One reward a room owner was given for an interval of room levels: the row that says the interval is taken by him. */
class RoomLevelRewardWinner extends Model
{
    protected $table = 'f_voice_rooms__level_winners';

    protected $guarded = [];

    public function interval()
    {
        return $this->belongsTo(RoomLevelRewardInterval::class, 'interval_id');
    }

    public function reward()
    {
        return $this->belongsTo(RoomLevelReward::class, 'reward_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}

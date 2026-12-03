<?php

namespace Modules\Levels\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class WinnerLevelInterval extends Model
{

    protected $guarded = [];

    public function levelInterval()
    {
        return $this->belongsTo(LevelInterval::class, 'level_interval_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

   

    public function rewardLevelInterval()
    {
        return $this->belongsTo(RewardLevelInterval::class, 'reward_level_interval_id');
    }
}

<?php

namespace Modules\Levels\Entities;

use Illuminate\Database\Eloquent\Model;

class LevelInterval extends Model
{

    protected $guarded = [];

    public function rewards()
    {
        return $this->hasMany(RewardLevelInterval::class, 'level_interval_id');
    }
}

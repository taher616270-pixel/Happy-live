<?php

namespace Modules\VoiceRooms\Entities;

use Illuminate\Database\Eloquent\Model;

/** An interval of room levels (min..max) whose rewards the owner of a room wins once, when his room reaches a level in it. */
class RoomLevelRewardInterval extends Model
{
    protected $table = 'f_voice_rooms__level_intervals';

    protected $guarded = [];

    public function rewards()
    {
        return $this->hasMany(RoomLevelReward::class, 'interval_id');
    }

    /** the interval that covers a level: the narrowest of them, the oldest of equals, as the levels pick it */
    public static function covering(int $level): ?self
    {
        return static::query()->where('min', '<=', $level)->where('max', '>=', $level)
            ->orderByRaw('(max - min)')->orderBy('id')
            ->first();
    }
}

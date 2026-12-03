<?php

namespace Modules\VoiceRooms\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class LiveTime extends Model
{

    protected $table = 'live_times';

    protected $guarded = [];

    /**
     * A mic session ends when its timer gets an end_time, whoever closes it (leaving by hand, a kick, leaving the room, a dropped
     * connection; every writer saves this model): raise base.user_activity once for it with the seconds it lasted, keyed by this row
     * (`live_time:<id>`), so a retry or a second close counts nothing more. Only a CLOSE counts: a row CREATED already closed
     * is not a session (POST rooms/liveTime builds one out of a number the caller sends, which no server clock saw), and both ends of
     * a real session are the server's time(). Zero or negative time raises nothing.
     */
    protected static function booted(): void
    {
        static::updated(function (LiveTime $timer) {
            if ($timer->wasChanged('end_time') && $timer->getOriginal('end_time') === null) {
                $timer->raiseMicSession();
            }
        });
    }

    public function raiseMicSession(): void
    {
        $seconds = (int) $this->end_time - (int) $this->start_time;
        if ($seconds > 0 && (int) $this->uid > 0) {
            \App\Events\Users\UserActivity::dispatchAfterCommit((int) $this->uid, 'up_mic', null, $seconds, null, 'live_time:' . $this->id);
        }
    }

    public function room()
    {
        return $this->belongsTo(Room::class, 'uid', 'id');
    }
    public function user()
    {
        return $this->belongsTo(User::class, 'uid', 'id');
    }
}

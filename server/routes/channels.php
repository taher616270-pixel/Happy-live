<?php

use App\Services\RealtimeGate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast Channels
|--------------------------------------------------------------------------
|
| The base has two private channels, both the user's own (private-user.{id}, private-status-user.{id}), for the features that need real time. A user is
| authorized only to his own channel, and a banned user to none, so a reconnect after a ban is refused. The public ticker needs
| no authorization. The base itself needs no realtime server: a ban reaches the app as an FCM data message and the panel bell is
| Firebase Web Push.
|
*/

Broadcast::channel('user.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id && ! RealtimeGate::banned((int) $user->id);
});

// the user's own status flags (the UserStatus event): his alone, and not while banned
Broadcast::channel('status-user.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id && ! RealtimeGate::banned((int) $user->id);
});

// The Agora voice layer's room channel (private-room.<id>): chat lines, room
// data frames and moderation notices for one room. A signed-in user joins
// unless a kick/ban stands on him in that room — the same refusal the UTD
// engine gave his token. No wider than the room itself.
Broadcast::channel('room.{id}', function ($user, $id) {
    if (RealtimeGate::banned((int) $user->id)) {
        return false;
    }
    if (!Schema::hasTable('room_blacklist')) {
        return true;
    }

    return !DB::table('room_blacklist')
        ->where('room_id', (int) $id)
        ->where('user_id', (int) $user->id)
        ->where('is_active', true)
        ->where(function ($q) {
            $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
        })
        ->exists();
});

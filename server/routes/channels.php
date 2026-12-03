<?php

use App\Services\RealtimeGate;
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

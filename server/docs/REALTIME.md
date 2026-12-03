# Realtime and notifications for a feature

This page is for a developer who has never seen this project. It tells you how a feature talks to a running app: which channel to use, how to send, how to listen, and what happens when the server has no Pusher keys.

## The two ways, and when to use which

| You want to | Use | Why |
|---|---|---|
| Tell one specific person something (a message, a gift received, a ban, a reminder) | **Firebase** push through `Notifier::send(...)` | It reaches the person even when the app is closed, and it leaves a row in the notifications tab |
| Tell the people who are looking at an open screen that something just changed (a counter ticking, a new item in a live list, a status flag) | **Pusher** (`Ticker`, `UserStatus`, your own channel) | It is a socket: fast and repeated, but only reaches an app that is open and connected |

A short test: if the person may not have the app open, it is a notification (Firebase). If it is an event that repeats while a screen is open, it is realtime (Pusher). Do not use Pusher as the only way to tell someone something important.

The base itself works with no Pusher at all (its bell and ban notices go through Firebase). Pusher is only for features that need live updates. When the server has no Pusher keys, everything below is a quiet no-op (see the last section), so your feature never checks and never throws.

## 1. A notification to a person (Firebase)

```php
use App\Services\Notifications\Notifier;

// $user may be a User, an id, or a list of them
Notifier::send('gift_received', $user, ['sender' => $sender->name, 'gift' => $gift->name]);
```

The text, the on/off switch and the channels (push, notifications tab, dialog) come from the `notification_templates` row of the event name; add your event to your module's notification catalogue so it has a default text. `{sender}` and `{gift}` in the text are filled in the recipient's own language. A user who switched that type off is skipped for you. See the docblock of `app/Services/Notifications/Notifier.php`.

A notice that repeats (a profile visit: the same person comes back at 11 after coming at 6) should not pile rows up in the notifications tab. Say which earlier row it replaces:

```php
Notifier::send('my_feature.visit', $owner, ['sender' => $visitor->name], [
    'fromUserId' => $visitor->id,
    'replace' => ['since' => now()->startOfDay()],   // a DateTimeInterface, a date string or a unix time
]);
```

If `$owner` already has a row of this event from `fromUserId` written at or after `since`, that row is updated (new text, dated now, unread again) instead of a second row being added, and the push carries its id. The step is atomic per recipient: two sends of the same moment leave one row. The phone alert is sent every time. The realtime counter event (`UnreadCounterIndividual`, `type` `official-messages`) of an update carries `updated: true` and `official_message_id`; its `counter` is 1 when the row had been read (it counts as unread again) and 0 when it was unread already. A new row sends `counter: 1` and nothing else, as always.

## 2. A public announcement to every open app: `Ticker`

```php
use App\Events\Ticker;

event(new Ticker([
    'type' => 'my_feature_win',          // your own keys: the base never reads the payload
    'text' => $text,
    'user_id' => $user->id,
]));
```

Wire: channel `ticker` (public, no authorization), event `Ticker`, payload exactly your array. The app listens once, outside any screen, and your feature's app code picks the payloads it knows by your own `type`. Put your slug in `type` so two features never confuse each other.

## 3. A flag for one user: `UserStatus`

```php
use App\Events\UserStatus;

broadcast(new UserStatus(['game_available' => true, 'show_invite_code' => false], $user->id));
```

Wire: the private channel `private-status-user.<id>` (only that user may join it: the app authorizes it through `POST /api/broadcasting/auth`, and a banned account is refused), event `status-user`, payload = the flags you pass. The app of that user reads the keys it and your feature agreed on. Use it for small switches that change while the app is open (a permission turned on in the panel). The same value must also be readable from the normal API (`my_data` or your own endpoint), because a user who was offline missed the push.

## 4. Your own private channel

Use it when a screen needs a stream only certain people may hear (a private conversation, a shared table).

Step 1, declare the channel in `Modules/<YourModule>/Routes/channels.php`:

```php
use Illuminate\Support\Facades\Broadcast;

// the name carries your slug; $user is the signed-in user, $tableId comes from the channel name
Broadcast::channel('my_feature.table.{tableId}', function ($user, $tableId) {
    return \Modules\MyFeature\Entities\Table::query()
        ->whereKey($tableId)
        ->whereHas('players', fn ($q) => $q->where('user_id', $user->id))
        ->exists();            // true only for a player of that table
});
```

Step 2, load the file from your service provider (nothing loads it for you; the base only loads its own):

```php
public function boot(): void
{
    require module_path('MyFeature', 'Routes/channels.php');
}
```

Step 3, publish an event on it:

```php
namespace Modules\MyFeature\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

class TableMoved implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(public int $tableId, public array $move) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('my_feature.table.' . $this->tableId);   // clients see private-my_feature.table.<id>
    }

    public function broadcastAs(): string
    {
        return 'TableMoved';
    }

    public function broadcastWith(): array
    {
        return $this->move;
    }
}

// somewhere after the move is saved
event(new TableMoved($table->id, ['from' => 'a1', 'to' => 'a3']));
```

The app subscribes to `private-my_feature.table.<id>`; its client calls `POST /api/broadcasting/auth` with the signed-in user's token, and your callback in step 1 decides yes or no. A banned account or device is refused before your callback runs (403 `user_banned`), so you do not repeat that check. The channel `private-user.{id}` (a user's own channel) is left for features to use; the base no longer publishes on it: the panel bell is Firebase Web Push and an account ban reaches the app as an FCM data message, neither goes through Pusher.

## 5. `RealtimeGate`: the one door to the credentials

`App\Services\RealtimeGate` is server side only. You rarely call it, but these are the ones you may:

```php
use App\Services\RealtimeGate;

RealtimeGate::configured();        // true when app id, key, secret and cluster are all set
RealtimeGate::banned($userId);     // account or device ban in force: use it before publishing to a user outside the auth route
RealtimeGate::publicConfig();      // what the app is told: key, cluster, realtime_enabled. Never the secret or the app id
RealtimeGate::terminate($userId);  // cut every socket of the user (section 7)
RealtimeGate::trigger(...);        // publish one event, optionally without the sender (section 9)
RealtimeGate::triggerBatch([...]); // publish many events, 10 per request (section 9)
RealtimeGate::senderSocketId();    // the socket of the current request, from X-Socket-ID
```

The keys are set in the panel (Third Party Settings, Pusher tab), or in `.env` as a fallback. Never put the secret or the app id in any payload.

## 6. Who is connected: user sign-in and the watchlist

Channels can know WHO a socket belongs to, not only which channels it joined. The app calls `pusher.signin()` after it connects; Pusher's client asks `POST /api/broadcasting/user-auth` (Bearer token, plus `socket_id` in the body) and the server signs the answer. Only a signed-in connection can be cut off by `RealtimeGate::terminate` (section 7) and receives watchlist events.

What the base answers: `user_data` with the user's `id` and `user_info.name`, nothing else about him, and a `watchlist`. The user is always the owner of the token (an `id` or `user_id` in the request is never read). A banned account or device gets `403 {"error":"user_banned"}`, a service token 403, a missing or malformed `socket_id` 403, and a server with no Pusher keys 503.

The watchlist is the list of user ids whose online / offline the user is told about (the app binds `pusher.user.watchlist.bind('online' | 'offline', ...)`). The base knows nobody: each feature that has a circle of interest (friends, followers, the people of a chat) registers ONE provider from its service provider. This is the port `realtime.watchlist`:

```php
use App\Models\User;
use App\Support\RealtimeWatchlist;

// in your provider's boot(); the owner is your slug; the closure returns user ids and keeps no state
RealtimeWatchlist::register('my_feature', fn (User $user): iterable => $user->friends()->pluck('friend_id'));
```

The base joins every provider whose feature is on, drops duplicates, the user himself and anything that is not a positive id, and cuts the list at 100 ids, which is Pusher's limit for one user (`RealtimeWatchlist::MAX_IDS`): the first providers win, so keep your list ordered by importance. A provider that throws is reported and skipped; the sign-in goes on. Pusher only sends the events when "Watchlist events" is switched on for the app in its dashboard (App Settings), and they arrive at the client over the socket: there is no server-side `online` / `offline` webhook, so the server cannot listen to them. For "is he online" on the server, use the base's own presence (`OnlineNow`).

## 7. Cutting a user's connections: `RealtimeGate::terminate`

```php
use App\Services\RealtimeGate;

$sent = RealtimeGate::terminate($user->id);   // bool
```

It closes every socket the user signed in on (section 6). It does not stop a reconnect: refuse the sign-in first (revoke the tokens, or the ban in force), then terminate, which is the order the base uses. `true` means Pusher took the call, or there are no keys (nobody is connected); `false` means Pusher refused or was unreachable (logged with the class and code only, never the response, and it never throws), so a retrying caller can try again. The base calls it where a session ends: an account or device ban (the sweep job retries a failure, and for a device ban the other accounts of the device are cut too), a sign-out, and a deleted account. A feature that ends a session of its own (a kicked member, a closed account type) calls it the same way.

## 8. What Pusher tells the server: webhooks

Set the URL `https://<your host>/api/realtime/webhook` in the app's Webhooks tab on the Pusher dashboard and tick the event types you want. The route believes a request only when `X-Pusher-Key` is the app key and `X-Pusher-Signature` is the HMAC-SHA256 of the raw body with the app secret: anything else is `401` and nothing is dispatched. The events become general Laravel events in `App\Events\Realtime`; a feature listens to the ones it needs and never reads the request:

| Pusher webhook | Laravel event | Fields |
|---|---|---|
| `channel_occupied` | `RealtimeChannelOccupied` | `channel`, `timeMs` |
| `channel_vacated` | `RealtimeChannelVacated` | `channel`, `timeMs` |
| `member_added` (presence) | `RealtimeMemberAdded` | `channel`, `userId` (string), `timeMs` |
| `member_removed` (presence) | `RealtimeMemberRemoved` | `channel`, `userId` (string), `timeMs` |
| `client_event` (private / presence) | `RealtimeClientEvent` | `channel`, `event`, `data` (text; decrypted on a `private-encrypted-*` channel), `socketId`, `userId` (presence only), `timeMs` |

```php
Event::listen(RealtimeChannelVacated::class, function (RealtimeChannelVacated $e) {
    if (str_starts_with($e->channel, 'my_feature.topic.')) { /* the last listener left */ }
});
```

Rules: Pusher can send the same webhook twice and out of order, so a listener is idempotent and may compare `timeMs`. A listener that throws is reported and does not stop the other events of the batch or make Pusher resend it. `cache_miss` and `subscription_count` are not dispatched. A client event says what the client claims: `userId` is set on presence channels only, so authorize by the channel (section 4), never by the text. While the site is in maintenance the route answers 503 like every route. Without Pusher keys it answers 503.

## 9. Many events at once, and everyone but the sender

```php
use App\Services\RealtimeGate;

// one event, the sender's own connection left out
RealtimeGate::trigger('my_feature.table.5', 'TableMoved', $move, toOthers: true);

// many events: Pusher takes 10 per request, the base splits them and keeps the order
RealtimeGate::triggerBatch([
    ['channel' => 'my_feature.table.5', 'name' => 'TableMoved', 'data' => $move, 'to_others' => true],
    ['channel' => 'private-user.9', 'name' => 'Seen', 'data' => ['table' => 5]],
]);
```

The app sends the id of its own socket in the `X-Socket-ID` header of the calls that change something (Laravel's client libraries do it for you). `RealtimeGate::senderSocketId()` reads it for the current request, and only a well-formed value counts (two numbers joined by a dot); `toOthers` / `to_others` passes it as `socket_id`, so that connection does not get the event it just caused (its screen already shows it). An explicit `'socket_id'` in a batch event wins. Without the header, or with a bad one, the event goes to everyone. For a Laravel event use `broadcast(new MyEvent)->toOthers()`: it reads the same header.

Both return `true` when Pusher took every request and `false` otherwise (no keys, or Pusher refused or was unreachable: logged by class and code, never the response, never an exception), and `triggerBatch` stops at the first request that fails. A malformed event (no channel, name or data, or a bad `socket_id`) is a programming error: it throws `InvalidArgumentException` before anything is sent. Pusher limits an event to 10 KB, and the whole batch to 10 events per request.

## 10. Telling the base your feature needs Pusher: `requires_services`

A feature that cannot work fully without live updates says so in its `feature.json`:

```json
"requires_services": ["pusher"]
```

The feature installs anyway; `feature:install` prints a warning when Pusher is not set up, and the panel's Features page puts a "Requires Pusher" badge on it, with a notice and a link to Third Party Settings > Pusher while the keys are missing. In code, `\App\Support\ExternalServices::available('pusher')` answers the same question (for a screen or a message, not as a guard before `event(...)`), and the app reads `services.pusher` in `GET /api/config/settings`. The whole rule is in `docs/FEATURE-CONTRACT.md`.

## When Pusher is not configured

With no keys the broadcast driver is an inert null one. `event(...)` and `broadcast(...)` do nothing, quietly; the server boots and answers as usual; `/config/settings` says `realtime_enabled: false`; and `POST /api/broadcasting/auth`, `POST /api/broadcasting/user-auth` and `POST /api/realtime/webhook` answer 503; `terminate` answers true (nobody is connected) and `trigger` / `triggerBatch` answer false. Rules that follow from this:

- Your feature must work without live updates: the app falls back to its normal fetch when `realtime_enabled` is false. Realtime makes it faster, it is not how the data gets there.
- Do not check `configured()` before publishing, and do not catch exceptions around `event(...)` for this reason.
- `Ticker`, `UserStatus` and any `ShouldBroadcastNow` event publish synchronously with a short timeout, and a Pusher failure is swallowed, so a Pusher outage never fails your request. Fire them after the database commit, not inside a transaction that can still roll back.

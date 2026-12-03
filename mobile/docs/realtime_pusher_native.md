# Realtime on Pusher, the official way

One native Pusher connection (the plugin in `packages/pusher_channels_flutter`, a fork of 2.6.0) carries everything:
channels (public, private, `private-encrypted-`, `presence-`), client events, user authentication and the watchlist.
The app talks to it only through `RealtimeLink` (`lib/src/core/realtime/realtime_link.dart`) and its Pusher
implementation `PusherTransport`; no feature names appear there.

## What the base offers (`RealtimeLink`)
- `subscribe(channel)`: the name decides the kind. `presence-x` events: `pusher:subscription_succeeded` (payload
  `{members: [{id, info}]}`), `pusher:member_added` (`{id, info}`), `pusher:member_removed` (`{id}`).
  `private-encrypted-x` events arrive already decrypted.
- `trigger(channel, 'client-...', data)`: client events (private and presence channels only, connection up).
- `socketId`, `signIn()` (the transport signs in by itself after connecting), `onConnectionEstablished` (every connection,
  after the sign-in, for the sync after a reconnect).
- `watchlist`: `WatchlistChange(userId, online)`; the same changes are in `events` on the channel `watchlist`
  (event `online` / `offline`, payload `{'user_id': '<id>'}`).

## Server side the app expects
- `POST /api/broadcasting/user-auth` (form field `socket_id`) answering `{auth, user_data}` for the signed-in user.
- The existing `POST /broadcasting/auth` for channels.
- The watchlist set per user is the server's to maintain (`user_data.watchlist`).

## iOS needs a build on a Mac before it can be trusted
The Android side compiles against pusher-java-client 2.4.5 (checked: the classes and method names exist in the jar). The iOS
side (`SwiftPusherChannelsFlutterPlugin.swift`) was written from the PusherSwift 10.1.x documentation on a Windows machine and
has never been compiled. Three call sites are marked `USER-AUTH` and must be verified against the SDK:
1. `pusher.userAuthenticator = self` and the `UserAuthenticator.fetchUserAuthValue(socketID:completionHandler:)` method
   (and the `PusherUserAuth` type): how PusherSwift 10.1.9 asks the app to sign the user in.
2. `pusher.user.bind(eventCallback:)`: how the signed-in user's events are bound.
3. `pusher.signin()`.
If a name differs the change is local to that file. Until a Mac build passes, treat iOS realtime user events as unverified.

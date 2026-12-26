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

## iOS: not built or tested yet
The Android side builds against pusher-java-client 2.4.5. The iOS side (`SwiftPusherChannelsFlutterPlugin.swift`) follows the
PusherSwift 10.1.x documentation, but it has not been built or tested on iOS yet. Before you release an iOS version, build it
on a Mac and check the three calls marked `USER-AUTH` against the PusherSwift SDK:
1. `pusher.userAuthenticator = self` and the `UserAuthenticator.fetchUserAuthValue(socketID:completionHandler:)` method
   (and the `PusherUserAuth` type): how PusherSwift 10.1.9 asks the app to sign the user in.
2. `pusher.user.bind(eventCallback:)`: how the signed-in user's events are bound.
3. `pusher.signin()`.
If a name differs, the change stays inside that file. Until an iOS build passes, treat the realtime user events on iOS (the
user sign-in and the watchlist) as untested.

## iOS: لم تُبنَ ولم تُختبر بعد
يُبنى جانب Android مع pusher-java-client 2.4.5. أما جانب iOS (`SwiftPusherChannelsFlutterPlugin.swift`) فمكتوب وفق توثيق
PusherSwift 10.1.x، لكنه لم يُبنَ ولم يُختبر على iOS بعد. قبل إصدار نسخة iOS، ابنِه على جهاز Mac وتحقّق من الاستدعاءات
الثلاثة التي عليها العلامة `USER-AUTH` مقابل PusherSwift:
1. `pusher.userAuthenticator = self` والدالة `UserAuthenticator.fetchUserAuthValue(socketID:completionHandler:)`
   (والنوع `PusherUserAuth`): الطريقة التي يطلب بها PusherSwift 10.1.9 من التطبيق تسجيل دخول المستخدم.
2. `pusher.user.bind(eventCallback:)`: ربط أحداث المستخدم المسجّل دخوله.
3. `pusher.signin()`.
إذا اختلف اسم منها، فالتعديل داخل هذا الملف وحده. وإلى أن ينجح بناء iOS، اعتبر أحداث المستخدم الفورية على iOS (تسجيل دخول
المستخدم وقائمة المتابعة) غير مختبرة.

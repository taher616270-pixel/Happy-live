# Fork of pusher_channels_flutter 2.6.0

Why: the app needs Pusher user authentication (`signin`) and the user's own events (the watchlist) on the SAME native
connection the channels use. The upstream plugin keeps one native `Pusher` object as a singleton, so a second plugin or a
second platform channel would open a second connection. The fork adds the missing calls to that one object.

## What changed against 2.6.0 (for an upstream PR)

Dart (`lib/pusher_channels_flutter.dart`)
- `init(...)` takes `onUserAuthentication: Future<dynamic> Function(String socketId)` (the server's
  `{auth, user_data}`) and `onUserEvent: Function(String eventName, dynamic data)`; it sends `userAuthenticator: true`
  when the first is given.
- `signin()` calls the native `signin`.
- The handler answers the native `onUserAuthentication` and `onUserEvent` calls.
- The web implementation (`pusher_channels_flutter_web.dart`, `pusher-js`) and the `js` / `flutter_web_plugins`
  dependencies are removed: the app is mobile only, and `js ^0.7` conflicts with `flutter_secure_storage_web`.

Android (`PusherChannelsFlutterPlugin.kt`) - compiled against pusher-java-client 2.4.5 (checked in the jar: `Pusher.signin()`,
`PusherOptions.setUserAuthenticator`, `UserAuthenticator`, `User.bindGlobal`)
- The plugin implements `UserAuthenticator`; `init` sets it as the user authenticator when `userAuthenticator` is true.
  It asks Dart (`onUserAuthentication`) and blocks on the answer, the same way the channel authorizer does.
- After the `Pusher` is built, `pusher.user().bindGlobal { ... }` forwards every event of the signed-in user to Dart as
  `onUserEvent(eventName, data)`. The watchlist arrives there as `pusher_internal:watchlist_events`.
- New method `signin`.

iOS (`SwiftPusherChannelsFlutterPlugin.swift`) - not built or tested on iOS yet, see `docs/realtime_pusher_native.md`
- The same three additions (`UserAuthenticator`, `pusher.user.bind`, `signin`), written from the PusherSwift 10.1.x
  documentation. Every call marked `USER-AUTH` must be checked against the SDK's real names on a Mac build.

## What the upstream plugin already did (checked, unchanged)
- `private-encrypted-*`: subscribed (Android `subscribePrivateEncrypted`), events arrive decrypted. Not possible to send on it
  (Pusher has no client events on encrypted channels).
- `presence-*`: subscribed with `onMemberAdded` / `onMemberRemoved` and the member hash in `pusher:subscription_succeeded`.
- `trigger` (client events): private and presence channels only.

## Authorisation answers never end the app (checked in pusher-java-client 2.4.5)
- `InternalUser.getAuthenticationResponse` throws the UNCHECKED `AuthenticationFailureException` for a null / non-JSON answer or one
  without `auth` and `user_data`; `ConnectionStateChangeHandler` (run on the "pusher-java-client eventQueue" thread by
  `WebSocketConnection.updateState`) does not catch it, so the thread dies and the app with it. Throwing it from `authenticate` is
  therefore NOT a way out: `authenticate` returns a whole answer on every path (Dart error, `notImplemented`, null / half /
  unreadable answer, no `activity` as in the FCM background engine, 30 s timeout, any exception): `{"auth":"unavailable","user_data":"{}"}`.
- The channel path is the other way round: `ChannelManager` catches `AuthorizationFailureException`, fails that one channel
  (`onSubscriptionError`) and the app lives, so `authorize` throws it when it has no answer.
- iOS `fetchAuthValue` no longer force-casts (`as!`, `!`) the Dart answer: a `FlutterError` or half answer completes with `nil`.

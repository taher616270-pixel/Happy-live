# UTD Live Room Kit

A Flutter package for building **video live-room** experiences, powered by
the UTD Stream Engine. It puts a host camera
on a full-bleed **stage** with up to **3 invited co-publisher tiles** —
give it the required data and you get a fully interactive live room with **no
extra UI code**.

The engine treats a live room as the `live_stream` product type: an **unbounded,
seatless stage**. There is no seat grid and no participant cap — anyone can
watch. The host invites co-publishers onto the stage (audio/video publish),
while the room **owner** promotes moderators. The kit only caps how many guest
*tiles* it draws ([`maxGuestTiles`](#config), default 3); the engine itself is
uncapped.

> **Roles are server-authoritative.** Only the verified room owner joins as the
> publishing `host`; **everyone else joins as `audience`** (watch + chat). The
> engine clamps any non-owner's claimed role to `audience` — a client cannot
> self-grant publish or moderation. Publishing and moderation are **decoupled**:
> being added to the stage grants publish only; being promoted to `admin` grants
> moderation only (admins are never on camera).

> **Echo and noise fixes need nothing from your app**: they are in `utd_media_client` 2.12.0 (UTD Stream's own audio library). A `flutter_webrtc` override is not needed; see *Android build* under Installation.

## Features

- **Drop-in live-room UI** — host camera + up to 3 co-publisher video tiles from
  required data alone.
- **Stage flow** — the host invites viewers onto the stage to co-publish;
  viewers raise-hand (`stage/request`) and the host adds them. No server-side
  queue — a request is a transient `_stage_request` notification to host/admins.
- **Owner-promoted moderators** — the owner promotes configured `adminIds` to
  `admin` (moderate-only, **not** on camera) via the engine role endpoint.
- **Host force-control** — host can mute/unmute or stop a co-publisher's
  camera/mic, and remove them from the stage.
- **Media controls** — microphone & camera with reactive state
  (Bluetooth-preferring audio routing).
- **Real-time chat** — data-channel messages with batching and dedup.
- **Reconnection** — tiered: light sync (<15s), full sync (<60s), default
  force-exit (>60s).
- **Minimize / PiP** — minimize to a floating overlay; optional Android OS
  Picture-in-Picture.
- **Video effects** — pairs with
  [`utd_video_effects_kit`](https://pub.dev/packages/utd_video_effects_kit) via
  `UTDLiveRoomConfig.buildVideoProcessor` (a video track processor) for live
  filters & beauty effects.

## Getting started

Add the dependency:

```yaml
dependencies:
  utd_live_room_kit: ^4.0.3
```

The package is on pub.dev; do not use a `path:` dependency.

### Android build and the `flutter_webrtc` fork (no override needed)

Since `utd_media_client` 2.12.0 the echo and noise fixes live in UTD Stream's own audio library (`io.utdstream:rtc`), which the plugin puts in
your Android build **by itself**: **you do not need a `flutter_webrtc` override** (the old fork `webrtc-utd`). An app that already has that
override keeps building and working with 2.12.0 (checked with a release build): leave it or remove it, as you like.

The one thing an app may have to do: Flutter's own Gradle plugin adds a repository to the project, so an app cannot use
`RepositoriesMode.FAIL_ON_PROJECT_REPOS`. If your `settings.gradle` uses `RepositoriesMode.PREFER_SETTINGS`, add these two lines to
`dependencyResolutionManagement { repositories { ... } }`:

```kotlin
maven { url = uri("https://jitpack.io") }
exclusiveContent { forRepository { maven { url = uri("https://maven.udt-stream.com/") } }; filter { includeGroup("io.utdstream") } }
```

(`exclusiveContent` makes sure the group `io.utdstream` is answered by our repository only.) The first build needs network access to
`maven.udt-stream.com` (the audio library is about 53 MB for the four ABIs; the APK keeps only the ones it targets).

### Audio engine setup (required)

The native media engine is built **once per process**, and the **first** thing
that touches it decides its audio profile. Claim the media profile before any
screen runs — first line of `main()`:

```dart
import 'package:utd_media_client/utd_media_client.dart';

void main() async {
  WidgetsFlutterBinding.ensureInitialized();
  await UtdmClient.initialize(mediaAudioProfile: true);
  runApp(const MyApp());
}
```

Without this, any earlier WebRTC touch (a camera preview, a video renderer,
device enumeration) locks the process into the **call** profile — earpiece
routing, call volume — and no later call can undo it. If you ever see
`[UtdmClient] the media engine was already initialized` in the console,
something ran before this line; report it to us with the log.

### Credentials — the token comes from your server (`tokenProvider`)

> **4.0: the old way is closed.** Minting with the app key (`appKey`, `X-App-Key`, `generateToken`) no longer exists in the kit, and the
> engine refuses it. A project still on it stops joining until it updates. See `doc/upgrade-4.0-token-provider.md`.

Ship `appId` (a public identifier) and a **`tokenProvider`**: a function that asks YOUR server for the room's token. Your server holds the
project `server_secret`, decides who the user is and which role they get, calls the engine's `POST /api/v1/token` and answers with the
engine's JSON; the kit uses the returned per-user `user_token` as the `Authorization: Bearer` for all in-room calls. The app holds no key
that could mint a token. The provider is asked for the first token, for every redial after a drop and for every renewal; throw
`UTDTokenDeniedException` to refuse a user without any screen.

```dart
import 'package:utd_live_room_kit/utd_live_room_kit.dart';

UTDLiveRoom(
  appId: '<utd-app-id>',
  tokenProvider: (request) async =>   // your server mints; see doc/upgrade-4.0-token-provider.md
      UTDTokenResponse.fromJson(await myApi.post('/utd/token', request.toJson())),
  userId: 'user123',
  userName: 'Jane',
  roomId: 'room456',
  roomOwnerId: 'owner789',
  // Identities the OWNER will promote to `admin` (moderators) once they join.
  // Optional. The engine clamps non-owners to `audience`, so these are only
  // honored because the owner promotes them server-side after join.
  adminIds: const {'mod1', 'mod2'},
  config: const UTDLiveRoomConfig(maxGuestTiles: 3),
);
```

> **The live room is `type: live_stream`.** The kit asks for its token with
> `type: live_stream` and sends **no** seat parameters (`seat_count`,
> `seat_mode`, `host_seat` are ignored for a live stream — the room is uncapped).
> The project must have `live_stream` in its `enabled_types` in the UTD console,
> otherwise `POST /api/v1/token` returns `403 "Type 'live_stream' is not
> enabled for this project"`. The same `appId` and token endpoint work for every product type the project
> has enabled — the type is a per-request field, not a separate credential.

See the exported API in
[`lib/utd_live_room_kit.dart`](lib/utd_live_room_kit.dart) — `UTDLiveRoom`,
`UTDRoomController`, `UTDStageApi`, `UTDMediaController`, `UTDChatController`, and
the room/role/participant models.

## Stage & roles

A live room has four server-authoritative roles:

| Role | Publishes | Moderates | How you get it |
| --- | --- | --- | --- |
| `host` | ✅ | ✅ | The verified room owner (`userId == roomOwnerId`). Force-upgraded by the engine. |
| `guest` | ✅ | ❌ | Host/admin invites you onto the stage. |
| `admin` | ❌ | ✅ | The **owner** promotes you (moderate-only, never on camera). |
| `audience` | ❌ | ❌ | Default for everyone non-owner — watch + chat. |

**Going on stage (co-publish).** A viewer raises their hand
(`POST /api/v1/rooms/:name/stage/request`), which fires a transient
`_stage_request` data message to the host/admins (there is no persisted queue).
A host/admin then adds them (`.../stage/add` → role becomes `guest`, publish
granted). Removal (`.../stage/remove`) or self step-down (`.../stage/leave`)
sends them back to `audience`. The current publisher set is
`GET /api/v1/rooms/:name/stage` → `{ members: [{ identity, name, role }] }`, and
roster changes broadcast a `_stage_update` data message. These endpoints are
`live_stream`-only (a seated room returns `400`).

The kit surfaces the stage through `UTDRoomController` — `inviteToSpeak`,
`requestToSpeak`, `approveSpeakerRequest`, `rejectSpeakerRequest` — and the raw
endpoints via `controller.stageApi` ([`UTDStageApi`](lib/src/api/stage_api.dart)).

**Promoting a moderator.** Moderation uses the **owner-only** role endpoint
`PUT /api/v1/rooms/:name/participants/:identity/role` with `{ role: 'admin' }`.
The kit does this for you: pass [`adminIds`](#config) (or `adminIdsResolver` /
`adminIdsNow`), and the host client promotes those identities as they join via
`controller.changeRole`. In a stage room this grants moderation but **not**
publish, and the engine **refuses (`409`)** an attempt to add an `admin` to the
stage — the two capabilities stay disjoint.

> **`maxGuestTiles` is a UI-only cap.** It sizes the on-screen tile strip
> (host + N co-publishers); the engine stage itself is unbounded. There is **no
> seat grid** — the host video is the full-bleed background and co-publishers are
> floating tiles above it.

## Config

`UTDLiveRoomConfig` controls the live experience. Notable fields:

- `maxGuestTiles` (default `3`) — how many co-publisher tiles to draw (UI cap
  only; the engine is uncapped).
- `autoHostCamera` (default `false`) — publish on connect vs. self-preview →
  "Go Live".
- `showGoLiveButton` (default `true`) — render the built-in "Go Live" button
  during host preview, or let the app drive `UTDMediaController.goLive`.
- `frontCameraOnJoin` / `mirrorLocalVideo` / `hostFit` / `guestFit` — camera &
  video-fit options.
- `videoQuality` (default `UTDVideoQuality.hd`, 720p) — the video publish
  quality for the local camera (capture resolution + publish bitrate/framerate).
  Tiers: `low` (360p ~450 kbps), `sd` (540p ~800 kbps), `hd` (720p ~1.7 Mbps),
  `fullHd` (1080p ~3 Mbps). Applied at connect; also settable headlessly via
  `UTDRoomController.setVideoQuality` before `connect`.
- `buildVideoProcessor` — a video track processor factory for live filters &
  beauty effects (pairs with `utd_video_effects_kit`).
- `requestPermission` (default `null`, 3.11.1+) — your app's permission requester, a
  `Future<PermissionStatus> Function(Permission)`. The kit's microphone and (Android) Bluetooth requests when a viewer asks to go on
  stage, and its camera request, go through it, so they wait in your app's queue instead of colliding with your own dialogs
  (`permission_handler` runs one request at a time and throws `A request for permissions is already running` on a second one).
  It is called only for a permission whose status is still `denied`, one at a time. It must complete: the kit's next permission
  request waits for it at most 60 seconds. Without it the kit asks by itself, one request at a time across the whole kit, and a
  failed request never throws out of `requestStage` / the camera calls. Also settable headlessly:
  `controller.seatController.requestPermission` and `controller.mediaController.requestPermission`.
- Section/tile overrides — `headerWidget`, `messagesWidget`, `controlsBarWidget`,
  `hostTileBuilder`, `guestTileBuilder`, `guestTileFooterBuilder`, `onStageTap`.

## Fast join (3.11.0+)

Call `UTDRoomController.warmForRoomList()` when your rooms list appears (again on refresh: it only extends the
window) and `UTDRoomController.stopWarmingRoomList()` when it closes. It warms DNS + TCP + TLS of
the RTC edge with an unauthenticated HEAD request (no token, no room, no participant), renews every 12 s, and stops
by itself after 45 s, or when the app is backgrounded. On a first launch pass `rtcUrl: 'wss://<your edge>'`; after a
join the kit remembers the edge. The first dial gives up at 4 s per phase; every retry keeps the SDK defaults (10 s per phase), so slow networks lose nothing after it. Upgrading from 3.10.0 needs no code change; this 4 s on the first attempt is the one visible difference. Set
`UTDJoinTimeline.enabled = true` to print one `[JOIN_TT] summary ...` line per join, also in release builds.

## Requirements

- A UTD Stream Engine token endpoint, with `live_stream` in the
  project's `enabled_types`.
- Camera & microphone runtime permissions (handled via `permission_handler`).

## Closing the app (4.2.0+)

When the user closes the app for real (Android: swipe away from the recent apps, the activity is destroyed), the kit takes him out of the room at once: it sends the leave frame and, for a guest on the stage, releases the stage seat. Without this the media server needs about 20 seconds to notice the dead connection and the guest's tile stays that long. The host only disconnects; the live is not ended by this.

Both this and the foreground service below are **off by default** (a change in 4.3.0 over 4.2.0 as first written: an app that upgrades from 4.1.0 keeps its behavior until it turns them on). Switch this one on with `UTDLiveRoomConfig(leaveSeatOnAppKill: true)`.

With `UTDLiveRoomConfig(foregroundWhilePublishing: true)`, while the user publishes (the host, or a guest on the stage) the kit also runs the media client's foreground service (Android): it keeps the microphone and the camera working in the background (required by Android 14+) and lets the kit send the engine's leave request if the user swipes the app away, so the seat and the picture go away at once. A viewer has no service and no notification. The host and a guest on the stage see a notification while on air, and Play Console may ask you to declare the foreground service type. Leave it off (the default) if your app runs its own foreground service.

Going to the background, a phone call, a locked screen, Picture-in-Picture and a weak network never take the user out of the room. On iOS the system may end the app without telling it; then the server's timeout applies as before. Default off; switch on with `UTDLiveRoomConfig(leaveSeatOnAppKill: true)`. If your Android activity is not declared with the full `configChanges` (rotation, dark mode), the system may destroy and rebuild it and the kit can read that as a close: declare `android:configChanges` for them before you turn this on.

## When the service is suspended (4.3.0+)

When your project is suspended, the engine removes everybody in your voice rooms, live streams and calls in the same moment and first sends each person `{"type": "_removed", "reason": "service_suspended"}`. The kit ends the session, does **not** dial again (a new token is refused until the project is active) and calls `controller.onBanned` once, like for any removal. The default screen shows "Service temporarily suspended" / «الخدمة متوقفة مؤقتًا». With your own UI:

```dart
controller.onBanned = (notice) {
  if (notice.isServiceSuspended) {
    showMyServiceSuspendedScreen(); // not a ban and not a kick: nobody is to blame
  }
};
```

A viewer is not also told "the live ended" when the host is removed in the same moment. The cause (balance, invoice, abuse) is never in the message: it stays private to your backend, so do not guess one in your UI. A kit older than 4.3.0 shows the same event as a removal (nothing breaks).

## Before Go Live, and the camera button (4.3.1+)

The host's screen before **Go Live** is the preview and nothing else: the camera, the preparation buttons (microphone, camera, flip, and effects when you pass `onEffectsTap`) and the Go Live button. No chat, no comments, no speaker or people buttons: nobody is in the live yet. They appear when the live starts. A viewer's screen is unchanged. If you pass your own `headerWidget`, `messagesWidget` or `controlsBarWidget`, the kit shows what you gave, as before; to hide your own widgets before Go Live, read `controller.mediaController.isPreLive` (a `ValueNotifier<bool>`).

Before Go Live **nothing is published**: the microphone and camera buttons only change what Go Live will publish (the camera button mutes the local preview, with no new camera session), so the room never hears a host who has not started. A Go Live that cannot publish (the connection is down, the publish failed) leaves the host on the preview with the button, instead of showing a half-open live. The camera and microphone buttons never throw: a switch the connection cannot take is logged and the button keeps its true state.

While live, the camera button closes the camera when it is switched off and opens it again from scratch when it is switched on (as before). On a mid-range phone that opening freezes the screen for about 0.7 second. To switch the track off and on without closing the camera, set `UTDLiveRoomConfig(keepCameraOpenOnMute: true)` (default `false`). The price: the camera stays open, and the system's camera indicator stays on, while the button shows "off".

Picture-in-Picture is unchanged and off unless you set `UTDMinimizeConfig(enableOSPip: true)`. From 4.3.1 leaving a room that never armed it no longer asks Android to cancel it; with `enableOSPip: true` your activity must declare `android:supportsPictureInPicture="true"` in the manifest.

## Error codes (3.10.0+)

`UTDLiveRoom(onError: (code, message) { ... })` is called when the room fails to connect, in addition to
`onConnectError`. `code` is the engine's stable error code (`UTDErrorCode.*`, `unknown` when there is none)
and `message` is safe to show the user, in the app's language (`en`, `ar`; Hindi answers in English until
its text is reviewed). `utdErrorInfo(code)` gives the developer `hint(lang)`, the recommended `action` and
`retryable`. Branch on `code`, never on message text. The full table is in the integration guide, section 20.

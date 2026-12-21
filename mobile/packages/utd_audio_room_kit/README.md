# UTD Audio Room Kit

A Flutter package for building live audio-room experiences, powered by a real-time audio engine and the UTD Stream Engine. It is a drop-in prebuilt live-audio-room solution: give it the required data and you get a fully interactive room — seats, chat, mic/speaker controls, seat actions, member list, speak requests, and moderation — with **no extra UI code**.

> **Echo/noise fix needs one line in your app:** a tagged `flutter_webrtc` override (`v1.4.0-utd.1`). Without it everything still works, with the platform's own echo canceller. See *flutter_webrtc override* under Installation / Getting started.

## Features

- **Drop-in room UI** — a complete, interactive room from required data alone.
- **Seat management** — take, leave, switch, lock, unlock, kick, mute, swap.
- **Built-in seat actions** — tap a seat to take/leave it; host/admin get a moderation sheet (mute, kick, lock, invite).
- **Speak requests** — audience apply-to-speak; host approve/reject queue with a live badge.
- **Member list** — participants with host actions (mute, kick, invite, ban, promote/demote).
- **Media controls** — microphone & speaker with reactive state (Bluetooth-preferring routing).
- **Real-time chat** — data-channel messages with batching and dedup.
- **Reconnection** — the SDK's published table (4.0): the media engine resumes on its own first; if it gives up, the session is redialed after 4, 10, 20, 40 s, then every 60 s (each x0.5 to x1.5), with a fresh token every time; a short outage re-reads the seats, a longer one re-syncs them in full; force-exit and `onRejoinFailed` after 20 minutes. Change it with `controller.reconnectSchedule = UTDReconnectSchedule(...)` before `connect` (waits, jitter, give-up); `UTDReconnectSchedule.disabled` turns recovery off.
- **Minimize / PiP** — minimize to a floating overlay; optional Android OS Picture-in-Picture.
- **Theming & i18n** — `UTDRoomTheme` (colors) + `UTDRoomStrings` (EN/AR built in) without replacing widgets.
- **Full customization** — replace any section (header, messages, controls, background, seats) with your own widgets.

## Installation

```yaml
dependencies:
  utd_audio_room_kit: ^4.5.0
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

### Platform setup

**iOS** — add to `ios/Runner/Info.plist`:

```xml
<key>NSMicrophoneUsageDescription</key>
<string>Required for audio room participation</string>
```

For background audio + PiP, enable **Background Modes → Audio, AirPlay, and Picture in Picture** in Xcode.

**Android** — add to `android/app/src/main/AndroidManifest.xml`:

```xml
<uses-permission android:name="android.permission.RECORD_AUDIO" />
<uses-permission android:name="android.permission.INTERNET" />
<uses-permission android:name="android.permission.BLUETOOTH_CONNECT" />
```

**These go in the MAIN manifest, and `INTERNET` is the one people lose:** the manifest `flutter create` makes declares `INTERNET` only in
`android/app/src/debug` and `android/app/src/profile`, so a debug run works and the **release build has no network at all** (no room, no
token call). The media client plugin adds the foreground-service permissions, `POST_NOTIFICATIONS`, `WAKE_LOCK`, and (through its
dependencies) `ACCESS_NETWORK_STATE` and `MODIFY_AUDIO_SETTINGS`; it does **not** add `INTERNET`, `RECORD_AUDIO` or `BLUETOOTH_CONNECT`
(see its README: the app declares them). Check what a release build really asks for in the merged manifest:
`android/app/build/intermediates/merged_manifests/release/process*Manifest/AndroidManifest.xml` (Flutter: `app/build/...`).

Set `minSdkVersion` to at least **21** (31+ for OS PiP).

### Permissions

When the user takes a seat, the kit asks for the microphone and, on Android, `BLUETOOTH_CONNECT` (only while their status is still
`denied`, and only once the room is connected and the app is in the foreground). It uses `permission_handler`, which runs one request
at a time: a second request made while a dialog is up fails with "A request for permissions is already running".

If your app asks for permissions of its own, possibly while the room is open, hand the kit your requester so that every dialog goes
through one queue (3.16.0+):

```dart
UTDAudioRoom(
  // …
  config: UTDAudioRoomConfig(
    // A Future<PermissionStatus> Function(Permission): your app's single place that calls permission.request().
    requestPermission: (permission) => MyPermissions.ask(permission),
  ),
);
// Without the widget: controller.seatController.requestPermission = MyPermissions.ask;
```

Without it the kit asks by itself. A request that FAILED (another dialog of your app was running) never stops the seat from being
taken and never throws out of `takeSeat`; the operating system asks for the microphone when publishing starts. Your requester must
complete: the take waits for it, and the kit's next permission request waits for it at most 60 seconds, then goes ahead.

**The microphone is a condition of the take (4.0.3+).** The take waits for the microphone dialog as long as it is up (that is the user's
own time; there is no timeout) and sends `POST /seats/N/take` once it is granted. If the user refuses it (or had refused it for good),
the take is NOT sent: `takeSeat` answers `false`, `seatController.lastSeatError` is `mic_permission_denied`, and `onError` gets the code
`mic_permission_denied` with a message in the catalog. Do **not** call `mediaController.setMicrophoneEnabled(true)` after that: the user
has no seat, so it can only fail (it times out after about 10 seconds); send them to the app settings instead. `BLUETOOTH_CONNECT` never
holds the take: it is asked in parallel and matters only for a paired headset (a refusal leaves the sound on the phone's speaker).

On a handset nobody touches (an emulator, a test rig) the microphone dialog stays up and the take waits for it on purpose: grant it
first (`adb shell pm grant <package> android.permission.RECORD_AUDIO`), or the take will look as if it never sent anything.

## Credentials — the token comes from your server (`tokenProvider`)

> **4.0: the old way is closed.** Minting with the app key (`appKey`, `X-App-Key`, `generateToken`) no longer exists in the kit, and the
> engine refuses it. A project still on it stops joining until it updates. See `doc/upgrade-4.0-token-provider.md`.

Ship `appId` (a public identifier) and a **`tokenProvider`**: a function that asks YOUR server for the room's token. Your server holds the
project `server_secret`, decides who the user is and which role they get, calls the engine's `POST /api/v1/token` and answers with the
engine's JSON; the kit uses the returned per-user `user_token` as the `Authorization: Bearer` for all in-room calls. The app holds no key
that could mint a token. The provider is asked for the first token, for every redial after a drop and for every renewal.

> **Type-first engine.** The engine groups products by a per-request `type`, not by credential —
> one `appId` and one token endpoint work for every type enabled on the project. This kit always asks for
> `type: 'audio_room'` on `POST /api/v1/token`; the project just needs **`audio_room`** in its
> enabled types (set per project in the UTD console). The seat model below is the `audio_room`
> model — unchanged. (Live video broadcasts are a separate `live_stream` type served by the
> standalone live kit; this package does not use it.)

## Quick start

```dart
import 'package:utd_audio_room_kit/utd_audio_room_kit.dart';

UTDAudioRoom(
  appId: '<utd-app-id>',
  tokenProvider: (request) async =>   // your server mints; see doc/upgrade-4.0-token-provider.md
      UTDTokenResponse.fromJson(await myApi.post('/utd/token', request.toJson())),
  userId: 'user123',
  userName: 'John Doe',
  roomId: 'room456',
  roomOwnerId: 'owner789', // userId == roomOwnerId ⇒ this user is the host
);
```

With only this (4.1.0 and later), the package renders: a dark gradient page (status and navigation
bar icons follow the theme), a header (room name and ID, member count, minimize, exit), the seat
grid (avatars + names), the chat, and a role-aware controls bar (chat capsule, mic, speaker,
**More**). Tapping a seat opens the seat sheet (take / leave / moderation); a listener sees **Take
the mic**; the host is seated on seat 0 right after connecting (`autoSeatHost`); host/admin get
the member list, the speak-request queue and per-seat moderation. A connect failure shows an
error + retry instead of an endless spinner. A light room is `UTDAudioRoomConfig(theme:
UTDRoomTheme.light)`; your own buttons go in `extraActions` (see *The default room page* below).

> The host is detected as `userId == roomOwnerId`; identities in `adminIds` are treated as
> admins. A host whose token carried no seat (`host_seat`) is seated by the kit on
> `hostSeatIndex` (seat 0, else the first free seat) unless `autoSeatHost: false`.

## The default room page (4.1.0)

| Piece | What it is | How to change it |
|---|---|---|
| Page | `theme.backgroundGradient` over `theme.background`; `brightness` sets the system bar icons | `config.theme`, `UTDRoomTheme.light`, `useDefaultBackground: false`, `backgroundWidget` |
| Header | room capsule (`roomTitle`, `roomAvatarUrl`, `ID: roomId`), people count (member list), minimize, exit sheet; the back button opens the exit sheet | `headerWidget` (you then own the header and the back button), `enableMinimize` |
| Seats | chair / lock with an outline, host label, role icons, mute badge, speaking ring | `theme`, `seatBuilder`, `avatarBuilder`, `emptySeatBuilder`, `lockedSeatBuilder`, the seat slots |
| Controls bar | chat capsule, mic (icon + fill + word), speaker, requests (host/admin, request mode), `extraActions`, More | `showControlLabels`, `extraActions`, `showMusicModeButton`, `controlsBarWidget` |
| Chat | newest line at the bottom, bubbles from the theme | `theme`, `messageBuilder`, `messagesWidget` |
| Language | Arabic labels under an Arabic app, English otherwise | `config.strings` (`UTDRoomStrings.ar()`, `.en()`, or your own) |

```dart
UTDAudioRoomConfig(
  theme: UTDRoomTheme.light,
  showMusicModeButton: true,
  extraActions: [
    UTDRoomAction(icon: Icons.card_giftcard_rounded, label: 'Gifts', onTap: openGifts),                       // in the bar
    UTDRoomAction(icon: Icons.network_check_rounded, label: 'Quality', placement: UTDRoomActionPlacement.more, onTap: openQuality), // in More
  ],
)
```

Contrast of the two presets is measured and pinned by `test/default_room_theme_test.dart` (the dark preset's text is 15:1 or better on the
lightest point of the gradient, secondary text 7:1, the seat outline 3:1; the light preset's secondary text 6:1, speaking ring 4.5:1).

## Fast first join (recommended)

The room body and seats render as soon as the **token** arrives — the RTC connection
finishes in the background. That makes the token round trip the only thing standing
between the tap and a populated room, so two one-time integrations make the FIRST
entrance of a session as fast as every later one:

**1. Warm up when a join becomes likely** (e.g. the rooms lobby opens). The very first
request of a process otherwise pays DNS + TLS to the token host inline (~100–300 ms on
mobile networks), plus cold device caches. Since 3.14.0 the call for a rooms list is
`warmForRoomList()`:

```dart
// When the rooms list appears (call again on refresh: it only extends the window).
UTDRoomController.warmForRoomList();
// When the list closes (optional: it also stops after 45 s, or when the app is backgrounded).
UTDRoomController.stopWarmingRoomList();
```

It warms DNS + TCP + TLS of the token host and of the RTC edge (HEAD requests only: no token,
no room, no participant) and renews every 12 s while the list is up. The signal socket and ICE
cannot be opened before the tap, they depend on the join response. On a first launch pass
`rtcUrl: 'wss://<your edge>'` to name the edge; after any join the kit remembers it. The plain
`UTDRoomController.warmUp()` still works (one-shot). The first dial now gives up at 4 s per phase (was 7 s; retries keep 7 s). To measure, set `UTDJoinTimeline.enabled = true`:
one `[JOIN_TT] summary ...` line per join, also in release builds.

**2. Prefetch the token at tap time**, so the round trip overlaps the route navigation
instead of starting after the room screen mounts. Start your own request to your server at tap time and answer the first call of the
provider with it:

```dart
final isHost = userId == roomOwnerId;
final seatParams = UTDAudioRoom.resolveTokenSeatParams(
    layoutMode: layoutMode, isHost: isHost, modes: myModes);
final firstToken = myApi.mintToken(roomId: roomId, seatCount: seatParams.seatCount, ...);   // starts now
var first = true;
// ...navigate, then:
UTDAudioRoom(
  // ...,
  tokenProvider: (request) {
    if (first) { first = false; return firstToken; }   // the prefetch
    return myApi.mintFor(request);                      // redials and renewals ask again
  },
);
```

Avatars are disk-cached after the first download, so only a fresh install pays for
them once. Serve resized CDN thumbnails (e.g. `?w=128`) in the avatar URLs — the kit
caps the *decode* size but cannot shrink the bytes on the wire.

## Constructor

| Param | Required | Description |
|---|---|---|
| `appId` | ✅ | UTD Stream Engine app id (public identifier, safe to ship) |
| `tokenProvider` | ✅ | Asks YOUR server for the room's token (`Future<UTDTokenResponse> Function(UTDTokenRequest)`). Required; the only source of tokens. |
| `userId` | ✅ | Local user identity |
| `userName` | ✅ | Display name |
| `roomId` | ✅ | Room to join/create |
| `roomOwnerId` | ✅ | Owner identity (host detection + owner-only actions) |
| `adminIds` | – | Identities to request the `admin` role for |
| `layoutMode` | – | Mode id to use (default `'3'` = 9 seats); see **Layout modes** |
| `modes` | – | Custom `UTDRoomMode`s to register |
| `config` | – | `UTDAudioRoomConfig` (see below) |
| `controller` | – | Reuse an existing `UTDRoomController` (e.g. after minimize) |
| `onControllerReady` | – | Get the controller (wire `navigatorKey`, minimize, etc.) |
| `onConnectionChanged` | – | `(bool isConnected)` |
| `onSeatTap` | – | Override the built-in seat action sheet |
| `onSeatChanged` | – | `(List<SeatState> seats)` |
| `onConnectError` | – | Override the built-in connect-error view |
| `onError` | – | `(code, message)`: stable error code and end-user text in the app's language; called in addition to `onConnectError` |

## Configuration (`UTDAudioRoomConfig`)

```dart
UTDAudioRoom(
  // …required data…
  config: UTDAudioRoomConfig(
    // behavior
    showControlsBar: true,
    showSeatNames: true,        // render occupant names under seats
    enableMinimize: true,
    turnOnMicrophoneWhenJoining: false,
    useSpeakerWhenJoining: true,
    hostSeatIndex: 0,
    autoHostMic: true,          // host/admin joins mic-on
    autoSeatHost: true,         // host auto-takes hostSeatIndex if empty
    useDefaultBackground: true, // paints theme.background when no backgroundWidget

    // theming & strings
    theme: UTDRoomTheme(),                 // or UTDRoomTheme().copyWith(primary: …)
    strings: UTDRoomStrings.ar(),          // null ⇒ English

    // user attributes shared with others (name/avatar are read on seats)
    userInRoomAttributes: {'avatar': 'https://…', 'name': 'John'},

    // section overrides (null ⇒ built-in default)
    headerWidget: null,
    messagesWidget: null,
    controlsBarWidget: null,
    backgroundWidget: null,
    foregroundWidget: null,
    pkWidget: null,

    // seat builders (null ⇒ built-in default avatar/name)
    seatBuilder: null,
    avatarBuilder: null,
    emptySeatBuilder: null,
    lockedSeatBuilder: null,

    // permissions (null ⇒ the kit asks by itself; see "Permissions")
    requestPermission: null,
  ),
);
```

Every built-in default is **off when you override it** — supplying a `controlsBarWidget`,
`avatarBuilder`, `onSeatTap`, etc. fully replaces the corresponding default.

## Theming & localization

`UTDRoomTheme` is an all-defaulted color set (dark by default, so the white default content
is never invisible). `UTDRoomStrings.en()` / `.ar()` cover every default label; pass your own
`UTDRoomStrings(...)` to translate or relabel:

```dart
config: UTDAudioRoomConfig(
  theme: const UTDRoomTheme().copyWith(primary: Colors.teal, background: const Color(0xFF101010)),
  strings: UTDRoomStrings.ar(),
);
```

## Everything on a seat can be changed by your app

The default seat (an avatar, the name with the role mark beside it, the mute badge, the speaking ring, an empty chair, a locked chair) is
only a default: every part has a place for your own widget, and nothing is mandatory.

| What | How |
|---|---|
| Colors, the role marks (`badgeHost`, `badgeAdmin`), the ring, the chair | `UTDRoomTheme` (`config.theme`) |
| Sizes and spacing of the seats and the grid | `config.seatLayout` (`UTDSeatLayout`) |
| The whole seat | `seatBuilder`, or `seatContainerBuilder` around the default one |
| The avatar of an occupied seat | `avatarBuilder` |
| A layer over / under every seat (a frame, a level, a corner badge) | `seatFrontBuilder` / `seatBackBuilder` |
| An empty / a locked seat | `emptySeatBuilder` / `lockedSeatBuilder` |

```dart
UTDAudioRoomConfig(
  theme: const UTDRoomTheme(badgeHost: Color(0xFFFFB300), badgeAdmin: Color(0xFF2962FF)),
  seatLayout: const UTDSeatLayout(),
  // your own frame over every seat, from what you published for the member
  seatFrontBuilder: (context, seat) => seat.member?.attributes['frame'] == null
      ? null
      : IgnorePointer(child: Image.network(seat.member!.attributes['frame']!)),
  // your own avatar
  avatarBuilder: (userId, size, attributes, isMuted, seatIndex, name) => MyAvatar(attributes['avatar'], size),
)
```

The music player has the same rule: `musicFilePicker` turns it on, the theme colors it, and `musicSheetBuilder` replaces the sheet with
yours, driven by the public `UTDMusicController`:

```dart
UTDAudioRoomConfig(
  musicFilePicker: () async => (await FilePicker.platform.pickFiles(type: FileType.audio))?.files.single.path,
  musicSheetBuilder: (context, music) => MyMusicSheet(
    music,                                 // UTDMusicController: status, fileName, open, togglePlay, stop, seekTo, volumes, sendToAll
    pickFile: () => music.pick(myPicker),  // or music.open(path)
  ),
)
```

## Slots (4.0): where your app draws

A slot is a place in the room where your app draws its own widget. Every slot is a builder on `UTDAudioRoomConfig`, every one is
optional (null keeps the default), and every builder about a person is handed **that member's data**: `UTDMemberData` with the
member's `attributes`, which is whatever your app published for them (`userInRoomAttributes`: an avatar URL, a level, a title, any
keys you choose; the kit never interprets them). A slot built from attributes is therefore always the sender's / occupant's own,
for every viewer.

| Slot (config field) | Where | The builder is given | Returns |
|---|---|---|---|
| `seatContainerBuilder` | around the whole seat | `UTDSeatSlotData` (seat, size, `member`, `isHostSeat`) and the seat the kit would draw | your widget around it |
| `seatFrontBuilder` | over each seat | `UTDSeatSlotData` | a layer, or null |
| `seatBackBuilder` | under each seat | `UTDSeatSlotData` | a layer, or null |
| `avatarBuilder` | the avatar of an occupied seat | id, size, `attributes`, muted, seat index, name | the avatar |
| `messageBuilder` | one chat line | `UTDMessageSlotData` (the line, the sender's `UTDMemberData`, `isMine`, `isSystem`) | the line, or null for the default |
| `memberBuilder` | one row of the member list | `UTDMemberSlotData` (the member, the moderation `actions`, `onTap`) | the row, or null for the default |
| `pageBackBuilder` / `pageFrontBuilder` | under / over the whole page | `UTDPageSlotData` (the local member, counts, room id) | a layer, or null |
| `emptyAreaBuilder` | the free area between the seats and the messages | `UTDPageSlotData` | a widget, or null |

Seat front and back layers are decoration: they do not receive taps, so the seat's own tap keeps working; put interactive widgets in
the container. Page-level slots rebuild when the members or the seats change, so their counts are live. With no slot set, a seat
is drawn exactly as before (no extra widget). `controller.memberData(identity)` gives the same `UTDMemberData` to any code of
yours. The room now provides the `UTDRoomScope` the default sheets read.

**Recipe: a badge next to a name.** Publish the badge as an attribute (`userInRoomAttributes: {'badge': 'star'}`), then draw it from
the slot that fits: under the name on a seat with `seatFrontBuilder`
(`seat.member?.attributes['badge']`), before the sender's name in a line with `messageBuilder`
(`line.sender?.attributes['badge']`), and in the list with `memberBuilder`. The three read one attribute, so a change of the
attribute changes all three. A complete room using every slot is in `example/lib/main.dart`.

## Upgrading from 3.x

The steps, the removed and the deprecated members, and the behavior changes are in `doc/upgrading-from-3.x.md` and the CHANGELOG.

## Mute one member's comments (4.5.0+)

Three things a host or an admin can do to one person: **mute his comments** (he stays in the room and hears everything; he cannot write), **remove him** (he can come back) or **ban him**. The member list has all three.

```dart
await controller.setParticipantChatMuted(identity, true);   // false to allow again
controller.chatMuted;            // ValueNotifier<bool>: the LOCAL user is muted (the chat capsule says UTDRoomStrings.chatMutedNotice)
controller.chatMutedIdentities;  // ValueNotifier<Set<String>>: who is muted now
controller.isParticipantChatMuted(identity);
await controller.kickParticipant(identity);
```

How it is enforced: the engine keeps the list (`POST /api/v1/rooms/:room_name/chat-mutes`, room metadata `_chat_mutes`, the server frame `_chat_mute`, and `chat_muted: true` in the token answer of the muted member). Chat travels between devices and the engine does not see it, so **the kit enforces it on every receiver**: a chat message whose sender (the identity the transport proved, never a field of the message) is muted is dropped; the muted member's device also refuses to send and the chat capsule tells him why. Strings: `muteChat`, `unmuteChat`, `chatMutedNotice`, `kickFromRoom` (optional, English defaults; `.ar()` has Arabic). An older kit ignores all of it and shows the chat as before.

## Controller API

`onControllerReady` gives you a `UTDRoomController` for programmatic control:

```dart
final c = controller;

// Seats
await c.seatController.takeSeat(0, c.localIdentity!);
await c.seatController.leaveSeat(c.localIdentity!);
await c.seatController.lockSeat(2, identity: c.localIdentity!);

// Why a take/move returned false because of the connection (null otherwise)
// code: 'connecting' (still dialing after the wait) | 'not_connected' (session ended)
final err = c.seatController.lastSeatError.value;
c.seatController.connectWait = const Duration(seconds: 8); // default

// Speak requests
await c.requestToSpeak();
await c.approveSpeakerRequest(requestId);
await c.inviteToSpeak(targetId, seatIndex: 3);

// Roles & bans (gated server-side)
await c.changeRole(targetIdentity: id, role: 'admin'); // OWNER-only (403 otherwise)
await c.banUser(id, reason: '…');                      // host/admin-gated

// Media
await c.mediaController.toggleMicrophone();

// Reactive state
c.seatController.seats;            // ValueNotifier<List<SeatState>>
c.seatController.pendingRequests;  // ValueNotifier<List<SpeakerRequest>>
c.activeSpeakers;                  // ValueNotifier<Set<String>>
c.participantsStream;             // Stream<List<UTDParticipant>>
```

### When the service is suspended (4.4.0)

When your project is suspended, the engine removes everybody in the room in the same moment and first sends each person
`{"type": "_removed", "reason": "service_suspended"}`. The kit ends the session, does **not** dial again (a new token is
refused until the project is active) and calls `controller.onBanned` once, like for any removal. The default room shows
"Service temporarily suspended" / «الخدمة متوقفة مؤقتًا». With your own UI:

```dart
controller.onBanned = (notice) {
  if (notice.isServiceSuspended) {
    showMyServiceSuspendedScreen(); // not a ban and not a kick: nobody is to blame
  }
};
```

The cause (balance, invoice, abuse) is never in the message: it stays private to your backend, so do not guess one in your UI.
A kit older than 4.4.0 shows the same event as a removal (nothing breaks).

### Seat actions while the connection is re-dialing

`takeSeat` and `moveSeat` wait for a `connecting` / `reconnecting` session for up to `seatController.connectWait`
(default 8 s) before asking the engine, so a brief network blip does not fail the tap. They still return
`Future<bool>`. When one returns `false` for a connection reason, `seatController.lastSeatError.value` tells you why:

| `code` | Meaning | `message` / `messageAr` | Retry? |
|---|---|---|---|
| `connecting` | Still connecting after the wait; the engine was not asked | Connecting… please try again / جارٍ الاتصال… حاول مرة أخرى | yes |
| `not_connected` | Session ended (disconnected / error); the engine was not asked | Not connected to the room / غير متصل بالغرفة | no, rejoin first |

Since 3.15.0 it also says what happened when the engine WAS asked:

| `code` | Meaning | Retry? |
|---|---|---|
| `conflict` | The engine answered 409 and it is a real refusal (seat taken, locked, someone got there first) | no, pick another seat |
| `timeout` | No answer in time, also after the kit repeated the request. The result is unknown; the kit resyncs the seats | yes |
| `engine_busy` | The engine answered 5xx or 429, also after the repeats | yes, shortly |
| `permissions_pending` | `takeSeat` returned `true`, the user is seated, but the microphone permission did not reach the media server even after the kit asked the engine to write it again. Clears by itself if it arrives later | wait, or leave and take again |
| `no_seat_grid` | The room has no seats (`seat_count` is 0): the engine closed the empty room and opened a new one when someone joined again, and nobody has called `setupSeats` for it yet. `onError` gets the same code (4.0.4+) | no, the host sets the seats up first |

The kit repeats a take / move / leave that got no answer or a 5xx (up to two more sends, inside 14 s), always with the
same `Idempotency-Key` header, so an engine that knows the header never does the work twice. The 14 s limit
caps the whole action: a repeat's network timeout is cut to the time left. 408 is repeated like a 5xx (the one 4xx that is). Older engines ignore the header; if the first send had
actually run and the repeat meets `409 Already seated`, a take counts that as success after confirming with the
seat list. A seat the host muted on purpose never reports `permissions_pending`.

**A room that was opened again has no seats (4.0.4).** The engine closes a room when it is empty (after the last user's session is gone for a while) and a later join opens a NEW room with the same name and `seat_count` 0. Every `takeSeat` is then refused with `no_seat_grid` until the host (or an admin) calls `seatController.setupSeats(...)`. Call it on **every** join as host, not only on the first one of the day; the kit never sets seats up on its own, because the grid (count, mode, policy) is the owner's decision. Other users get `no_seat_grid` on `onError` and should wait for the host. Leaving and joining again "fixed it" only because the host app set the seats up on that join.

`lastSeatError` is `null` after a success and after a refusal that has no code of its own (banned, role not allowed,
`Seat is reserved`). The constants are in `UTDSeatErrorCode`. The built-in seat sheet shows
`UTDRoomStrings.seatConnecting` for `connecting`.

**Permission dialogs.** The kit asks for the microphone (and, on Android, Bluetooth) only when you take a seat, only
after the room is connected, and only while the app is in the foreground. A dialog raised during the connect pauses
the app in the middle of the media handshake and the room can end up connected with no audio. If the app is in the
background when the take happens the dialog is skipped; publishing asks the OS by itself.

**Echo and call mode.** The kit keeps the speaker on the media audio profile on Android (`MODE_NORMAL`), like the
listeners: a room is never a phone call. This needs `utd_media_client ^2.10.0`.

## Minimize / PiP

Wrap your app with `UTDMiniPopScope` and mount `UTDMiniOverlayPage` at the root, then
configure minimize in `onControllerReady`:

```dart
onControllerReady: (controller) {
  controller.navigatorKey = navKey; // for default dialogs
  controller.minimize.configure(
    UTDMinimizeConfig(
      enableOSPip: true,
      onClose: () => myExitRoom(),
    ),
  );
},
```

## Layout modes

The package ships one default mode (`id: '3'`, 9 seats, 3×3). Register custom layouts via
`modes` and select with `layoutMode`:

```dart
UTDAudioRoom(
  layoutMode: 'party',
  modes: const [
    UTDRoomMode(id: 'party', seatCount: 8, rows: [[0,1,2,3],[4,5,6,7]]),
  ],
);
```

## Staying alive in the background

A voice room keeps working when the app goes to the background: the kit runs an Android foreground service (a low-importance
notification) while the user is in the room, as `mediaPlayback` while they listen and `microphone|mediaPlayback` while they are on the
microphone, and stops it when they leave. The limit is 10 hours in the background (`UTDForegroundServiceConfig.maxDuration`); then the
kit takes the user out of the room and calls `controller.onBackgroundLimitReached`.
It also stays up while the kit re-establishes a dropped session (stopping it there would make Android 14 refuse the restart from the
background), and goes with the recovery: when the recovery ends, or gives up, with the microphone off, it stops (the SDK keeps it 20 s
after a recovery so the microphone can come back first). The plugin's manifest entries are merged into your app automatically; an app
that targets API 34 must complete the foreground-service declaration in the Play Console or remove them with `tools:node="remove"`.
`UTDAudioRoomConfig(foregroundService: UTDForegroundServiceConfig(title: ..., text: ..., iconName: ...))` changes the notification;
`UTDForegroundServiceConfig.disabled` turns it off if your app has its own service. On iOS add the audio background mode. The
manifest, the runtime permissions, the Play Console declaration and a test checklist are in the SDK's
`doc/staying-alive-in-the-background.md`.

## SDK or UIKit?

 the same product on the same engine; pick by who draws the screen.

| | `utd_stream_sdk` (headless) | `utd_audio_room_kit` (this package) |
|---|---|---|
| You get | sessions, reactive state, actions; **no widgets** | `UTDAudioRoom` (a finished room screen), `UTDRoomController`, seat grid, chat, sheets, minimize / PiP |
| You build | the whole interface | only what you want to replace (config, theme, strings, builders) |
| Choose it when | you have your own design system, or no Flutter UI at all in the room | you want a working room in an afternoon and to restyle it |

They do not exclude each other: the kit runs on the SDK's logic. Since 4.0 the CONNECTION is the SDK's too (`UTDRoom`: the
dial and its budget, repeated-dial pacing, the engine's final answer, recovery after a drop, force-exit, de-duplication of
repeated deliveries). Recovery, user-token renewal, quality reports, seat actions and the speaker / ban / role / chat-lock
calls (`UTDRoomOps`) are the SDK's code; the kit adds the widgets, the media controls and its own HTTP stack. So behavior is the same in both, and a fix in the SDK reaches the kit.

**What stays your decision.** An app can use the SDK's `UTDStreamClient` for a call screen and this kit for the room,
and the kit's connection is reachable as `controller.session` (the SDK's `UTDRoom`). Do not run a SECOND SDK session
and the kit on the SAME identity in the same room: use that one session.

**Rooms and calls in one app.** The kit's room is always the media profile. If the same app also runs 1:1 calls (the SDK's
`UTDCallSession`), call `UTDAudioMode.prepare(UTDAudioProfile.media)` once at start-up, before anything touches WebRTC: the engine is
then the rooms', and each session still gets its own OS audio mode (a call `MODE_IN_COMMUNICATION`, a room `MODE_NORMAL`). See the
SDK README, "Rooms and calls in one app". `UTDAudioMode` is re-exported by the kit.

## Architecture

```
UTDRoomController
├── (real-time engine) — connection & lifecycle (internal)
├── UTDSeatController  — seat state (ValueNotifier) + speak requests
├── UTDMediaController — mic / speaker
├── UTDChatController  — data-channel chat
└── UTDMinimizeController / UTDPipController
```

Inside the controller the work is split into small classes, one job each (internal, not exported; the public getters and
callbacks of the controller are unchanged): `UTDRoster` (participants, roles, admins), `UTDMicTracker` (mute icons and
the recovery tick), `UTDSessionWiring` (engine signals), `UTDHostActions` (speaker flow, bans, roles, chat lock),
`UTDKitApis` (the API clients), `UTDTokenSource` (minting), `UTDInvitationFlow` (the invitation dialog and flow).

All state is exposed via `ValueNotifier`/`Stream`, so it integrates with any state-management
approach. See the **Quick start** snippet above for a minimal drop-in app.

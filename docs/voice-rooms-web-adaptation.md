# Voice rooms package — verification and web adaptation map

Package reviewed 2026-12-18: `feature-voice-rooms-1.5.201.zip`
(App Go `voice_rooms` 1.5.201). Verified by SHA-256 comparison, without
running any package or repository code. No secrets were found in the
package (environment variable names only); the zip itself is not committed.

## Verification result: already installed in mobile + Laravel

The package is **byte-identical to what `main` already contains**:

- `app/*` ≡ `mobile/*` (room feature, 12 shared components, native
  packages), `package:general` imports match `mobile/pubspec.yaml`,
  `RoomModule` is registered in `mobile/lib/src/app_modules.dart`, and
  assets/deps are already generated into `pubspec.yaml`.
- `server/*` ≡ `server/Modules/VoiceRooms/*` (`feature.json` and
  `signature.json` both at 1.5.201, same provider, routes, 112 migrations).
- 1,326 files identical; 2 PHP tests differ only by CRLF; zero
  Happy-live customizations inside the feature scope would be lost by a
  reinstall — and zero would be gained. Production-code change = none.
- The only new content is 439 Flutter test files under `app/test/`
  (273 Dart + 150 golden PNGs + 16 txt). 54 Dart tests import add-on
  features absent from Happy-live (charizma, lucky_gift, room_pk, cinema,
  family, vip, …) and would not compile as-is; importing the rest is a
  separate, optional test-curation project.
- Dependencies: wallet 1.26.1, profile 2.11.47, animated_media and Pusher
  are present; optional `vip` is absent but guarded
  (`FeatureCalls::call('vip.privilege_has', false, …)`).
- Stream engine is UTD Stream (`utd_audio_room_kit`, `UTD_STREAM_BASE_URL`),
  not Zego/Agora; Zego names are legacy jobs, Firebase is push-only.

## Why the package cannot be copied into the web track

- 410 of 505 Dart files import `package:general` (2,135 imports): the room
  code is fused into the mobile app base (theme, i18n, cache, network),
  while `frontend/` is package `happy_live` with Provider + callbacks and
  direct Arabic strings.
- 24 files import `dart:io` (uploads, `Platform`, local mic images) with no
  conditional imports — they do not build for Flutter Web.
- `utd_audio_room_kit`/`utd_stream_sdk` + a git fork of `flutter_webrtc`
  would add a second stream engine beside Agora; `webview_flutter_android`
  import blocks web builds; PiP/background service are mobile-only.
- `get_it`, `flutter_screenutil`, `easy_localization`, `hive` would each
  duplicate a mechanism `frontend/` already has (Provider, direct sizing,
  direct Arabic, `shared_preferences`).

Conclusion: transfer **ideas/experience**, rewritten in frontend style —
never copy files. The web room is already complete (Agora + Durable
Objects seats/chat + Worker/D1 gifts/wallet/PK/cannon) and ahead of the
package core in gifts, games centre, and audience policies. Note the
package contains only the room core + quick games; music/PK/cinema/emoji
add-ons are separate `of: voice_rooms` features not in this zip.

## What the web actually lacks (adaptation candidates)

| Candidate | Web state | Transfer route |
|---|---|---|
| Quick chat games (dice / rock-paper-scissors / lucky number) | Absent (games centre exists, no in-chat quick games) | **First round** — see below |
| Visual entrance banner per user | Text join message only | Overlay widget over existing join event; display only |
| Mic requests (raise hand / queue) | Seat invitations exist; request queue absent | State in `room_seats_hub.ts` Durable Object + accept permission |
| Synchronized room music | Local playback only, not synced | Broadcast playback state via Durable Object |
| Paid room, room categories/pin, paid pinned comment, chat tabs, visitor history | Absent | Product decisions; need D1 migrations + admin UI, built fresh in Worker |

Already present on web, do not replace: seat layouts and controls, mic
invites, chat with images/emoji, gifts + SVGA + global banner + cannon,
PK, moderators/permissions/bans, room level/experience/frames, password
lock, room settings and audience policies, background change, share link,
in-app minimize, reports.

## First web round: quick games in room chat (design)

- New `frontend/lib/room_interactions/` (pattern of `lib/pk/`):
  `room_interactions.dart` (kind/result model + pure display logic),
  `room_interactions_button.dart` (button + three tiles, `onPlay(kind)`
  callback), `room_interaction_result.dart` (chat result row), plus one
  pure-logic test. Material icons/CustomPaint only — **zero binary assets**
  (package icons include third-party art of unverified licence), zero new
  dependencies, no `pubspec.yaml` change.
- Worker: room chat is broadcast-only (not stored in D1), so no migration.
  Accept a closed-list `kind` (`dice|rps|lucky`) on
  `POST /api/v1/rooms/{id}/messages`, **generate the result server-side**
  (`crypto`) and broadcast it with the message — unforgeable, unlike the
  package's client-side result. Existing gates stay: active chat session,
  `whoChat` policy, bans, 1s rate limit.
- Wiring touches are small and named: optional `kind`/`value` fields in
  `frontend/lib/models/message.dart`; in `frontend/lib/pages/room_page.dart`
  an overlay button beside the room design preview, a send helper beside
  `_sendRoomMessage`, and one display branch in `_roomMessageItem`.
  `main.dart` and the room design preview file are not touched.
- Contract is backward compatible: messages without `kind` behave exactly
  as today. Verify with existing CI (`validate-flutter-web` analyze +
  build web; `worker-checks` typecheck + tests). Note: flutter tests are
  not currently run in CI.

## Server side decision

Laravel VoiceRooms stays **semantic reference only** for the web (permission
names, ban rules, level logic). Worker already covers every endpoint the
web room needs from the package core. Do not port UTD webhooks/tokens,
duplicate legacy endpoints, agency charging, or anything assuming
Pusher/Firebase. No cross-database sync for rooms; web source of truth is
Worker/D1 per `docs/dual-track-architecture.md`. Unifying user identity or
wallet between mobile and web would be a separate, larger project.

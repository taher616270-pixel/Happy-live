# Changelog

## 4.3.1

**The host's screen before Go Live, the camera button, and a stray Picture-in-Picture error.** Found on a Samsung on 2026-12-08 (Android logcat): before the live was opened the host saw the bottom bar, the chat and the chat input; the camera and microphone buttons froze the screen for about 0.7 s and, once, threw `UnexpectedConnectionState: cannot publish track when not connected`; leaving the room printed `IllegalStateException: setPictureInPictureParams: Current activity does not support picture-in-picture` three times.

* **The screen before Go Live is the preview only.** Camera preview, preparation buttons (microphone, camera, flip, effects) and Go Live. No chat, no comments, no speaker, people or request buttons. A viewer, a custom `headerWidget` / `messagesWidget` / `controlsBarWidget`, `showGoLiveButton: false` and `autoHostCamera: true` are unchanged. New: `UTDMediaController.isPreLive` (a `ValueNotifier<bool>`).
* **Before Go Live nothing is published.** The camera button mutes or unmutes the LOCAL preview track (no `getUserMedia`, no second capture; a camera that could not start is started by the same button), the microphone button changes only what Go Live will publish. Before 4.3.1 both buttons published a track while the host was still on the preview, so the room could hear a host who had not started, and Go Live then published a second camera. A preview muted on the screen goes live muted; a microphone switched off there stays off.
* **A Go Live that did not start the live keeps the host on the preview.** The Go Live button used to disappear even when nothing was published.
* **The camera and microphone buttons never throw.** A switch the connection cannot take (the room is not connected) is not tried, a refusal from the media client is logged, and `isCameraEnabled` / `isMicEnabled` keep their true value. Two quick taps are two switches, in order, for the camera and for the microphone; the camera, the microphone and Go Live share one line, so they are never published at the same moment (the Samsung log showed a camera and a microphone negotiating together and `Failed to publish track`). A microphone that fails to publish at Go Live leaves the live on and the button off.
* **New and off by default: `UTDLiveRoomConfig.keepCameraOpenOnMute` (also `controller.mediaController.keepCameraOpenOnMute`).** While live, switching the camera off only disables the track, so switching it on again is immediate (no camera re-open, no freeze). Default `false`: the camera closes when switched off, exactly as in 4.3.0 (its light goes off). Additive, nothing changes for an app that does not set it.
* **Picture-in-Picture:** leaving a room that never armed PiP (`UTDMinimizeConfig.enableOSPip` is `false` by default) no longer asks Android to cancel it; that call is what the system refused on an activity without `android:supportsPictureInPicture`. A room that did arm PiP still cancels it. With `enableOSPip: true` declare `android:supportsPictureInPicture="true"` on your activity (README).
* **Compatibility.** No API removed or renamed; the engine is not involved; works with `utd_media_client` ^2.14.0 as 4.3.0 did (`stopCameraCaptureOnMute` exists in it). Apps that call `startPreview()` themselves now get the same local-only camera and microphone buttons until `goLive()`; an app that wants a published microphone before Go Live must call `setMicrophoneEnabled` after `goLive()`.
* **Upgrading from 4.3.0:** nothing to change. To remove the freeze on the camera button set `keepCameraOpenOnMute: true`. If you pass your own bar and want it to follow the preview, read `isPreLive`.
* Docs: README section "Before Go Live, and the camera button (4.3.1+)".
* Tests: `test/prelive_media_test.dart`, `test/prelive_screen_test.dart`, `test/pip_disarm_test.dart`.

## 4.3.0

**The kit knows when the service is suspended.** When a project is suspended (the free minutes and the wallet are used up, or the balance is below the limit) the engine removes everybody in its rooms in the same moment and first sends each person `{"type":"_removed","reason":"service_suspended"}` (engine guide, "The service is suspended"). Until now the kit showed a removed user the ban dialog. Now:

* **`UTDBanNotice.isServiceSuspended`** is true for it (the notice reaches `controller.onBanned` once, as for every removal; its `source` is still `UTDBanSource.disconnect`, so no enum value is added and a `switch` over it keeps compiling). `UTDBanNotice.fromRemovedMessage(data)` builds the notice from the whole message.
* **The default dialog says "Service temporarily suspended" / «الخدمة متوقفة مؤقتًا»**, in English and Arabic, and nothing about why: no balance, no invoice, no provider name.
* **No redial.** The removal stops the recovery (as for a kick): no token is minted and no room is dialed until the app joins again by itself; a new token is refused by the engine while the project is suspended.
* **A viewer is not also told "the live ended"** when the host is removed in the same moment as the viewer.
* **Older kits and older engines.** Additive: an engine that does not send the reason is unchanged; a kit older than 4.3.0 shows the removal as it did. The dependency floor of `utd_media_client` is `^2.14.0` (see "Upgrading from 4.1.0" below).
* Docs: README section "When the service is suspended (4.3.0+)".
* Tests: `test/service_suspended_test.dart` (including `_removed` from the wire to `onBanned`).

### Upgrading from 4.1.0 (4.2.0 and 4.3.0 are released together)

* **What changed under you.** (1) Closing the app can take the user out of the room at once (4.2.0, `leaveSeatOnAppKill`). (2) The Android foreground service runs while the user publishes (4.2.0, `foregroundWhilePublishing`). (3) A suspended project is its own notice (4.3.0, above). Only (3) is on for everybody, and it needs no code.
* **What stays as it was: both 4.2.0 features are OFF by default.** `UTDLiveRoomConfig.leaveSeatOnAppKill` and `UTDLiveRoomConfig.foregroundWhilePublishing` default to `false`, so an app that upgrades from 4.1.0 gets no foreground service, no "You are live" notification and no new Play Console declaration unless it turns them on. Turn them on with `UTDLiveRoomConfig(leaveSeatOnAppKill: true, foregroundWhilePublishing: true)` (or `controller.leaveSeatOnAppKill = true`, `controller.foregroundWhilePublishing = true`).
* **What is optional: both features above.** The immediate leave on app kill works best together with the foreground service on Android (the service is what stays alive for a few seconds after the swipe); without it the media server's timeout (about 20 s) still applies as before.
* **The dependency floor moved: `utd_media_client` `^2.13.0` -> `^2.14.0`.** The kit's code calls `UtdmForegroundService.armLeave` / `disarmLeave`, which exist from media client 2.14.0, so the kit does not compile against 2.13.x even with both features off. It is still a 2.x release (no major bump, no API removed): run `flutter pub upgrade`.
* **Rotation.** If you turn `leaveSeatOnAppKill` on, give your Android activity the full `android:configChanges` (orientation, screenSize, uiMode, ...) so a rotation or a dark-mode change does not destroy and rebuild it; the kit reads `detached` as a close. Not yet tried on a device with rotation.

## 4.2.0

**Closing the app takes the user out of the room at once.** Until now a user who closed the app (swipe away from the recent apps) stayed in the room for about 20 seconds, and a guest kept the stage tile that long, because the media server only notices a dead connection after its own timeout. The kit now acts on the lifecycle state `detached` (Android: the task was removed and the activity destroyed): it sends the leave frame and, for a guest on the stage, releases the stage seat by REST, both started in the same turn. The host only disconnects: the live is not ended by this, the engine's host-left window decides, as for any host that drops.

* **Default off (4.3.0 change; an app upgrading from 4.0.x / 4.1.0 keeps its behavior).** Switch it on with `UTDLiveRoomConfig(leaveSeatOnAppKill: true)` (same name and meaning as in `utd_audio_room_kit`) or `controller.leaveSeatOnAppKill = true`.
* **What does NOT take the user out:** `paused`, `inactive`, `hidden` and `resumed` (background with the sound on, a phone call, a locked screen, Picture-in-Picture), and a weak network (the session resumes or redials as before).
* **Not guaranteed.** On iOS the system may end the app without delivering `detached`; on Android it is delivered when the activity is destroyed with the engine (a swipe-away usually, a kill of the process never). When it is not delivered, the media server's timeout (about 20 seconds) still frees the user, as before.
* Tests: `test/leave_on_app_kill_test.dart`.

**The foreground service can run while the user publishes (Android), opt-in: `foregroundWhilePublishing: true`.** The live kit never started the media client's foreground service. Now it does, only while THIS user publishes: the host, or a guest on the stage. It starts when he can publish and the room is connected, and stops when he comes off the stage or the connection ends. A **viewer has no service and no notification**. Two reasons: Android 14+ requires a foreground service of the microphone/camera type for them to keep working with the app in the background, and the service is what stays alive for a few seconds after the user swipes the app away, so the kit can send the engine's leave request (`POST /api/v1/rooms/{room}/leave`, armed with the newest bearer on every renewal) and the user's seat and picture go away at once instead of after about 20 seconds. Needs the `utd_media_client` release that has `UtdmForegroundService.armLeave` and the engine route; an engine without it answers 404 and the old timeout applies.
* **What you may notice:** the host and a guest on the stage see a notification ("Live" / "You are live") while on air; it is the system's requirement, not a choice of the kit; the two lines are `UTDLiveRoomConfig.foregroundTitle` / `foregroundText`. A drop and its recovery keep the service; a start the system refuses (Android 14+ from the background) is tried again at the next change of state. The notification channel is low importance (no sound, no pop-up).
* **The bearer must carry the device (`did`).** The engine's leave route accepts a token with a session (`sid`), or one without a `sid` whose `did` is the device of the live session of the same identity. A token your server mints with the `device_id` the kit sends in the request has the `did`; a server that drops `device_id` when it forwards the request gets a 401 `session_required` from the leave route (handled quietly: the media server's timeout applies, as before). Forward the whole `request.toJson()['body']`.
* **Turn it on** with `UTDLiveRoomConfig(foregroundWhilePublishing: true)` or `controller.foregroundWhilePublishing = true`; leave it off (default) if your app runs its own foreground service.
* **Measured** on one Samsung (Android 17), project 88, live rooms, the app's task removed with `am stack remove`, final code against the same kit with the service switched off: the host's exit from the room 1.6 s instead of 23.5 s and the stage empty at 1.6 s; a guest on the stage 1.8 s instead of about 21 s; a viewer unchanged (about 21.6 s: a viewer has no service, by design). **The live itself is not closed at once:** the engine keeps the host's window (20 s by default, per project) after the host leaves, so the live closed 27.1 s after the removal instead of 49 s. Not measured: the camera in the background (the service has the microphone and media-playback types only), the stage-empty moment of a guest in seconds, other phones, a release build, iOS (no such moment there).
* The engine's leave route itself was exercised on project 88 with real tokens, not on a device: a room token (with a session), a light renewal from the same device (no session, 200), a renewal from another device or without a device id (401 `session_required`, the old behavior applies), a redial, and a call. The kit's own measurement above used a fresh room token.
* Needs `utd_media_client` 2.14.0 (now the floor of this kit) and the engine's `POST /api/v1/rooms/{room}/leave`; an engine without it answers 404 and the old behavior applies.
* Tests: `test/foreground_while_publishing_test.dart` (the default is false).

## 4.1.0

Two changes: a fix for a guest tile that stayed after the guest left, and the camera frame rate with video effects.

**Fix: a guest who leaves the room leaves his tile on every screen at once.** No API is added, removed or changed by this fix.

* **What was wrong.** The list of people dropped a person the moment the connection reported that he left, but his tile on the stage waited for the engine's `_stage_update`. When that message was late (an app closed or a network lost is only seen as gone after the connection's grace time) or lost, the picture of the guest stayed on the other screens until some other stage change happened.
* **What it does now.** When a participant leaves, the kit empties his guest tile on this screen at once. A `_stage_update` that was sent before the engine saw the leave, and still lists him, does not bring him back. When he joins the room again the tile follows the engine as usual. After a reconnection the stage read from the engine replaces this. While this device's own connection restarts (the media client then reports everybody as gone and back), nobody is emptied. The local user is never emptied by this, and the host's own leave still goes through the grace window (the live does not end at once), as before.
* **Works with the engine of today and with older ones** (the engine's own cleanup and its `_stage_update` are unchanged).
* Test: `test/stage_leaver_clears_seat_test.dart`.

**Camera frame rate with video effects (Android).** Needs `utd_media_client` 2.13.0 or newer (the dependency is now `^2.13.0`; run `flutter pub upgrade`).

* **When the app sets `UTDLiveRoomConfig.buildVideoProcessor` (video effects), the camera now asks for `CameraFrameRateMode.balanced`:** a minimum of 24 fps, so a dim room no longer drops the camera to about 16 fps while the effects run (measured on a Samsung SM-A175F: 16 fps before, 25 fps with the mode). The cost is a noisier picture in weak light. On a phone whose camera lists no 24 to 30 range the camera gets a fixed 30 fps. It applies to every camera the kit opens: the host preview, go-live, a guest's seat, a reconnect. Other platforms ignore it.
* **No behavior change without effects:** with no `buildVideoProcessor` the mode stays `auto`, exactly as in 4.0.x.
* The capture is still capped by the quality tier's frame rate, but the camera range now starts at 24 fps, so with effects the camera may produce more frames than the encoder keeps (the surplus is dropped).
* New static `UTDRoomManager.cameraFrameRateMode(bool hasEffects)` says which mode the kit asks for.
* `kitVersion` reports 4.1.0.

### Upgrading

Run `flutter pub upgrade` so the app resolves `utd_media_client` 2.13.0 (the new minimum). Nothing else needs to change in your app: the guest-tile fix is automatic, and an app that uses no effects keeps the old camera behavior.

## 4.0.4

**Security fix: the internal messages of the engine and the roles of the participants are now verified as coming from the server. Upgrade recommended.** A patch on 4.0.3: no API is added or removed. The 3.x line has the same fix in 3.12.1. 

What you may notice:
* The message types that start with `_` are reserved for the engine and are accepted from the server only. The only message of this family a participant may send is the live host's `_live_ended`, and only when he is the host your app gave the controller as `hostIdentity` (without one, the host-disconnect detection ends the live, as before). If your app sends its own message types that start with `_` from one participant to the others, **rename them** (a type that does not start with `_` is not affected).
* The role of a participant (host, admin) comes from the engine: the `GET participants/by-role` list and the `_role_change` message. It is not read from the participant's own data. When a participant claims host or admin, `getParticipantRole` answers `null` (unknown) until the engine has answered, usually within a few seconds; a device whose question fails asks again a few times, and the number of questions a device asks is bounded. Somebody in the room the engine said nothing about has the role `audience`, as before. Guest and visitor roles are not read at the join any more: they follow the `_role_change` messages, so somebody who enters the room after a role was granted does not show that badge until the next `_role_change` (or, for host and admin, until the engine's list is read). An answer of the engine that was made before a later `_role_change` is not used for the participant that message was about, and the local user's own claim is asked outside the limit on questions.
* Needs an engine that answers `GET participants/by-role` to a participant's token (the engine of today does). An engine older than the one that stamps the sender on the messages an app's user sends through REST `send-data` cannot tell those from the server's: keep `send-data` away from end users there. Apps on older kit versions stay exposed until they upgrade.
* Tests: `test/security_regression_test.dart`, `test/reserved_frames_and_roles_test.dart` and `test/role_seeder_test.dart`. `test/participant_registry_scale_test.dart` and `test/room_lifecycle_scale_test.dart` changed: they asserted that a participant's own data is a role.

## 4.0.3

A release on 4.0.2 with one behavior addition (below, the kick) and the wording: **no API removed, no new requirement** (`utd_media_client ^2.12.0` as 4.0.2). The comments and the documentation text of the kit no longer use the vocabulary of any one app (gifts, levels, VIP, an app's name): they say what the code does in neutral words (a contribution, a badge, an app event). The old attribute names that older rooms still send (`fr`, `frt`, `ncolor`) are still READ, as before, by `attribute_keys.dart` and the models; only the sentences that described them changed. The README now says the current version in Installation (`^4.0.3`) and that **no `flutter_webrtc` override is needed** any more (since `utd_media_client` 2.12.0; an existing override keeps working), with the one repository line some apps need; `dart doc` gives **0 warnings** on the public API (16 doc references and the library comment fixed). Checked by the stream dictionary script (0 findings for this kit, PK battles excepted). The repository now runs that script on every push and pull request (`tool/stream-dictionary/`, `.github/workflows/stream-dictionary.yml`, not part of the published package): it must find zero.

* **A user the host removes is told so: "Removed from the room".** The engine now sends `{"type":"_removed","reason":"kicked"}` just before it removes a user (a kick). Until now the user saw the ban dialog ("You have been banned"), because a removal says nothing about the reason. New: `UTDBanNotice.fromRemoved()` / `UTDBanNotice.isRemovedByHost` (the notice keeps `source == UTDBanSource.disconnect` and has `reason == 'kicked'`, so a `switch` over `UTDBanSource` does not change), `UTDSeatController.onRemoved`, and the built-in dialog says "Removed from the room" / «تمت إزالتك من الغرفة». A removal with NO reason (an engine that does not send `_removed`) now waits `UTDRoomController.removalReasonGrace` (1.5 s) for the message before the old fallback dialog, so the reason is not lost to a message that lands after the removal. Works with an engine that does not send `_removed` (the fallback as before, 1.5 s later; `leave()` and `dispose()` cancel it, so a user who has left is never told he was removed). Test: `test/removed_by_host_test.dart`.

## 4.0.2

Needs `utd_media_client ^2.12.0`. No Dart API of the kit changed and no code change is needed in your app, but **two things change on a device and one change in your Android build files is needed** (the third point). Read it before you upgrade.

* **The music player (Android): in the API only, this kit has no Music button.** `utd_media_client` 2.12.0 brings `UtdmMusicPlayer` (load, play, pause, seek, the two volumes); a live app that wants to play a song can call it itself. The kit adds no button, no sheet and no option for it, and nothing changed in its behavior. The audio room kits (`utd_audio_room_kit` 3.18.0 and 4.1.0) have the button. If your live app plays a song through the API while the host is muted, know that `utd_media_client` 2.12.0 then does not tell the media server the mute (a muted track would stop the song) and the live kit does not read the room's `utd.mic_state` message: the host's mute shows on the host's own screen only, and no microphone sample is sent until unmute.
* **Echo cancellation and noise suppression are now UTD Stream's own, on every Android device.** `utd_media_client` 2.12.0 builds the Android app with the UTD audio library (`io.utdstream:rtc`) instead of the stock WebRTC one: the AI noise suppression, the software echo canceller and the music mode come from our library, and they no longer need a fork of `flutter_webrtc`. Nothing to call. How to check that an app has it: `UtdmAudioProcessing.aiNsState()` answers a number instead of null. (iOS is unchanged in this release.) Not measured on a handset by this release's tests: the numbers are in the `utd_media_client` 2.12.0 changelog.
* **The server's kill switches are kept for the next time the app is opened.** The token answer's `audio_profile.disabled_trials` (a list; every element exactly `UTD-<Name>/Disabled/`, for `UTD-AiRes`, `UTD-AiNs`, `UTD-MuteKeepsMic`, `UTD-MusicPlayer`, `UTD-RouteRealign`) is read from every answer (join, renew, redial), filtered (anything that is not exactly that shape is dropped, at most 16) and kept on the device (`shared_preferences`, key `utd_disabled_trials`). This kit builds the audio engine when the controller is created, before any token, so the lock cannot reach the engine of the process that received it: **it starts the next time the app is opened** (the kept list goes into the engine's field trials, and beats any default or `Enabled` value). An answer with no list, or with no `audio_profile` at all, clears it (the engine's contract: no field means no lock). **During a staged deploy of the engine, an answer from an older node that does not send the field lifts the lock until the next answer from a newer node.** The engine build waits for that read (a few milliseconds). A project that sends none changes nothing.
* **After the sound moves between outputs (Bluetooth, a wired headset or the speaker), the echo is much shorter, because the echo canceller learns the new path again.** (audio library patch 0019, `UTD-RouteRealign`.)
* **When the sound moves to the earpiece, the microphone is lowered for about 4 seconds** (the same re-learning). The server can switch both off with the field trial `UTD-RouteRealign/Disabled/`; it is read when the audio engine is built, so it applies to the next room, not to one already open. **Not measured yet on a real Bluetooth device** (the numbers are from wired and speaker routes), so a Bluetooth headset may behave differently from what is written here.
* **Removed (internal, not public API):** `UTDAudioMode.builtInPlatformEchoCancellerModels`, `UTDAudioMode.extraPlatformEchoCancellerModels`, `UTDAudioMode.usePlatformEchoCanceller` and the `preferPlatformVoiceProcessing` argument that was passed to `UtdmClient.initialize`. UTD Stream's own echo canceller and noise suppression now run on every handset with no exception (owner decision 2026-11-23), so an app has no choice of the device's canceller any more. `UTDAudioMode` is not exported by this kit (an implementation class in `src/core/audio_mode.dart`). **Upgrade step: only an app that imported `src/core/audio_mode.dart` itself (an implementation import, not part of the public API) and used any of them must delete those lines.** The only built-in entry was the Redmi Note 9 (`M2004J7AC`), which now runs ours too. `UTDAudioMode.aecPath` always reports `software`.
* **Mute now works like ZEGO's `muteMicrophone`.** A mute keeps the microphone capture open and sends silence, so an unmute is instant, it cannot fail while the microphone is opened again, and the echo canceller keeps learning. The capture is really closed only in two cases: the user leaves the room, or the user is muted **and the app goes to the background** (the system microphone indicator goes off); when the app comes back to the foreground the capture is opened again, still muted. Before, every mute stopped the capture and every unmute started it again (slower, and it could fail). This is how `utd_media_client` 2.12.0 mutes, for everybody: the kit has nothing to do with it and there is no option for the app to choose the old mute (only UTD Stream can go back, from the server). The system microphone indicator stays on while the user is muted in the foreground: say so in your privacy policy and in the Play Store Data safety form. In a live room the camera is not affected: only the microphone capture follows this rule (see Known limit for a PK battle).
* **Known limit:** after the app comes back from the background while the user was muted, the first unmute can bring a short echo (under a second): the echo canceller has not finished learning again. **During a PK battle:** the home microphone is shared with the opponent's room; a user who is muted and sends the app to the background may keep the system microphone indicator on, because the opponent-room sender still holds the track. This is read from the code and not measured on a handset.
* **Android build: add one repository line to your app.** The plugin downloads the audio library from `https://maven.udt-stream.com/`. It adds the repository and replaces the stock dependency by itself, but **a Flutter app cannot use `RepositoriesMode.FAIL_ON_PROJECT_REPOS`**; with `PREFER_SETTINGS` add the `exclusiveContent` block shown in the `utd_media_client` 2.12.0 changelog to `settings.gradle`. The first build downloads about 53 MB (all four ABIs; the APK keeps the ABIs it targets). The native library inside the APK is now `libutdstream_rtc.so`; an app that names the stock library file in ProGuard rules or scripts must follow. `compileSdk` is 36 (an app on the current Flutter already needs it).
* **Upgrade from 4.0.0 or 4.0.1:** `flutter pub upgrade utd_live_room_kit` (`utd_media_client` moves to 2.12.0; the kit asked for `^2.9.9` before). Nothing else, unless your build closes its Gradle repositories (the previous point).
* Tests: `test/aec_path_test.dart` changed (no per-model choice of canceller); the rest of the suite is unchanged. The mute and echo changes themselves are tested in `utd_media_client` 2.12.0.

## 4.0.1

Patch on 4.0.0. No API change.

* **The token of a redial is marked `rejoin`.** Since 4.0.0 `UTDTokenRequest.rejoin` was documented as "true on a redial" but the kit never set it, so a `tokenProvider` that caches or replays a token could not tell a redial from the first join. A redial after a drop now asks your provider with `request.rejoin == true` (forward `X-UTD-Reason: rejoin` to the engine): **mint a fresh token for it; do not reuse the one of the first join** (the media token can have expired during the outage). Renewals of the user token are not marked.

## 4.0.0

**Breaking: tokenProvider is required; app_key minting removed.** The token comes from ONE place, your server. The kit holds no app key and has no call that mints with one. A project still on the old way stops joining until it updates (the engine refuses it; there is no grace period). Upgrade guide, with the endpoint to build on your server and an example: `doc/upgrade-4.0-token-provider.md`. Everything else of 3.11.x is unchanged.

* `UTDLiveRoom(appKey:)` is removed; `UTDLiveRoom(tokenProvider:)` is **required** and takes a `UTDTokenRequest` (`Future<UTDTokenResponse> Function(UTDTokenRequest)`, the new typedef `UTDTokenProvider`). A provider that fails no longer falls back to minting with the app key: its own error is the join's error.
* `UTDRoomController(tokenProvider:)` is **required** at construction (without a provider nothing could join, redial or renew); `controller.tokenProvider` is no longer nullable. `controller.initApi(appId:, engineBaseUrl:)` no longer takes `appKey` or the token host `baseUrl`; `controller.appKey` is gone.
* `controller.generateToken(...)` is removed. `controller.requestToken(...)` (same arguments) asks YOUR `tokenProvider` and applies the answer; it mints nothing. A redial and a renewal ask the provider again with the same arguments.
* `UTDTokenRequest` (public): what the kit needs from your server. `request.toJson()` is what to send to your server (`kind`, `rejoin`, the engine `path`, the engine `body`); `toTokenBody()` and `engineHeaders` are the engine call. `UTDTokenApi` and `UTDApiClient.defaultBaseUrl` (the token host) are removed; `utdTokenErrorFromResponse(status, body)` turns the engine's refusal that your server forwards into the kit's exceptions (a ban, a suspension, a service not enabled, a rate limit), so a final answer still stops the kit's loops.
* **New: `UTDTokenDeniedException`**, a way for your `tokenProvider` to say "no, and do not ask again" without any screen. The kit asks once, does not retry, does not redial, shows no ban dialog and no error screen; the widget reports it through `onConnectError` (when set) and `onError` with your `code`, and leaves the room when there is no `onConnectError`. `UTDBannedException` stays what it was (the ban flow).
* `UTDRoomController.warmForRoomList` loses `tokenBaseUrl`, and `UTDConnectionPrewarm.prewarmTokenHost` is removed: the device no longer calls a token host, so the warm-up covers the RTC edge only.
* An answer without a media token or url is the join's error (`UTDTokenException`), not a dial.
* Tests: `test/no_app_key_test.dart` fails if any file of `lib/` names an app key, `X-App-Key`, `generateToken`, a token host or the app-key fallback, and if any request carries `X-App-Key`.

## 3.11.2

Patch on 3.11.1. No API change, nothing to do on your side.

* **When the engine refuses the app_key mint (`403 appkey_identity_mint_disabled`) the error now says what to do:** "Update to utd_audio_room_kit 4.0 / utd_live_room_kit 4.0 and give the kit a tokenProvider that asks your server for the token", with the upgrade guide link, and the kit does not ask again. In 4.0 the app_key mint is gone and the engine closes it for every project: this is the notice for apps still on 3.x.

## 3.11.1

Patch on 3.11.0. One parameter added (`UTDLiveRoomConfig.requestPermission`), nothing removed or renamed. Same dependencies as 3.11.0.
Upgrading from 3.11.0 needs no code change.

* **Fix: asking to go on stage, or starting the camera, no longer throws `PlatformException(PermissionHandler.PermissionManager, A
  request for permissions is already running)`.** `permission_handler` runs one request at a time. When your app asked for a permission
  of its own (Bluetooth or notifications when the room opens, for example) at the moment the viewer tapped "request to go on stage" or the
  camera button, the kit's request failed and the exception came out of `requestStage` (the viewer's request never reached the host).
  Now a failed request is logged and the call goes on as if the prompt had been skipped (the operating system asks again when the
  microphone or camera is used). For the camera, a request that failed counts as not granted, as a refusal did before. The kit's own
  requests also wait for each other, one at a time across every controller of the kit.
* **New: `UTDLiveRoomConfig(requestPermission: ...)`** (and `controller.seatController.requestPermission` /
  `controller.mediaController.requestPermission` without the widget). Give the kit your app's permission requester, a
  `Future<PermissionStatus> Function(Permission)` (`UTDPermissionRequester`), and the kit's microphone, Bluetooth (Android) and camera
  requests go through it, so they wait in your app's queue. The kit calls it only for a permission whose status is still `denied`, one
  permission at a time. Not given: the kit asks by itself, as in 3.11.0. See the README, "Config".
  * Your requester must complete: the call waits for its answer. The kit's next permission request waits for it at most 60 seconds, then
    goes ahead.
  * The type uses `Permission` and `PermissionStatus` of `permission_handler`. A later major version of `permission_handler` will come with
    a new major version of this kit.
* **Docs:** the 3.11.0 notes said "not yet published"; 3.11.0 is on pub.dev.

## 3.11.0

Join latency. Additive API; the one behaviour change is the first dial's signal budget (below). Needs
`utd_media_client ^2.9.9` as before. The live kit had no pre-warm before this version.

* **Room list warm-up: `UTDRoomController.warmForRoomList()` / `stopWarmingRoomList()`.** Call the first when the
  rooms list appears (again on refresh: it only extends the window). It warms DNS + TCP + TLS of the token host and
  of the RTC edge, renews that every 12 s while the list is up, and stops by itself after 45 s without another call,
  on `stopWarmingRoomList()`, or when the app leaves the foreground. HEAD requests only (no token, no room, no
  participant). Safe to call from `main()` before `runApp` and never throws. `rtcUrl:` names the edge on a first
  launch; the edge of the last join is remembered across launches and wins. The same host is not warmed twice
  within 10 s; concurrent calls share one request.
* **The warm-up and the API clients now share one `HttpClient`** (`UTDApiClient.sharedHttpClient`, as in the audio
  kit), so the connection warmed from the list is the pooled one the token POST reuses. It is never closed by a
  client's `dispose()`. A `Dio` you inject keeps its own transport.
* **`UTDLiveRoom` warms the remembered RTC edge while the token request is in flight**, as the audio kit does.
* **First dial gives up at 4 s per phase (was the SDK default of 10 s); every retry keeps exactly what it had
  before: the SDK defaults, 10 s per phase and 20 ms debounce** (`UTDConstants.rtcFirstSignalTimeout`,
  `rtcSignalTimeout`). Slow networks therefore lose nothing on the retries. Trade-off: a first dial whose single
  phase takes 4-10 s on a very slow network now fails and is retried instead of finishing. The first dial is not
  raced against a second one: both would carry one identity and the engine evicts the older participant.
* **`UTDJoinTimeline`**: one `[JOIN_TT] summary room=<id> tokenReq=..ms tokenResp=..ms dial1=..ms connected=..ms`
  line per join; off in release unless `UTDJoinTimeline.enabled = true`; `UTDJoinTimeline.sink` redirects it.
* **Name colour key is now `ncolor`.** The engine accepts participant-attribute keys of at most 8 characters in what the server writes, and `name_color_name` is 15. The kit publishes `ncolor` (a `name_color_name` entry in `userAttributes` / `updateSelfAttributes` is renamed on the way out; an explicit `ncolor` wins) and reads `ncolor`, falling back to `name_color_name`, so peers on older kits still show their colour. New getter `nameColorName` on `UTDParticipant` and `SeatState`, and `UTDAttributeKeys`. `fr`, `frt`, `avatar` and `name` are unchanged. Apps that read `attributes['name_color_name']` directly should switch to `nameColorName`.

Upgrading from 3.10.0: no code change is needed and nothing was removed. To get the faster join, call
`UTDRoomController.warmForRoomList()` when the rooms list appears and `stopWarmingRoomList()` when it closes. The
one visible change without that call: the FIRST connection attempt of a join now gives up after 4 s per phase
instead of 10 s and is retried at once with the previous budget. If your users are on networks where one phase
regularly takes 4 to 10 s, stay on 3.10.0 until you have measured with `UTDJoinTimeline`.

## 3.10.0

**New, additive: a stable error-code catalog and an `onError(code, message)` callback.** Nothing that
existed changes meaning: no exception type, status code or message the kit produced before is different, and
an app that ignores all of this behaves exactly as on 3.9.0. Needs `utd_media_client ^2.9.9` as before.

What is new:
* `UTDErrorCode`: every code in the engine's Error Reference (section 20 of the integration guide), spelled as
  the engine sends it, plus `network_error` (no HTTP response at all) and `unknown`.
* `utdErrorInfo(code)` returns a `UTDErrorInfo`: `message(lang)` (safe for the end user), `hint(lang)` (for
  the developer), `action` (`fixIntegration`, `retryWithBackoff`, `doNotRetry`, `refreshToken`,
  `contactSupport`) and `retryable`. `lang` is `en`, `ar` or `hi`; anything else gives English.
  **Hindi currently answers in English**: the Hindi texts are written but not yet reviewed by a Hindi speaker,
  and `UTDErrorCatalog.hindiReviewed` stays `false` until they are.
* `utdErrorCodeOf(error)`: the stable code of any error the kit raised, `unknown` when it carried none.
* `UTDLiveRoom(onError: (code, message) { ... })`: called IN ADDITION to `onConnectError` (never instead of it) when
  the room fails to connect, and with `user_banned` when the user is banned. `message` is the catalog text in the
  app's locale. Look the code up with `utdErrorInfo` for the hint and the action.
  An exception thrown by your `onError` is caught and logged; it never stops the kit's own retry/exit UI.
  A ban is the one exception to "`onError` comes alongside `onConnectError`": a banned user gets `onError('user_banned', ...)`
  and the ban dialog, and `onConnectError` is NOT called for it (exactly as in 3.9.0).
* `UTDProjectSuspendedException.reason`: the cause (`balance_exhausted`, `unpaid_invoice`, `manual_admin`,
  `abuse`) when the engine sent one. The engine sends it only to a request that proved the project's Server
  Secret, so a build running in your app normally sees `null`. Never show it to an end user.

What changes in behaviour, stated precisely:
* `project_suspended_balance|unpaid|manual|abuse` are treated as the suspension they are: a
  `UTDProjectSuspendedException`, terminal, with the same end-user text. Before, an engine that sends them
  would have been classified as an ordinary 403.
* A refusal that carries one of the codes new in the catalog and that no retry can fix (`invalid_credentials`,
  `missing_credentials`, `client_secret_disabled`, `invalid_parameter`, `device_id_required`, `room_full`)
  now stops the redial instead of backing off forever (`origin_not_allowed` and `feature_not_enabled` are not in that list: a 403 was already final for them). Codes the kit already handled
  (`token_expired`, the 403 family, ...) behave exactly as before. Rate limits (429) and 5xx stay
  retryable, with ONE exception: `max_concurrent_rooms` and `max_concurrent_recordings` now stop the redial
  (the engine and the catalog say do-not-retry: they only clear when the user ends another room, so redialing
  on a schedule can never succeed and only adds load). Every other 429, including the generic `rate_limited`,
  keeps backing off. `rate_limited` and `media_update_failed` (502, retry after a short backoff) are in the catalog.
* **Intended change from 3.9.0: three more codes stop the redial instead of retrying.** `session_superseded` (401, another
  device took the session), `idempotency_key_reused` (409) and `missing_room_or_user_id` (422) were retried with backoff in
  3.9.0, but the engine's Error Reference says do not retry them (retrying cannot succeed and only adds load). They are now
  final like the six codes above. The error still arrives as the same exception type with the same `code`, and `onError`
  receives it. An engine that sends no `code` is unchanged.
* Engines that predate the codes send no `code`: nothing changes, the legacy text fallback still applies.

Upgrading from 3.9.0: bump to `^3.10.0`. Nothing else is needed. To use the codes, pass `onError` and branch
on `code`, never on the message text (it is translated and can be reworded). The engine side of the table is in
the integration guide, section 20.

## 3.9.0

* **New, additive: a user the server banned from writing is silent in the room, and every chat message
  now says who the room can prove sent it.** Everything that existed keeps its meaning; what is new is listed here, and the
  ban applies on top of anything an app configured.

  What is new:
  * `UTDChatMessage.senderIdentity` (nullable): who the ROOM proved sent the message. For a message a participant
    published and the SDK resolved, that is the identity the transport authenticated, and a `_sender` inside
    that payload is ignored (only in that case, because only then does the kit know who the sender is). For a
    frame with no participant (a user's REST `send-data`, which the engine stamps) it is the `_sender` the
    engine wrote. `null` means the room has no proof of a sender, which is what a message from your own backend
    looks like. It is not part of the wire payload and `fromJson` never reads it. `senderUserId` is untouched:
    still exactly what the sender wrote, so an app whose room identity differs from its user id (`user_123` vs
    `123`) keeps reading the id it always did. `UTDDataFrame.verifiedSender` exposes the same value on the raw frame.
  * `UTDChatController.canReceiveChatFromSender(senderIdentity, senderUserId)`: a new, extra incoming gate that is
    given both ids.
  * The backend can list identities that may not write in the room's metadata (`_chat_bans`, written through
    the engine's `PUT /rooms/:name/chat-bans`, server secret only). The kit drops chat from a listed sender,
    host included, refuses to publish for the local user while he is listed, and exposes
    `UTDRoomController.chatBanned` (a `ValueNotifier<bool>`) so the composer can disable itself.
  * `UTDChatBanList` is exported for apps that want to read the list themselves.

  What does not change: `senderUserId`, the message wire format, and the behaviour of any room whose backend never
  writes `_chat_bans` (the list is empty and nothing is dropped).
  **`UTDChatController.canReceiveChatFrom(senderUserId)` and `canReceiveChatFromSender(senderIdentity, senderUserId)` are
  NEW in this kit** (the live kit had no incoming chat gate and no comment lock before, so there is nothing to stay
  compatible with): optional app gates, called with the id the sender wrote and with both ids respectively. If you set
  both, a message must pass both. The writing ban (`banGate`) is kit-owned and applies on top of either, always.

  **Minimum `utd_media_client` 2.9.9.** This kit requires it (`utd_media_client: ^2.9.9` in `pubspec.yaml`), because it reads
  `DataReceivedEvent.senderIdentity`, which 2.9.9 added. The SDK must be published before this kit can resolve.

  **Behaviour changes for existing code, stated as such:**
  * `UTDDataFrame.senderIdentity` (and with it `UTDChatMessage.senderIdentity`) can now be **filled for a participant's
    frame the SDK did not resolve** (it came through with `participant == null`, and this field used to be `null` for it).
    It is now the identity the packet itself names. It is still `null` for data sent from the Server API, and
    `UTDDataFrame.verifiedSender` falls back to the engine's `_sender` stamp only when it is `null`.

  What it needs, and where it falls short, said plainly:
  * **The ban is enforced only by kits that include this change**, and a REST frame is attributable only when the
    engine stamps `_sender`. Against an engine without the stamp such a frame has no proof of a sender and is
    treated as a message from your backend.
  * **`_sender` is a reserved name** on the engine's bearer `send-data` path: the engine replaces whatever an end
    user sends in it.
  * **A participant the SDK cannot resolve at that moment** (the join race, just after he left, the first moments of a
    (re)connected session) arrives with no `participant`. **This kit reads `DataReceivedEvent.senderIdentity`
    (`utd_media_client` 2.9.9+), the identity the packet itself names, so such a message is still attributed to its real
    sender and a `_sender` he writes is never consulted: the gap is closed once the kit runs on SDK 2.9.9 or later.**
    On an older SDK there is no such identity and the kit falls back to the `_sender` in the payload, which the sender
    chose: he can then name anyone, escape the ban for those messages and write in another user's name.
    The kit's `pubspec.yaml` requires `utd_media_client: ^2.9.9`, so the SDK must be published first.
  * The server secret must never be shipped inside a client app: anyone who has it is your backend, and nothing in
    the room can tell otherwise.

  Why it lives where it does: the SFU cannot filter a data-channel message and `canPublishData` also carries
  gifts and reactions, so the ban is enforced where the message lands. The list is in ROOM metadata, which
  only the engine writes (a participant can rewrite his own participant metadata, so it could not hold a ban).
  An end date that cannot be read is a ban without an end; a list that cannot be read at all leaves the list as it
  was. See the engine's `docs/chat-bans.md`.

## 3.8.12

**🔴 A muted mic took the opponent's already-live camera down with it, mid-PK.**

* `_startDualPublish` wrapped `connect()`, the camera publish and the mic
  publish in ONE `try/catch`. The camera already skipped publishing when its
  source was not capturing (`!home.muted`); the mic had no such guard and
  wrapped `mic.mediaStreamTrack` unconditionally. A mic muted with the default
  `stopAudioCaptureOnMute: true` has its native handle stopped exactly like a
  camera switched off does, so `publishAudioTrack` threw `"track is null"` out
  of the native `addTransceiver` — and that single shared catch tore the
  WHOLE cross-room session down via `_stopDualPublish()`, taking an
  already-published live camera with it. Server-side: the cross-room
  connection joined, then left as `CLIENT_INITIATED` in the same second.
  Measured 2026-09-30: 5/5 on one project over 10 days, 24/81 on another.

  The mic now gets the same `!muted` guard the camera already had, and each
  track's publish attempt is isolated in its own `try/catch` — a failure on
  one track is logged and deferred, never brings down the other track or the
  cross-room connection. `_stopDualPublish()` now only runs when the
  cross-room `connect()` itself fails. A deferred mic still recovers on
  un-mute through the existing `TrackUnmutedEvent` re-wrap ([_republishCrossAudio]).

* No other PK behaviour (score, teardown-by-battle-id, the publish-only
  cross-room connection, `autoSubscribe: false`) changed.

## 3.8.11

**🔴 Every cross-room re-wrap since 3.8.5 was dead code. This is the release
where it actually runs.**

* `TrackUnmutedEvent` is built in `LocalTrackPublication._onTrackMuteUpdatedEvent`
  and sent to `[participant.events, participant.room.events]`. It is never
  emitted on the track's own emitter — which is precisely what 3.8.5, 3.8.8,
  3.8.9 and 3.8.10 subscribed to. So the cross-room microphone and camera were
  never re-wrapped after an un-mute, in any of those four releases, each of whose
  changelogs said they were.

  The integrator measured three consecutive builds and reported that the failure
  signature had not moved by one unit. They were reading it correctly, and asked
  the right question — whether the thing they were describing was the thing being
  fixed. It was; the fix simply could not run.

  Both watches now ride the HOME ROOM's listener, filtered to the local
  participant so a remote un-mute never re-publishes anything of ours. The
  first-camera watch already lived there, so this is one subscription where there
  were three.

* **A test that fails on the old shape.** Four releases passed their suites while
  shipping this: the tests asserted the arithmetic and the widgets around the
  feature, and nothing asserted the callback could be reached at all. Two
  assertions now pin the contract on both sides — that the SDK emits on
  participant+room, and that this controller subscribes there and not on a track.
  Verified by reintroducing the broken shape and watching it fail.

## 3.8.10

* **A camera switched on for the FIRST time during a battle now reaches the
  opponent.** 3.8.9 closed the toggle case by watching the existing camera
  track — which a host who had never switched their camera on in the session
  does not have, so there was nothing to attach to and the opponent kept a blank
  tile for the whole battle while the host's own preview worked. The home room is
  now watched for a local camera publish, which is what `setCameraEnabled(true)`
  produces in that case; the cross-room copy is published then, and the ordinary
  un-mute watch is attached to the new track from that point on.

* The re-publish path refuses a muted camera, exactly as the start path does. A
  mute landing between the publish event and the re-wrap would otherwise
  re-create the dead-handle publication this whole mechanism exists to prevent.

## 3.8.9

**A host whose camera was off when a battle opened published nothing into the
opponent's room — not even their voice.**

* **The cross-room publish no longer requires a live camera.** It used to return
  early when there was no camera track at all, and — worse — it wrapped the home
  camera's native handle without checking whether that camera was actually
  capturing. `_homeCamera` still returns the publication while the host has their
  camera switched OFF: muted, native track stopped. Publishing that gave the
  opponent's room a publication fed by a dead handle, which ended one of two
  ways, both seen in production on a live battle:

  - the publish threw and the whole cross-room session was rolled back — the
    server recorded the host joining the opponent's room and leaving with
    `CLIENT_INITIATED` **in the same second**, so the opponent saw and heard
    nothing at all; or
  - it succeeded and froze on the last frame before the camera went off.

  Now the connection is made and the microphone is published regardless, the
  camera is published only when it is genuinely capturing, and
  `_watchHomeCamera` adds it the moment it comes back. The voice never waits on
  the camera.

  Known remaining gap: if the host has never published a camera at all in the
  session, there is no track to watch, so a camera enabled for the FIRST time
  mid-battle is still not picked up. Publishing the first camera track mid-battle
  is the rarer case; it is tracked separately rather than papered over here.

## 3.8.8

* 🔴 **`kitVersion` was stuck at `3.8.3`.** The kit names itself on every request
  (`X-UTD-Kit: <package>/<version>`), and that header is how we tell which
  projects have moved off the publishable-key mint — a decision that stops a
  paying customer's app if it is made on a wrong answer. The constant was not
  bumped with 3.8.4, 3.8.5, 3.8.6 or 3.8.7, so all four reported themselves as
  3.8.3 on the wire. A test already guarded this; it was not read before
  publishing. Corrected, and it now matches.

* Two score-bar tests asserted the widget's SOURCE TEXT rather than its
  behaviour, so they failed on a refactor that preserved both properties they
  cared about. Replaced by the behavioural tests in `pk_score_bar_test.dart`.

## 3.8.7

**The opponent's tile froze the moment a host toggled their camera — and the
server could not see it happen.**

* **The cross-room CAMERA is re-wrapped on toggle, as the microphone already
  was.** 3.8.4 fixed the mic half of this and left the camera: the cross-room
  video wrapper holds the home camera's native handle as it was when the battle
  started, turning the camera off stops that handle, and turning it back on runs
  `restartTrack()` — a NEW native track, with `replaceTrack` called on the HOME
  sender only. The cross-room sender kept pushing the stopped one, so the
  opponent's room received the last frame before the toggle, frozen, while the
  host's own preview stayed perfectly live.

  Invisible from the server by construction: the cross publication is never
  unpublished, so its span stays open and its track id never changes. Production
  showed one continuous cross-room video span across three battles while the OS
  camera log showed four disconnect/reconnect cycles inside them. Measured on two
  devices by the Meow Live team (2026-09-23): each host's own preview live, each
  host's remote tile frozen, in both directions, with the frozen frame showing a
  scene from minutes earlier.

* Requires `utd_media_client` ^2.9.8.

## 3.8.6

* **One gift no longer looks like a lost battle.** The PK score bar placed its
  divider at `scoreA / total`, so the first point scored was 100% — and the
  0.08/0.92 clamp then rendered that as a bar slammed against the edge. An
  integrator photographed it and read the divider as broken, which is fair:
  visually it is indistinguishable from a battle already over. The share is now
  pulled toward the centre while the totals are small and earns its position as
  they grow (three phantom points a side, whose influence decays as real points
  arrive). 0-0 is dead centre, 1-0 leans, 50-0 is as decisive as it should be.
  The clamp stays, so the losing colour is always visible.

  Pinned by tests: centre at a tie, symmetry, monotonic commitment at a fixed
  ratio as totals grow, and never leaving the bar for any input including
  negatives.

## 3.8.5

* **`utdIntegrationError` now actually reaches the device log.** It used only
  `developer.log`, whose output goes to the Dart VM service — so in a release
  build with no debugger attached nothing was listening, despite a comment
  claiming it survived release. An integrator searched 276,000 lines of logcat
  from a live release device and found not one line from it, while `print`-based
  lines from the same session were all present. It now writes through
  `debugPrint` (which is not stripped from release) first, and still emits the
  structured `developer.log` record for an attached DevTools session.

* Requires `utd_media_client` ^2.9.7, which fixes a failed un-mute leaving the
  microphone or camera dead for the rest of the session.

## 3.8.4

**A PK battle's cross-room link was torn down by a message about a DIFFERENT
battle — and the log line that would have shown it was compiled out of release.**

* **Cross-room teardown now checks WHICH battle ended.** `_teardownIfTerminal`
  compared nothing: any terminal `_pk_*` message tore down whatever cross-room
  publish was live, so a `_pk_cancelled` for a battle that had finished 30
  seconds earlier killed the connection of the battle running now. The message
  is broadcast to both rooms, so both hosts lost the link in the same instant —
  from the server it looked like a successful join followed one second later by
  `CLIENT_REQUEST_LEAVE` on both sides. The live publish is now stamped with its
  battle id and ignores terminal messages for any other battle. A payload with
  no `battle` no longer tears anything down either.

* **Stale battle state can no longer overwrite the live one.** `battle.value = b`
  was unconditional, so a cancelled battle replaced the running one in the UI
  state. A terminal message for another battle is now dropped; a new (non-terminal)
  battle still takes over.

* **The two failure paths are visible in release builds.** `utdLog` is
  `kDebugMode`-only by design, which meant `dual-publish failed` could never
  appear in a build a user actually runs — leaving "the app left" and "publishing
  threw and rolled back" indistinguishable from a device log. Both now use
  `utdIntegrationError` (SEVERE, survives release). That includes a case nobody
  could see before: **with the camera closed, the cross-room publish returned
  before publishing the microphone**, so the opponent's room received neither
  video nor audio.

* **Un-muting restores the opponent's audio.** The cross-room mic wraps the home
  mic's native handle (a phone opens the microphone once; the handle cannot be
  cloned). Muting the home mic stops that shared handle — the `isDetached` guard
  protects the cross WRAPPER from stopping it, not the handle from its owner —
  and un-muting calls `restartTrack()`, which replaces the track on the home
  sender only. The opponent's room kept publishing a dead handle until the next
  battle re-read the mic. The kit now re-wraps and re-publishes the cross-room
  mic on `TrackUnmutedEvent`, and skips the work when the handle did not change.

## 3.8.3

* **Reports now carry the audio ROUTE the sample was captured on** — `bluetooth`,
  `wired-headset`, `speaker`, `earpiece`, or `other`.

  The first hour of `mic_rms` data raised a question it could not answer on its own:
  the same handset reported a 0.020 microphone floor in one window and 0.181 in
  another, minutes apart, in one session. The only thing separating the two in the
  row was the jitter figure — which happens to fingerprint the capture path. That is
  an accident of the data, not a measurement, and no query should lean on it.

  The route turned out to be a Bluetooth headset for BOTH regimes, which killed the
  obvious reading: the same headset gave the cleanest floor of the session AND the
  worst. Something else decides which, and without the route on the row that question
  cannot be asked at all.

  🔒 The device LABEL is deliberately not sent — headset names carry people's names.
  The category answers the question; the name does not.

* Note on reading `mic_rms`: it is the mean over the whole window, so a window that
  contains speech reads high no matter how quiet the room is. A noise floor means
  averaging it over windows where `bitrate` is low — i.e. where the encoder had
  nothing but silence to send. Reading it ungated says "this person talks", not "this
  microphone is noisy".

## 3.8.2

* **A microphone-floor number that survives on the platform branch.**

  When a handset is on the platform's voice processing, WebRTC's canceller stands
  down and `erl`/`erle` arrive null on every sample. Measured across two hours of
  live traffic: the software branch reported figures on **186 of 242** samples, the
  platform branch on **0 of 161**. The branch where we hand the work to the device
  was the branch with no instrument on it — a phone whose built-in processing does
  nothing looked exactly like one where it works, and the first sign either way was
  a user complaining. Which is how it surfaced.

  Reports now carry `mic_rms`: the mean microphone amplitude over the whole window,
  silences included, from the cumulative energy counters. Read it as a noise floor —
  a suppressor that works lets the microphone go quiet between words; one that is
  not running carries the room into every sample. It works on both branches, so the
  two are finally comparable.

* Requires `utd_media_client ^2.9.6` — the release that stops a failed subscriber
  connection from resuming in a ~1 s loop forever, and gives the video renderer a
  single writer for its track. The floor is raised rather than left at `^2.9.4`
  because a tracked `pubspec.lock` otherwise holds an app on the old resolution
  while its `pubspec.yaml` says it is current.

## 3.8.1

* **A host who muted and unmuted their microphone was never heard again.**
  "Speaker off" had two independent implementations: one disabled tracks and
  kept its own flag, the other disabled publications and kept another. Neither
  read the other, so a room muted through one path and unmuted through the other
  left a speaker silenced with every flag reading "unmuted" — permanently,
  because nothing touched that publication again. There is now one owner, and it
  works at the publication level: a publication that has not been subscribed yet
  has no track to disable, which is how a newcomer's audio escaped the mute
  entirely.

* **With the speaker off, anyone who started talking afterwards was heard at
  full volume.** Subscribing was handled and the toggle was handled; the event in
  between — a participant already in the room who unmutes — was handled nowhere.
  It is now, in both directions: it applies the mute, and it heals a publication
  left disabled by an earlier one.

* **Remote camera and microphone state updates on the event**, instead of on a
  2-second poll. A camera going on or off used to take up to two seconds to
  appear, which on two devices side by side reads as not appearing at all. The
  poll stays as the backstop for an event that never arrives.

## 3.8.0

From one integrator test session on two handsets in two places. They filtered
the list against their own code first — this is what was ours.

* **The result badge never went away.** Clearing the flash wrote a sentinel into
  the same field that decides whether to START it, so the next rebuild read "not
  shown yet" and armed the timer again — and any rebuild did it. A "Draw" badge
  stayed on both devices after the battle was over and the panes were gone.
* **A viewer saw the broadcaster mirrored.** `VideoViewMirrorMode.auto` asks the
  renderer to guess whether a track is a local front camera, and that guess
  stops being right behind a video effects processor or a restarted track. Both
  ends of one broadcast measured facing the same way (+0.64 as-is against +0.27
  flipped) when a selfie preview and a viewer must always be mirror images. The
  local tile is now mirrored explicitly, and only while the front camera is
  running; remote tiles never are.
* **A minimised room could become unreachable.** `restore()` left the minimised
  state before validating the route, so a missing route name gave: floating
  window gone, no room opened, `isMinimizing` false so it never returned — with
  the connection still live. The check now runs first. **The same fix ships in
  `utd_audio_room_kit`**, which carries this file byte-identically.
* Battle name chips are bounded and readable over a bright camera frame.

New in `UTDPkConfig`:

* **`scoreBarPosition`** — `top` (default) or `bottom`. Both are in use in this
  market; it is a product decision and it belongs to you.
* **`onHostTap(context, identity)`** — fires when a viewer taps a host's pane
  during a battle. The kit opens nothing: it does not know what a profile looks
  like in your app. Leave it null and the panes stay inert, exactly as before.

## 3.7.2

* Requires `utd_media_client` 2.9.4, which asks the audio engine for hardware
  echo cancellation and noise suppression **off** while keeping Android's call
  capture path — the combination that lets the software canceller converge on
  handsets where it previously did nothing. Measured across one live room on
  three phones: 8-12 dB cancelled on a Samsung, nothing at all on a Redmi Note 9,
  and both failing phones transmitting room noise continuously because the
  suppressor was not running either.

  **This needs one line in your app** (the option lives in our fork of the
  webrtc plugin; without it the build simply falls back to the platform
  canceller):

  ```yaml
  dependency_overrides:
    flutter_webrtc:
      git:
        url: https://github.com/UTD-Stream-Engine/webrtc-utd.git
  ```

## 3.7.1

* **Echo cancellation moves back to the platform's own canceller**, via
  `utd_media_client` 2.9.3. A publisher already runs in Android's communication
  audio mode, which is where the built-in canceller lives, so the module now
  keeps its hardware AEC **and hardware noise suppressor** instead of handing
  the job to software.

  Why, in one line: measured across one live room on three phones on the same
  build, the software canceller cancelled 8-12 dB on a Samsung, **nothing at all
  on a Redmi**, and reported nothing on a third. Software cancellation depends
  on the device's audio delay, which is not ours to fix. The platform path is
  the one every phone vendor tests for its own call app. A device that reports
  no built-in canceller still gets the software one automatically, so every
  handset ends up with exactly one.

## 3.7.0

**The battle screen now looks like a battle.**

* **One score bar across the top**, each side in its own colour with its total
  at its end, and a lit seam where they meet. It ANIMATES to a new split rather
  than jumping — a gift moving the line is the drama of a battle, and a hard cut
  reads as a glitch because the eye registers a position, not a change. 0-0 is
  an even split, and a wipeout still leaves the losing colour visible.
* **The clock sits over the seam**, in tabular figures so it does not twitch
  every second.
* **The top three gift senders on each side**, under their host, ranked inward
  so the two leaders face each other across the centre. Rendered from the
  engine's `top_a` / `top_b` — nothing to build on your side. A scoreboard says
  a side is winning; these say who is winning it for them.
* Every piece is optional: `showTimer`, `showTopGifters`, `topGiftersCount`,
  `scoreColorA` / `scoreColorB`. Turn any of it off and draw your own.

To make the senders appear, include who sent the gift when you award points:
`POST /pk/{battle_id}/score` now takes an optional `user_id`, `user_name` and
`user_avatar`. Awarding without them behaves exactly as before.

## 3.6.4

Reported from a live battle. All six from one session:

* **The PK opponent is no longer one of your viewers.** A battle makes each host
  publish into the other's room, so the challenger arrived as an ordinary
  participant: in the member list, in the head count, and — because they publish
  with a stage role — among your own guests. Your audience is who came to watch
  you; the other host is the other side of a challenge. Filtered from the battle
  itself, never from anything the remote device claims about itself.

* **The black backdrop now covers the whole screen**, so the room video cannot
  show above the panes either. And `UTDPkBackdrop` is a separate layer you mount
  yourself if you compose your own room screen — if the overlay is running
  without it, the kit now says so in the log (release included) instead of
  letting the host appear twice.

* **The start countdown was drawing across the entire battle area.** A Container
  given an alignment expands to fill whatever bounded space it is handed. It is
  a 72px badge.

* **`UTDPkBattleSheet`** — both hosts, the score, the time left and an End
  button, for the two hosts only. Open it from your own PK button:
  `UTDPkBattleSheet.show(context, controller: controller)`. The End control
  cannot live on a controls bar the kit does not own, and apps that supply their
  own bar had no way out of a battle.

* **Voice is published at 48 kbps, not 24.** Measured on a live broadcast:
  20-23 kbps out with zero packet loss and a host reporting the audio was not
  clear. A clean network and a thin voice is an encoder ceiling. Audio at 48 kbps
  is under 3% of a stream already carrying 1-2 Mbps of video. The cross-room copy
  matches, so the opponent's audience hears the same quality.

## 3.6.3

* **Every quality report now says which handset produced it** — `device_model`,
  `os_name`, `os_version`, read from the device itself and cached once per
  process. The echo telemetry added earlier today caught two handsets in one
  live battle, on one build, with opposite results: one cancelling 6-9 dB, the
  other cancelling nothing for its whole session. Nothing in the report said
  what either device was, so the obvious next question — which handsets fail —
  had no answer. Your app can still pass these to `generateToken`; this is what
  answers when it does not.

## 3.6.2

* **Two more causes of "echo" in a PK battle, both measured on a live
  Egypt ↔ Bangladesh battle.**

  **Each host was receiving the other one twice.** A battle makes every host
  join the opponent's room to publish into it — and the kit was also SUBSCRIBING
  there, to a microphone and camera it already receives at home, where both
  panes render from. Two copies of one voice over two connections with two
  jitter buffers: the second arrives tens of milliseconds late and sounds
  exactly like echo. No echo canceller can remove it, because it is not echo.
  The cross-room session is now publish-only, which also stops pulling the
  opponent's video stream down a second time.

  **The publisher's audio profile.** Requires `utd_media_client` 2.9.2: a device
  with a microphone open now runs on Android's voice path, where the canceller
  can align to the delay, instead of the music path, where on some handsets it
  cannot and cancels nothing.

* PK, from an integrator's report on the 3.6.1 build:
  * the battle backdrop was painting OVER the chat, the gift rail and the
    controls bar — the widgets were mounted and taking taps behind an opaque
    rectangle, so for the length of a battle nobody could send a gift. It is now
    a separate layer, below the chrome.
  * host names and pictures arrive with the battle. A missing name is now empty
    instead of the host's identity: invites read "48 invited you to a PK battle"
    and camera-off tiles drew a circle with "4" in it.
  * the End-battle control is an icon on the controls bar, shown only to the two
    hosts in the battle, instead of a text button over the chat.
  * a 3 · 2 · 1 · GO countdown at the seam, anchored on the engine's start time
    so both rooms count together. The VS badge clears with it.

## 3.6.1

* **Echo, on every Android 10+ device with a microphone open.** The kit runs the
  media audio profile so a room is not treated as a phone call — and on Android
  10+ that left NO echo canceller running at all: the native audio module
  announced a built-in AEC (so libwebrtc's AEC3 stood down) while the built-in
  one never engaged under the profile's `MODE_NORMAL`. Measured on a live PK on
  2026-09-20: 112 quality samples, microphone live, `echoReturnLoss` reported on
  zero of them. Fixed in `utd_media_client` 2.9.1, which this release requires.

  **Rebuild your app against this version.** No code change on your side, and
  nothing to configure. If your app reports quality telemetry, `audio_erl_db`
  starting to arrive is the proof the canceller is running.

## 3.6.0

**The host appeared twice during a PK battle.**

Reported from a real two-device battle: the two panes render at the top, and the
host's own camera *also* filled the screen beneath them as the chat's
background.

One defect, not three complaints. The battle overlay sits ABOVE the room's video
stage, and its lower band was deliberately transparent so the chat and controls
underneath stayed interactive — which also let the full-screen stage show
through. The duplicate video, the panes looking short and the wish for a black
backdrop were all the same missing band.

* **`UTDPkConfig.battleBackdrop`** — what fills the screen below the panes.
  Opaque black by default, which removes the duplicate. `Color(0x00000000)`
  restores the old pass-through for an app that draws its own background there.
  The chat and controls beneath stay fully interactive: the backdrop paints but
  never takes a touch.
* **`UTDPkConfig.paneHeightFraction`** — share of the screen height the panes
  take. Defaults to the layout that shipped (5/12); clamped to [0.2, 0.9].

## 3.5.2

**A ban was something the user could decline by not tapping.**

The banned dialog was awaited BEFORE the room was left, so a banned viewer
stayed connected — and on stage, still able to publish — for as long as the
dialog sat there. Tap nothing and leaving never happened at all.

The same applied to **the host ending the live**: viewers sat in an ended
stream until they acknowledged it.

Both now leave the room, pop the route and run the host's `onClose` teardown
FIRST; the notice reports what already happened, on a context that outlives the
pop. The minimized case had the same order and is fixed with them.

## 3.5.1

**One more echo field: `level`.**

The first real handset to report from 3.10.0 was a host alone in a room for
nine minutes — every report from its own microphone, publishing — with the
media audio profile applied and **both echo figures null on all 28 reports**.

That reads two ways: either the software echo canceller is not running (which
would be the echo itself), or the `media-source` stats report never arrives and
the echo figures were measuring nothing. From the outside they look identical.

`audioLevel` rides that same report. A level with no ERLE means the report
arrives and the canceller is silent; neither means the report never came. One
field, and the ambiguity is gone.

It is worth having anyway: a microphone capturing nothing reads zero here,
which is the first thing to check when someone says nobody can hear them.

Also exposed on `UTDQualityReporter.reportSample` as `audioLevel`.

## 3.5.0

**A quality report was resetting the token renewal it depended on, four times a
minute, for as long as a user stayed in a dead session.**

Measured on production over three days: 17,553 expired-token refusals, **17,506
of them on `POST /api/v1/quality`** — this package's own 15-second telemetry
timer — across 41 identities. One identity was refused 2,879 times over 44
hours without a single re-mint ever reaching the engine.

`UTDTokenRefresher`'s backoff spreads five attempts over ~2.5 minutes, but every
privileged refusal calls it directly. A caller knocking every 15 seconds
restarted the chain from zero before it could space anything out: the backoff
existed and never ran.

* **Telemetry no longer asks for a token.** `UTDApiClient.post` takes
  `background: true`, and an expired token is not renewed for such a request.
  A call the **user** is waiting on still renews immediately, every time.
* **`UTDQualityReporter` stands down when it keeps failing** — the gap doubles
  per consecutive failure up to five minutes, and one success restores the
  15-second cadence. New: `consecutiveFailures`, `isBackingOff`,
  `nextAttemptIn`.
* **A failed renewal is now visible** through `utdIntegrationError` (SEVERE,
  survives a release build). That failure happens in the host app's mint path
  and never reaches UTD's servers.

**The echo canceller now reports on itself.** Each quality report carries
`profile_is_media` (did the media audio profile actually reach the native
engine), plus `erl_db` and `erle_db` from `RTCAudioSourceStats` while
publishing — ERLE being how many dB of echo the canceller actually removed.

No API removed. No behaviour change for a call a user is waiting on.

## 3.4.0

**Host-only PK actions were failing 3,488 times in silence.**

`POST /pk`, `POST /pk/match` and `DELETE /pk/match` are gated on the engine
against the room's verified host: anyone else gets a 403. Firing them from a
viewer's device is an app bug, and it was an invisible one — the rejection was
caught and written to `utdLog`, which is compiled out of release builds. The
user saw nothing, the app saw nothing, and the only place it existed was the
engine's request log, where production had accumulated **3,488 rejections
against 655 successes** — 3,261 from a single project, still arriving daily.

`UTDPkController` now refuses those three locally, before the request is built,
reading `isLocalHost` from the room controller rather than a copy that goes
stale when the host changes. The refusal goes through a new
`utdIntegrationError` — logged at SEVERE, so a release build keeps it — and the
message names the property to gate on rather than merely announcing a refusal.

A failed `cancelRandomMatch` is reported the same way, for a different reason:
it leaves the room QUEUED, so the next opponent pairs with a host who already
walked away. That is a user-visible outcome, not diagnostics.

### About PK scoring

While tracing this we found that `POST /pk/{battle_id}/score` has **never been
called** — 24 battles since 2026-08-24, every one 0–0, every one a draw.

That is not a defect in this kit. Scoring is deliberately server-side only: a
device that can post points can win any battle it likes, so there is no `score`
method here and there never will be. The points have to come from **your
backend**, with `X-App-Secret`, when something in your app is worth them.

It was, however, documented nowhere a developer would read it. The engine's
developer integration guide now carries a full PK section, and its first block
is the warning: without that call every battle ends 0–0 forever, with nothing in
any log to say why.

## 3.3.0

**Broadcasters on the loudspeaker echoed — asking for the media audio profile was
also switching every echo canceller off.**

`UTDAudioMode.enableMediaMode()` calls `UtdmClient.initialize(mediaAudioProfile: true)`
for one reason: keep the OS out of the telephony profile so viewers are never
"in a call" — other apps keep the microphone (a WhatsApp voice note works with
the room open) and audio routes like music rather than to the earpiece. In the
SDK that flag also disabled the native hardware echo canceller and noise
suppressor, swapped the capture source to a raw microphone, and forced WebRTC's
own software AEC/NS/AGC off — so a broadcaster was publishing a completely unprocessed
microphone into the room.

Requires `utd_media_client` 2.9.0, where routing and processing are separated.
Nothing in this kit's own routing or session recipes changes: viewers keep the
media profile exactly as before.

* **A dropped audio profile is no longer invisible.** The media engine is built
  once per process: if anything touches WebRTC before this kit, the profile is
  silently discarded and the whole session behaves as a phone call, with nothing
  able to repair it. `UTDAudioMode.engineAudioProfileIsMedia` now exposes whether
  it was actually applied, `UTDAudioMode.onAudioProfileResolved` reports it to
  the host app's analytics, and a failure is logged at SEVERE in release builds
  instead of only in a debug console.


## 3.2.1

**Every request now says which kit sent it.**

The kits identified themselves with nothing — `Accept`, `Content-Type`, `X-App-Id`,
`X-App-Key` and no more — so the engine could not tell a device on the current
release from one on a build from June.

That gap blocks a specific decision. The publishable `app_key` mint is the
impersonation path we are retiring, and it can only be closed **per project**,
after that project's app has actually moved to a server-signed token. Closing it
on an app that still mints with the key stops that app instantly. Without a
version on the wire, deciding which projects have moved is a guess — and a wrong
guess costs a paying customer their app.

Every request from both HTTP clients (the token host and the engine host) now
carries:

```
X-UTD-Kit: utd_live_room_kit/3.2.1
```

It is a **label, never a credential**: it names the library, and nothing about
the app, the user, or the project — those already have their own headers. That
is what makes it safe to keep in a server log, which matters here: the header
that used to answer this question, `X-App-Key`, had to be dropped from our access
logs because it was leaking live credentials.

Sent unconditionally on both clients on purpose. A device that only ever mints
and a device that only ever acts in-room must both be countable; a header present
on some calls and not others would undercount exactly the apps we most need to
see. And a request arriving **without** it is itself the finding — that is an old
kit.

**Nothing else changed.** Both authentication paths keep working exactly as
before: `appKey` is still accepted and still required by the widget, and
`tokenProvider` is still the optional server-signed alternative. No app needs to
change anything to upgrade.

`kitVersion` is pinned to `pubspec.yaml` by a test that reads the pubspec and
fails when the two disagree, so the version on the wire can never quietly drift
from the version that was published.

## 3.2.0

**The kit now understands "no", and it stops knocking.**

Two gaps, one root: the kit read the engine's refusals as prose instead of as a
contract, and it had no way to say "this answer is final".

### A suspended project is no longer knocked on forever

The engine answers a suspended project with

```json
{ "message": "...", "code": "project_suspended", "retryable": false }
```

and this kit read neither field. A `403` was classified by searching its
message for the word **"ban"** — "Project is suspended" contains none, so the
refusal became a generic "not available", the redial schedule kept its
30-second ceiling, and the client went on asking: **120 requests an hour per
device, forever. One suspended project produced 5,489 token requests.**

Refusals are now classified on `code` and `retryable`:

- `project_suspended` / `client_suspended` → **`UTDProjectSuspendedException`**
  (a subtype of `UTDServiceNotAvailableException`, so code that already handles
  "not available" keeps working untouched). `isClientSuspension` tells the two
  apart.
- `user_banned` → `UTDBannedException`, **even when the message never says
  "ban"**.
- Any `retryable: false`, on any status and with a code this kit has never
  seen, is final too.
- `429` and `5xx` are unchanged: they back off and retry, because backing off
  IS the answer to a rate limit.

`code` is read **before** the status code, so an engine that moves suspensions
off `403` needs no new kit.

**An engine that sends neither field behaves exactly as it did.** The old text
match still runs, but only when there is no `code` at all — so an app on a
not-yet-updated engine sees the same exceptions as before, and a not-yet-updated
app on the new engine still catches everything through
`UTDServiceNotAvailableException`.

### Final means stopped, not slowed

`UTDRedialPacer` could only ever slow down. A ceiling is the right answer to a
network that is down and the wrong one to an engine that has already given its
final answer, so the pacer can now be **halted**: `halt()` / `isHalted` /
`clearHalt()`, cleared automatically by a dial that connects.

The stop lives in the room manager, at the one place a session is opened — so an
app that calls `connect()` in its own loop is stopped by the same line that
stops the kit's own recovery. `UTDRoomManager.dialingStoppedBy` exposes the
refusal, `resumeDialing()` clears it (for the app that knows the bill was paid).
Recovery stops on the first final refusal instead of spending its remaining
attempts on an answer already in hand.

### The user is told the truth, and the developer gets the details

`UTDRoomController.onDialingStopped` fires **once** with the refusal, so the app
can leave the room instead of holding a spinner over a room that is never
coming.

The engine's suspension message is written for the **developer** — it explains
that settling the invoice restores service immediately. It is never shown to an
end user: the built-in connect-error view shows the new
`UTDRoomStrings.serviceSuspended` ("This room is temporarily unavailable. Please
try again later.", localised) with no Retry button. Showing an account's billing
state as if it were a personal block is exactly what the old `contains('ban')`
match did.

### The user token renews itself before the engine starts refusing

The renewal machinery shipped in the previous release but nothing armed it on
the kit's own minting path: only an app that adopted its own token ever
scheduled anything. An `app_key` room therefore ran until the engine began
refusing — **715 refusals for one user in a day, with zero renewal attempts
among them.**

- `generateToken()` now arms the ahead-of-time renewal for the token it just
  minted, in every mode.
- A widget-level `tokenProvider` is forwarded to the controller, so a
  server-signed app can be re-minted for by its own backend instead of falling
  through to "no mint source".
- A failed renewal backs off (5s, 10s, 20s, 40s, 60s) and stops at five, rather
  than either giving up on the first failure or hammering. A refusal the engine
  called final is not retried at all.

## 3.1.0

**Staying on the stream is now the kit's job, not your app's.**

Four days of production logs say the same thing in four different ways: when a
session is interrupted, the kit hands the problem to the host app, and the host
app does the only thing it can - try again, immediately, forever. Every item
below is one of those loops moved inside the kit, where it can be paced,
measured and stopped. The last one closes a gap this kit had and the audio kit
did not: it reported no quality telemetry at all.

### Reconnects back off instead of hammering - and stop exhausting TURN

One user produced **100 session attempts in 45 seconds**. The engine grants a
user **twelve TURN allocations**; every attempt builds a new PeerConnection and
claims one. The quota was gone in the first few seconds, and every attempt after
that was refused before it could reach the room - the retry loop *was* the
outage. This kit's own retry delay was a flat **500ms**, which is the shape of
that incident.

Re-establishing now follows a schedule: **1s, 2s, 4s ... capped at 30s**, with
plus/minus 20% jitter so a fleet knocked offline by one SFU restart does not come
back in lockstep and re-create the outage. The schedule is enforced where the
dialing happens (`UTDRedialPacer` inside the room manager), so an app that calls
`connect()` in its own loop is paced too. Dialing a **different** room is a new
intent, not a retry - a viewer switching streams never waits.

- New: `UTDReconnectPolicy` (the schedule) and `UTDRedialPacer` (the enforcement).
- Removed: `UTDConstants.retryDelay`. The delay is no longer a single number;
  `UTDConstants.reconnectInitialDelay` / `reconnectMaxDelay` /
  `reconnectJitterFraction` describe the schedule instead. If you referenced the
  old constant, this is the one line you need to change.

### An expired user token is renewed once, and the refused call is replayed

The engine answers an expired user token with `401 {"code":"token_expired"}` and
`WWW-Authenticate: Bearer error="invalid_token", error_description="expired"`.
The kit read neither and kept sending the dead token: **715 refusals for a single
user in one day**, with every stage, role and moderation call in that window
failing silently while the stream looked fine.

Now: the refusal is recognised (body *and* header), the token is re-minted
**once**, and the refused request is replayed with the fresh bearer. Concurrent
failures share one mint rather than each triggering their own. A 401 that is
*not* an expiry - a revoked token, the wrong project - is passed through
untouched, because re-minting for those is a loop, not a fix.

The kit also renews **ahead of time, at 80% of `user_token_expires_in`**, which
matters most here: a broadcast runs far longer than a token's life.

- If your backend mints tokens: set `controller.tokenProvider` so the kit has a
  way to get a fresh one. Without it, renewal is not possible and refusals
  surface exactly as they did before.
- If you mint through `controller.generateToken()`: nothing to do - the last
  request is replayed.
- `UTDTokenResponse.userTokenExpiresIn` carries the lifetime through (numbers or
  numeric strings).

### Returning from the background resumes the session instead of evicting it

The engine allows one session per identity. Re-joining the room you are already
in therefore **kicks your own session out** - `DUPLICATE_IDENTITY`, **374 times
in one day on a single project**, each one a dropped stream for the user it
happened to.

`connect()` now recognises a join for the room already in hand: the existing
session gets up to 8 seconds to come back (keeping its PeerConnection and its
TURN allocation), and only if it does not is a fresh session dialed. A join for
a *different* room tears the old one down exactly as before. A session that ends
for good is detected immediately - nobody waits out the timeout for a session
that is already gone.

### Quality telemetry, with `latency_ms` on every report

This kit sent **no quality reports at all**, so a live stream was the one product
surface whose quality dashboard was empty - "the stream is bad" arrived with no
numbers attached. It now posts the same periodic snapshot the audio kit does:
bitrate, packet loss, jitter and latency, once every 15 seconds, over the
per-user bearer (and not at all without one, rather than into a guaranteed 401).

Latency is read from the transport's **selected ICE candidate pair**, so a
viewer - who publishes nothing, and is most of the audience - reports it too.
Unknown latency is sent as null, never a fabricated zero.

### A re-established session asks the engine where the room is

A room lives on a media node the engine assigns, and the engine can move it. A
client that reconnected to its remembered node was observed landing on a
**different node than the one hosting its room** - connected, and alone.

`UTDRoomController.rejoin()` mints a fresh token for the room on **every**
attempt and dials the `url` that answer carries. It resumes first (above),
re-mints second, and is bounded by `maxAttempts` (defaulting to
`autoRejoinMaxAttempts`).

```dart
// The kit re-establishes the session by itself; you decide when to ask.
final back = await controller.rejoin();
```

### The kit gets the user back into the room by itself

Everything above still needed an app to notice the drop and ask. Now the kit
does it: when a session ends without the app asking - a network change, an SFU
restart, a carrier handoff - it resumes the existing session if it can, and
otherwise asks the engine where the room is and re-establishes on the same
schedule (1s, 2s, 4s ... capped at 30s, with jitter). **One attempt at a time,
never two**, however many drop events or `rejoin()` calls arrive at once.

After `autoRejoinMaxAttempts` (**10** by default) it stops and calls
`onRejoinFailed` - one verdict, not one per attempt. That is your cue to show an
error and leave the room; the kit will not try again on its own until the next
`connect()`.

Recovery stops immediately - including an attempt that is mid-backoff - when:

- your app calls `leave()`, or disposes the controller;
- the user was banned or signed in on another device (coming back would fight a
  decision made about that user);
- you set `autoRejoinEnabled = false`.

```dart
controller
  ..autoRejoinMaxAttempts = 10           // default
  ..onRejoinFailed = () => showError();  // the kit has stopped trying

// controller.autoRejoinEnabled = false; // your app owns recovery instead
// controller.isRejoining                // true while it is trying
// controller.rejoinPolicy               // the backoff schedule, if you must tune it
```

**If your backend signs tokens, set `controller.tokenProvider`** - recovery mints
a fresh token on every attempt and cannot work without a way to get one. With no
token source the kit does not dial blindly; it calls `onRejoinFailed`.

## 3.0.0

**What a broadcast costs the user — in their data plan, their battery and their
phone's heat — is now the thing this kit is tuned for.**

This kit shipped defaults meant for desktop broadband: 720p at 30 fps, published with
a software codec. Measured end to end that is **2.31 Mbps of uplink — about 1 GB an
hour** out of a host's phone, and **~765 MB an hour** for a viewer watching
full-screen. Compared against the competing SDK our customers' users could be on
instead, which publishes 360p / 600 kbps / 15 fps for host, co-host and audience
alike, we were sending roughly four times the data and asking for twice the encoder
work — for the same product, to an audience whose handsets are weaker than any device
we had tested on and whose data is metered.

### The codec — the single largest change

Camera tracks now publish **H.264** instead of the engine's VP8 default, with VP8 kept
as the backup codec for anything that cannot take H.264.

Almost no Android phone has a hardware VP8 encoder — libwebrtc only enables one for
Intel parts — so VP8 meant libvpx encoding on the CPU, and decoding on the CPU for
every viewer too. Every Android device made in the last decade has hardware H.264 in
both directions. On the phones this product actually runs on, this is the largest
battery and thermal item in the pipeline, and it applies to senders and receivers
alike.

Simulcast still works: the engine's Android factory wraps the hardware encoder in a
simulcast adapter written specifically to handle H.264.

### `UTDVideoQuality.auto` — and it is now the default

The kit picks the tier from the device at connect: `low` on a phone with four cores or
fewer, `sd` on everything else. It never resolves above `sd` — moving up is a decision
the app makes explicitly, not one a core count makes for the user. `UTDDeviceClass.override`
lets a host app that knows the handset better than a core count does say so.

This adds no dependency: the signal is `Platform.numberOfProcessors` from `dart:io`.

### The ladder was retuned

| tier | was | now |
|---|---|---|
| `low` | 640×360 · 450 kbps · 20 fps | 640×360 · 500 kbps · 20 fps |
| `sd` | 960×540 · 800 kbps · 25 fps | 960×540 · 900 kbps · **20 fps** |
| `hd` | 1280×720 · 1.7 Mbps · 30 fps | 1280×720 · **1.4 Mbps** · **24 fps** |
| `fullHd` | 1920×1080 · 3 Mbps · 30 fps | 1920×1080 · **2.5 Mbps** · **24 fps** |

No tier asks for more than 24 fps. Frame rate costs encoder time linearly and buys
very little on a talking head, so it is the cheapest thing to give up on a weak phone.

The capture rate is now capped as well, not just the encoding. Without that the camera
kept producing 30 fps and every surplus frame was colour-converted, run through the
effects processor, and handed to an encoder that discarded it — work paid for twice on
the devices that could least afford it.

### PK battles no longer double the host's uplink at full quality

A battle publishes the same camera into two rooms at once, and the cross-room copy
carried no publish options at all — it fell back to the engine's own defaults, which
at the old HD default meant roughly **4.6 Mbps out of a single phone**. It now goes out
one tier below the home room, which costs nothing visually because the host occupies
half the screen during a battle. Its microphone follows the same speech preset as the
home room instead of falling back to a music preset.

### Audio publishes as speech

Unset, the engine falls back to a 48 kbps music preset. A live room carries a talking
voice, which opus carries at 24 kbps with no audible loss. DTX is set explicitly rather
than inherited, so a default moving underneath us fails a test instead of quietly
doubling everyone's data.

### What did not change, and is worth knowing

Simulcast and adaptive stream stay exactly as they were, and they are the reason this
kit is structurally cheaper than the alternative regardless of the numbers above: a
104×150 guest tile pulls the 180p layer here, where in a kit without simulcast the same
thumbnail decodes the full stream. Every tier still publishes a small layer.

### Migration

Nothing to change. If you were relying on the 720p default, pass
`UTDLiveRoomConfig(videoQuality: UTDVideoQuality.hd)` explicitly — and read the table
above, because `hd` is now 24 fps.

## 2.4.0

**Crowded streams cost what a small one costs.** Every participant event — an
arrival, a departure, an avatar change — rebuilt the whole room: `jsonDecode` over
every participant's metadata, plus a new object and a copied attribute map for
each. One viewer arriving paid for all of them. Filling a room to 300 cost
1+2+...+300 = **45,150** operations, quadratic in room size and paid in bursts
exactly while the audience was arriving. The log line itself read
`participants.length`, so every event paid it twice.

A participant index now absorbs each event into a single entry. Measured:

    fill a room of 300     45,150 -> 300 decodes, 45,150 -> 300 builds
    one avatar change           300 -> 0 decodes

- **The viewer list is served from the index**, so a read costs nothing unless
  something changed, and a burst of arrivals notifies listeners once instead of
  once per arrival.
- **Roles are decoded once, when they change** — not for the whole room on every
  event, and not again on every read.
- **98 hot-path log calls no longer run in release.** `debugPrint` is not stripped
  from release builds; `utdLog` takes its message as a closure, so the string is
  never built outside debug.

Public API unchanged.


- **Video Effects could never activate on a live stream.** The engine resolves the per-platform
  entitlement from the `os` field on the token request and fails closed without it — and this kit
  never sent one. The parameter existed on `generateToken`, but nothing filled it and
  `UTDLiveRoom` did not pass it, so every live token arrived with no platform and the signed
  `videoEffects` claim came back `false` for every customer, however they had paid. (The audio kit
  has always reported it, which is why only live was affected.) The controller now resolves the
  platform itself when the caller does not supply one — no new dependency, `dart:io` answers the
  only question the entitlement asks. An app that already passes `os` still wins.

  A server-side change (2026-09-05) already restores the **Android + iOS** package on the kits in
  the field; this is what makes a **single-platform** licence resolvable at all.


## 2.3.0

Makes duplicate delivery diagnosable, and closes a stale-listener hole.

- **`dataFrameStream`** — the same messages as `dataStream`, plus the transport
  metadata the decoded payload cannot carry: the per-send `id` and the sender's
  identity. `dataStream` delivers the decoded payload alone, so an app had no
  way to tell ONE message delivered twice from TWO separate sends of identical
  content — which is the entire difference between a transport fault and a
  sender sending twice. `dataStream` is unchanged; nothing is injected into the
  payload map an integration already parses.
- **A handler from a released Room can no longer reach the app.**
  `EventsListener.dispose()` is async and the teardown does not await it: it
  cancels its twelve subscriptions one after another, so the data handler
  (eighth) stops only after seven awaits — and a connect retry builds the next
  Room immediately, with the previous teardown bounded to two seconds and left
  to finish in the background. Every handler now checks the Room generation it
  was created in, so the window is closed by construction rather than by
  microtask timing.

- `utd_media_client` floor raised to `^2.8.5`, which carries two correctness
  fixes this kit depends on: a replaced subscriber data channel no longer
  keeps delivering (the same duplicate shape this release makes diagnosable),
  and uplink audio quality is actually measured — loss and round-trip time
  were read from the wrong stats report and every speaker was reported as a
  flawless uplink.
## 2.2.0

Guest invitations become an ask, and the stage clears when people leave.
No breaking changes.

- **Inviting a guest no longer forces them live.** `inviteToSpeak` used to
  promote instantly: the viewer's publish permission flipped and the kit turned
  their camera and mic on, with no dialog and no way to refuse. It now sends a
  server-authoritative invitation — the target stays audience until they
  accept. Accept/decline, a built-in dialog (override with `onInvitationUI`),
  and `onInvitationFailed` for an accept that arrives too late. Set
  `UTDLiveRoomConfig.invitationTimeout` (or `expiresIn` per invite) to give the
  invitation a window; the engine enforces it and notifies both sides when it
  closes. `addToStage` still promotes immediately, for approving a raise-hand
  where a second confirmation makes no sense.
- **A guest's tile disappears when they leave.** `leave()` only disconnected;
  the stage state was never updated, so every other client kept rendering the
  departed guest. A guest now steps off the stage before disconnecting, and
  when the host ends the broadcast every guest is removed first — so the next
  live starts empty instead of showing the previous session's guests. The
  engine also cleans up on an unexpected disconnect (crash, network loss).

## 2.1.1

Hardening — no API changes.

- **The media audio profile is claimed at controller construction** — the
  native engine is built once per process by the first thing that touches it,
  and a host's camera preview could race the connect-time claim. See the new
  "Audio engine setup" README section: apps should also call
  `UtdmClient.initialize(mediaAudioProfile: true)` first thing in `main()`.
- pub.dev now lists the supported platforms (Android, iOS) explicitly.

## 2.1.0

Media audio profile — the stream no longer sounds like a phone call. No
breaking changes.

- **A live stream now runs in the platform's MEDIA audio profile, not the
  telephony one.** Before this, the OS treated a live stream as a phone call:
  Android sat in `MODE_IN_COMMUNICATION` (call volume, other apps blocked
  from the mic, "already in a call"), and on iOS the kit's Bluetooth routing
  set WebRTC's call profile — `playAndRecord` + `voiceChat` — on every join,
  viewers included: earpiece routing at call volume, and a session that needs
  microphone permission a viewer never granted, so it could fail to activate
  and play nothing at all.
- Now: a viewer gets a pure `playback` session (media volume, speaker/BT
  routing, no "in call" state, never touches the mic); a broadcaster records
  under `videoChat` (speaker-routed) instead of the telephony `voiceChat`;
  Android runs `MODE_NORMAL` + the `music` stream with WebRTC's software
  echo-cancellation/noise-suppression/AGC kept on the mic. Bluetooth routing
  still works on both platforms — on Android via a re-applied media config
  with forced device routing, on iOS implicitly from the media session.
- The flutter_webrtc speakerphone helper (which arms the iOS call profile) is
  funnelled through one platform-guarded call site, with tests pinning the
  session recipe per track state and validating every recipe against what
  AVAudioSession actually accepts per category.
- `utd_media_client` floor raised to `^2.8.1` (the `mediaAudioProfile`
  engine flag).

## 2.0.2

Documentation fix — no code changes.

- **`adminIdsResolver` doc now describes what actually happens:** resolved
  identities feed the HOST client's promotion targets, and the owner promotes
  them to `admin` via the owner-only role endpoint as they appear in the
  room. The doc previously described a client self-upgrade mechanism
  (`upgradeSelfRole`) that never existed in this kit — clients never
  self-assert admin.

## 2.0.1

Battery/network fixes — no breaking changes.

- **Background video pause (viewers).** When the app goes to the background,
  the kit now disables every remote video publication (the SFU stops
  forwarding video; nothing is decoded behind a dark screen) and re-enables
  it on resume. Audio keeps playing, publishing (host/guest camera) is
  unaffected, and Android OS Picture-in-Picture keeps its video. Opt out via
  the new `UTDLiveRoomConfig.pauseVideoInBackground` (default `true`).
- **Mini overlay speaking ring is event-driven** — reacts to
  `activeSpeakers` directly instead of a 1s polling timer.
- **`activeSpeakers` is now single-sourced** from the engine's
  active-speakers event; the state backstop poll no longer duplicates it and
  runs every 2s (was 300ms), only for mute/camera state.

## 2.0.0

### BREAKING — new media engine generation

- The kit now runs on `utd_media_client` (the UTD media engine client) instead
  of the previous third-party RTC client. Public media types are re-exported
  under the new names. Apps on 1.x keep working unchanged — 1.x stays on the
  old engine path; upgrade to 2.x deliberately, not via `pub upgrade`.

### Added — official server-signed token support

- **`UTDRoomController.adoptTokenResponse(UTDTokenResponse)`** — adopts a token
  minted outside the controller (your backend calling `POST /api/v1/token` with
  `X-App-Secret`): applies the per-user bearer to every in-room API client
  (stage/ban/role/participant) exactly like `generateToken` does. Idempotent.
- **`UTDLiveRoom.tokenProvider`** — new optional widget parameter (same shape
  as the audio-room kit's): supply a token from your backend and the widget
  adopts + connects with it, falling back to its own `generateToken` when the
  provider is unset, throws, or resolves null.

## 1.6.0

- **Developer-controlled video publish quality.** New `UTDVideoQuality` enum
  (`low` 360p / `sd` 540p / `hd` 720p / `fullHd` 1080p) exposed as
  `UTDLiveRoomConfig.videoQuality` and `UTDRoomController.setVideoQuality`
  (call before `connect`). The tier drives BOTH the camera capture resolution
  and the publish encoding (`defaultVideoPublishOptions.videoEncoding` +
  simulcast layers) for every local camera path: host self-preview → Go Live,
  guest go-live, `setCameraEnabled`, and reconnect re-publish. Default is
  **HD (720p)** — unchanged capture behavior, but the publish bitrate is now
  pinned to the tier (~1.7 Mbps for HD) instead of the engine's derived default.

## 1.5.1

- Distinguish a not-activated service from a ban on the token endpoint. A non-ban `403`
  (e.g. `Type 'live_stream' is not enabled for this project`) now throws the new
  `UTDServiceNotAvailableException` instead of `UTDBannedException`.
- The built-in connect-error view shows a distinct "not available" message and hides Retry
  for that refusal (retrying can't help). Adds `UTDRoomStrings.serviceNotAvailable` (EN + AR).

## 1.5.0

- **Video Effects entitlement (trusted, token-signed).** The kit now decodes a
  server-signed `videoEffects` entitlement from the join token (the engine
  resolves it per-platform against the requesting client's `os` at mint and
  stamps a boolean into the token's `metadata` claim) and threads it into the
  video-processor factory. Effects therefore run only when the customer has
  activated + paid for the current platform; unentitled sessions get a
  passthrough processor. The signature is read client-side WITHOUT verifying it
  (the SFU verifies the token on join); the processor is the authoritative gate.
  - **Breaking:** the processor factory now receives the entitlement —
    `UTDLiveRoomConfig.buildVideoProcessor` and
    `UTDRoomController.setVideoProcessorFactory` changed from
    `TrackProcessor Function()?` to `TrackProcessor Function(bool entitled)?`.
    Forward the flag to your processor, e.g.
    `(entitled) => VideoEffectsProcessor.create(entitled: entitled)`.
  - **New** `UTDRoomController.videoEffectsEntitled` getter (valid after
    `connect`) so UI can surface an "activate to unlock" hint.
  - **Backward-compatible / fail-open:** a token with no `videoEffects` claim
    (older engine) keeps effects working; only an explicit `false` disables them.

## 1.4.0

- **Seat grid → unbounded stage.** A live room is no longer a fixed 4-tile seat
  grid (host on seat 0 + up to 3 guest tiles). `live_stream` is now ALWAYS the
  engine's **unbounded seatless stage**: the media room is uncapped
  (`maxParticipants: 0`) so viewers are unlimited, and this package decides how
  many co-host tiles to surface (still 4 by default — the cap is now purely a UI
  choice, not an engine limit). Every non-owner joins as `audience`; the host
  promotes co-publishers post-join.
- **Type-first token.** `generateToken` now sends `type: 'live_stream'` to
  `POST /api/v1/token` and **no longer sends `service`/`kind` or
  `seat_count`/`seat_mode`/`host_seat`** — those are ignored for `live_stream`.
  The engine still accepts the legacy `service`(`rooms`)+`kind`(`live`) fields,
  so an un-migrated app keeps working; this version opts into the canonical type.
  The same `app_id`/`app_key` works for every product type the project has
  enabled — `type` is a per-request field, not a credential. A request for a type
  the project hasn't enabled returns
  `403 "Type 'live_stream' is not enabled for this project"`.
- **Publishing decoupled from moderation.** Roles are server-authoritative and
  the engine clamps a non-owner's claimed role to `audience` (a client can no
  longer self-grant publish by claiming `role: 'host'`):
  - `host` — the verified room owner (publishes **and** moderates).
  - `guest` — a host-invited co-publisher (publishes only).
  - `admin` — an owner-promoted **moderator** that moderates only and is **never
    on camera** (decoupled — promoting to admin no longer grants a tile).
  - `audience` — default (neither).
- **New `stage_api`** (`UTDStageApi`, exported via `stage_api.dart`) for the
  `live_stream` stage endpoints (all `live_stream`-only; the engine returns `400`
  on a seated/non-`live_stream` room and `403` if `live_stream` isn't enabled):
  - `getStage` → `GET /api/v1/rooms/:name/stage` → `{ members: [{ identity, name, role }] }`
    (publishers = host + guests).
  - `addToStage` → `POST /api/v1/rooms/:name/stage/add` `{ target_identity }`
    (host/admin → grants publish, sets role `guest`).
  - `removeFromStage` → `POST /api/v1/rooms/:name/stage/remove` `{ target_identity }`
    (host/admin → back to `audience`).
  - `leaveStage` → `POST /api/v1/rooms/:name/stage/leave` (self step-down).
  - `requestStage` → `POST /api/v1/rooms/:name/stage/request` (viewer raise-hand;
    the engine notifies host/admins via a `_stage_request` data message — no
    server-side queue).

  The actor is resolved server-side from the per-user bearer; `identity` rides
  the body as a dual-mode fallback. Stage state arrives over the data channel as
  `_stage_update` (roster) and via the `_stage` room-metadata key for late
  joiners; `_stage_request` is the raise-hand ping.
- **Moderator promotion** reuses the existing role endpoint —
  `PUT /api/v1/rooms/:name/participants/:identity/role` `{ role: 'admin' }`,
  **owner-only**. On a stage room this grants moderation but **not** publish; the
  engine refuses (`409`) to add an `admin` to the stage to keep the two
  capabilities disjoint (demote first).
- **Removed `seat_api` and `speaker_api`** along with the invite/request-to-go-
  live **invitation handshake** (`/seats/*`, `/speakers/*` including
  `speakers/invite` + `invitations/:id/accept|decline`). The live room is the
  stage now; seats/speakers remain in `utd_audio_room_kit` (and on the engine for
  `audio_room` + the legacy live kit) but are gone from this package.
  **Breaking** for integrators driving seats/speakers directly: switch to
  `UTDStageApi`.
- **Minimum engine version:** requires an engine build with the type-first token
  path and the `live_stream` stage endpoints (`enabled_types` + `/stage/*`).
  Older engines that only understand `service`/`kind` will reject the `type`
  field — stay on `1.3.0` against those until the engine is upgraded.

## 1.3.0

- No-backend credentials (recommended): pass `UTDLiveRoom(appKey: ...)` /
  `UTDRoomController.initApi(appKey: ...)` — the project's publishable **app key**. The kit
  mints tokens directly from the engine (`X-App-Key` on `POST /api/v1/token`), and the engine
  signs the returned per-user `user_token` with the project `server_secret` **server-side**, so
  the secret never ships in the app and no integrator backend is required. The kit applies that
  `user_token` as the `Authorization: Bearer` for all in-room/moderation calls (persisted across
  `initApi` re-inits, so it survives restore-from-minimize).
- **Removed `tokenProvider`** and its `UTDTokenRequest` / `UTDTokenBundle` / `UTDTokenProvider`
  types (added in 1.2.0). The no-backend `appKey` flow above replaces it. **Breaking** for
  integrators who adopted `tokenProvider`: migrate to `appKey`.
- **Removed `serverSecret`** from `UTDLiveRoom` and `UTDRoomController.initApi` (deprecated in
  1.2.0). Shipping the project secret in an app let anyone extract it and mint tokens for any
  identity/room. **Breaking**: `appKey` is now the only credential and is required on `UTDLiveRoom`.
  The legacy `X-App-Secret` header path is gone (`UTDApiClient` no longer takes `appSecret`).
- A leaked `app_key` cannot forge bearers offline or call the server-to-server API, and rotates
  independently via the engine `regenerate-credentials` admin endpoint.

## 1.2.0

- Secure credential mode: new `tokenProvider` callback mints tokens via the
  integrator's own backend (which holds the project secret and authenticates the
  real user) instead of embedding `serverSecret` in the app. The kit never sees
  the secret; the returned per-user `user_token` becomes the `Authorization:
  Bearer` for all in-room/moderation REST calls.
- Deprecate `serverSecret` on `UTDLiveRoom` and `UTDRoomController.initApi`
  (now optional). Shipping it in an app lets anyone extract it and mint tokens
  for any identity/room. Existing callers keep working in legacy/dual mode.
- Add the `UTDTokenRequest`, `UTDTokenBundle`, and `UTDTokenProvider` types
  (exported via `token_provider.dart`); `UTDTokenResponse` gains `userToken`.
- The secure-mode per-user bearer is persisted on the controller and re-applied
  whenever the API clients are rebuilt (e.g. restore-from-minimize re-inits
  without re-minting a token), so in-room/moderation calls stay authenticated.
- `generateToken` validates the `tokenProvider` bundle and throws
  `UTDTokenException` on an empty token/url instead of failing later in connect.

## 1.1.0

- Single-active-session enforcement: send a stable per-install `device_id`
  (persisted via `shared_preferences`, auto-resolved in `generateToken`) and
  handle the `_kicked` (`signed_in_elsewhere`) data event through the existing
  exit funnel with a distinct "signed in on another device" notice and dialog.
- Add `UTDRateLimitedException` for `429` responses from the token endpoint.
- Split the API into separate token (`udt-stream.com`) and engine
  (`engine.udt-stream.com`, grey-cloud) clients; configure via the new
  `engineBaseUrl` parameter on `initApi`.
- Security: stop mirroring user attributes into participant metadata
  (server-owned, spoofing vector); chat text/sender name are treated as
  untrusted and rendered plain-text only.

## 1.0.0

- Initial standalone release. Extracted from the Tempo-Live monorepo into its
  own package repository.
- Real-time video live room (host camera + up to 3 guest video tiles) built
  on the same seat state machine as `utd_audio_room_kit`.
- Camera tiles, invite / request-to-go-live, host force-control of guest media,
  real-time chat over the data channel, tiered reconnection, and
  minimize / Android OS Picture-in-Picture.
- Pairs with `utd_video_effects_kit` via
  `UTDLiveRoomConfig.buildVideoProcessor` (a video track processor) for
  real-time filters / beauty effects.

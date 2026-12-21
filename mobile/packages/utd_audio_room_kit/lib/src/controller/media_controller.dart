import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:utd_media_client/utd_media_client.dart';

import '../core/audio_mode.dart';
import '../core/constants.dart';
import '../core/room_manager.dart';
import '../core/log.dart';

/// Where the room's sound comes out. The default is the loudspeaker (or a connected Bluetooth / wired / USB headset ahead of it); the
/// earpiece is an explicit choice of the app and is never picked by the kit by itself.
enum UTDAudioOutput {
  /// The loudspeaker, with a connected headset ahead of it. The default for a voice room, for a listener and a speaker.
  speaker,

  /// The earpiece (phone-call style). Only when the app asks for it with [UTDMediaController.setAudioOutput].
  earpiece,
}

/// How the AI noise suppression treats the local voice.
enum UTDVoiceMode {
  /// Speech: the noise suppression runs as usual.
  speech,

  /// Singing or music: the noise suppression leaves the voice alone.
  music,
}

/// Controls mic, camera, and speaker state.
/// Mic/camera/speaker controls.
class UTDMediaController {
  final UTDRoomManager _roomManager;

  UTDMediaController(this._roomManager);

  /// The SDK session's events (mute/unmute, permissions, subscriptions). They outlive a media room that the SDK's recovery
  /// replaces, so this keeps [isMicEnabled] in sync with server/host-initiated mutes across a recovery too.
  StreamSubscription<RoomEvent>? _eventsSub;

  /// Whether the local mic is enabled.
  final ValueNotifier<bool> isMicEnabled = ValueNotifier(false);

  /// Where the room's sound goes. See [UTDAudioOutput]; change it with [setAudioOutput].
  final ValueNotifier<UTDAudioOutput> audioOutput = ValueNotifier(UTDAudioOutput.speaker);

  /// Chooses the output. [UTDAudioOutput.earpiece] is the app's explicit choice (the kit keeps it through seat changes, devices coming
  /// and going, and reconnects); [UTDAudioOutput.speaker] puts the room back on the loudspeaker (a connected headset still goes first).
  /// This does not mute the room: use [setSpeakerOn] for that.
  Future<void> setAudioOutput(UTDAudioOutput output) async {
    if (_disposed) return;
    audioOutput.value = output;
    if (output == UTDAudioOutput.earpiece) {
      try {
        await Hardware.instance.setSpeakerphoneOn(false);
      } catch (e) {
        utdLog(() => '[UTDMediaController] setAudioOutput(earpiece) failed: $e');
      }
      return;
    }
    await applyBluetoothAudioRouting();
  }

  /// Back to the default output (the user left): the next room does not inherit an earpiece choice.
  void resetAudioOutput() {
    if (!_disposed) audioOutput.value = UTDAudioOutput.speaker;
  }

  // ── Keeping the room on the speaker ──
  //
  // The audio library re-applies its own configuration whenever the number of audio tracks changes (a speaker takes or leaves a seat,
  // including the local user), and the phone moves the output when a charger or a headset comes and goes. Each of those used to leave
  // the room on the earpiece, quietly and low, until the next join. The route is therefore re-asserted after each of them.
  Timer? _routeTimer;
  Timer? _routeAgainTimer;
  StreamSubscription<List<MediaDevice>>? _deviceSub;

  /// Test seam: what runs instead of [applyBluetoothAudioRouting].
  @visibleForTesting
  Future<void> Function()? debugRouteApply;

  /// Test seam: the waits of the route keeper.
  @visibleForTesting
  Duration routeSettle = const Duration(milliseconds: 300);
  @visibleForTesting
  Duration routeSecondLook = const Duration(seconds: 2);

  @visibleForTesting
  void debugStartRouteKeeping() => _startRouteKeeping();

  void _startRouteKeeping() {
    _deviceSub?.cancel();
    // The device list is read by the media client's own singleton, asynchronously, the first time it is touched; a platform without the
    // plugin (a unit test, a headless run) fails there, and that failure must not escape as an unhandled error of the join.
    runZonedGuarded(
      () => _deviceSub = Hardware.instance.onDeviceChange.stream.listen((_) => scheduleRouteCheck()),
      (e, _) => utdLog(() => '[UTDMediaController] device watch unavailable: $e'),
    );
    // As soon as the connection is up (the join, and every reconnect): a listener who joins a room where somebody is already speaking has
    // its audio track subscribed INSIDE the connect, before any listener of ours exists, so no event announces it.
    _roomManager.connectionState.removeListener(_onConnectionForRoute);
    _roomManager.connectionState.addListener(_onConnectionForRoute);
  }

  void _onConnectionForRoute() {
    if (_roomManager.connectionState.value == UTDConnectionState.connected) scheduleRouteCheck();
  }

  void _stopRouteKeeping() {
    _routeTimer?.cancel();
    _routeAgainTimer?.cancel();
    _routeTimer = null;
    _routeAgainTimer = null;
    _deviceSub?.cancel();
    _deviceSub = null;
    _roomManager.connectionState.removeListener(_onConnectionForRoute);
  }

  /// Asks for the route to be re-asserted shortly (and once more a little later, when the native side has finished its own changes).
  /// Nothing happens when the app chose the earpiece or muted the room.
  @visibleForTesting
  void scheduleRouteCheck() {
    if (_disposed || audioOutput.value != UTDAudioOutput.speaker || !isSpeakerOn.value) return;
    _routeTimer?.cancel();
    _routeTimer = Timer(routeSettle, () async {
      await _keepRoute();
      _routeAgainTimer?.cancel();
      _routeAgainTimer = Timer(routeSecondLook, _keepRoute);
    });
  }

  Future<void> _keepRoute() async {
    if (_disposed || audioOutput.value != UTDAudioOutput.speaker || !isSpeakerOn.value) return;
    if (_roomManager.connectionState.value != UTDConnectionState.connected) return;
    final probe = debugRouteApply;
    if (probe != null) return probe();
    await applyBluetoothAudioRouting();
  }

  /// How the AI noise suppression treats the local voice: [UTDVoiceMode.speech] (the default) or [UTDVoiceMode.music] (a singing or music
  /// seat). Change it with [setVoiceMode]; it returns to speech when the user leaves the room.
  final ValueNotifier<UTDVoiceMode> voiceMode = ValueNotifier(UTDVoiceMode.speech);

  /// Chooses [mode] for the local voice. In music mode the noise suppression leaves the voice alone (the speech-oriented model would
  /// clip a song); without it a singer is processed as speech. Answers whether the audio library took the change: false on a build
  /// without the noise-suppression stage, on another platform, and when it is already in that mode. [voiceMode] follows the answer, so
  /// a screen never shows a mode that is not applied.
  Future<bool> setVoiceMode(UTDVoiceMode mode) async {
    if (_disposed || voiceMode.value == mode) return false;
    final applied = await UtdmAudioProcessing.setMusicMode(mode == UTDVoiceMode.music);
    if (applied && !_disposed) voiceMode.value = mode;
    return applied;
  }

  /// Back to speech (the user left): the native switch is process-wide, so the next room must not start in music mode.
  Future<void> resetVoiceMode() async {
    if (_disposed || voiceMode.value == UTDVoiceMode.speech) return;
    voiceMode.value = UTDVoiceMode.speech;
    await UtdmAudioProcessing.setMusicMode(false);
  }


  /// Whether the local camera is enabled.
  final ValueNotifier<bool> isCameraEnabled = ValueNotifier(false);

  /// Whether the speaker is on.
  final ValueNotifier<bool> isSpeakerOn = ValueNotifier(true);

  /// Whether all remote audio is muted (speaker button state).
  final ValueNotifier<bool> isAllRemoteAudioMuted = ValueNotifier(false);

  /// Whether the LOCAL participant may publish (mic/camera). Driven by
  /// [ParticipantPermissionsUpdatedEvent]. On demotion the engine revokes
  /// publish and stops the user's tracks — gate the mic/camera UI on this.
  final ValueNotifier<bool> canPublish = ValueNotifier(true);

  /// Whether the local user was muted by a host/admin (as opposed to muting
  /// themselves). Set ONLY by the `_force_mute` data message from the admin's
  /// mute action — self-mute never touches this. While true, the user cannot
  /// unmute themselves; a host/admin unmute clears it (see [applyAdminUnmute]).
  ///
  /// This is deliberately SEPARATE from the track-derived
  /// [UTDRoomController.mutedParticipants]: a self-mute and an admin-mute both
  /// disable the same RTC track, so track state alone cannot tell them apart.
  ///
  /// One-directional reconciliation IS safe, though: an admin-mute always mutes
  /// the RTC track, so a track that is *live* cannot be admin-muted — see the
  /// backstop in `UTDRoomController._startSpeakingPoll` which clears a stale flag
  /// when the local track is unmuted (self-heals a `_force_mute:false` that was
  /// missed while briefly disconnected).
  final ValueNotifier<bool> mutedByAdmin = ValueNotifier(false);

  /// Monotonic guard for publish operations. Bumped by [cancelPendingPublish]
  /// (room leave) and [dispose]: any mic/camera op that was queued or awaited
  /// across the bump must not apply state afterwards.
  int _opEpoch = 0;

  /// The in-flight mic publish, if any. Room teardown awaits it (bounded by
  /// [UTDConstants.mediaOpTimeout]) so disconnect can't dispose the local audio
  /// track while the SDK is mid-publish — that race is exactly the live
  /// `addTransceiver track-is-null` fatal (publish resolves engine.addTrack,
  /// then reads `track.mediaStreamTrack` AFTER the track was disposed).
  Future<void>? _pendingMicOp;

  /// Whether a publish may be started right now: the controller is live and the
  /// room is genuinely connected. Publishing while connecting/reconnecting/
  /// tearing down is the addTransceiver-on-disposed-track crash window.
  bool get _canStartPublish =>
      !_disposed &&
      _roomManager.connectionState.value == UTDConnectionState.connected;

  /// Invalidate any queued publish and wait for an in-flight one to settle.
  /// MUST be called on room leave BEFORE the room disconnects, so the local
  /// track can't be disposed underneath a publish that already passed the
  /// entry guards (the SDK's addTransceiver would then see a null track).
  Future<void> cancelPendingPublish() async {
    _opEpoch++;
    final pending = _pendingMicOp;
    if (pending != null) {
      try {
        await pending;
      } catch (_) {
        // Already surfaced by the op's own catch; teardown proceeds regardless.
      }
      _pendingMicOp = null;
    }
    await _roomManager.session.cancelPendingPublish();
  }

  /// Toggle microphone on/off.
  /// Turns the microphone on.
  Future<void> toggleMicrophone() => setMicrophoneEnabled(!isMicEnabled.value);

  /// Set microphone to a specific state.
  Future<void> setMicrophoneEnabled(bool enabled) async {
    final lp = _roomManager.localParticipant;
    if (lp == null) {
      utdLog(() => '[UTDMediaController] setMicrophoneEnabled($enabled) — localParticipant is NULL, cannot set mic');
      return;
    }
    // Publishing (enabled=true) on a room that is not connected hands the SDK a
    // track that teardown/reconnect can dispose mid-publish → the live
    // `addTransceiver track-is-null` fatal. Refuse at the entry instead.
    if (enabled && !_canStartPublish) {
      utdLog(() => '[UTDMediaController] setMicrophoneEnabled($enabled) refused — '
          'room not connected (state=${_roomManager.connectionState.value})');
      return;
    }
    // Admin/host force-mute: refuse a self-initiated UNMUTE while it holds. An
    // admin unmute clears the flag first (via [applyAdminUnmute]) so a later
    // unmute passes. Self-mute never sets mutedByAdmin, so a normal
    // self-mute→self-unmute is unaffected. (The gate only applies to enable=true;
    // a mute/disable is always allowed.)
    if (enabled && mutedByAdmin.value) {
      utdLog(() => '[UTDMediaController] setMicrophoneEnabled(true) refused — '
          'muted by admin');
      return;
    }

    utdLog(() => '[UTDMediaController] setMicrophoneEnabled($enabled) — localParticipant found, setting mic...');
    final epoch = _opEpoch;
    Future<void>? op;
    try {
      // The SDK session publishes: it waits (up to 8 s) for the server's publish grant when it has not arrived yet, bounds the
      // media operation at 10 s, and tracks it so a leave can await it before the room is torn down.
      op = _roomManager.session.setMicrophone(enabled);
      _pendingMicOp = op;
      await op;
      // The room was left/disposed while the op was in flight: the track is
      // being torn down, so the stale result must not flip the UI state.
      if (_disposed || epoch != _opEpoch) return;
      isMicEnabled.value = enabled;
      utdLog(() => '[UTDMediaController] setMicrophoneEnabled SUCCESS — mic is now $enabled');
    } catch (e) {
      utdLog(() => '[UTDMediaController] setMicrophoneEnabled FAILED: $e');
    } finally {
      if (identical(_pendingMicOp, op)) _pendingMicOp = null;
    }
  }

  /// Opens the microphone capture MUTED (see `UTDMutedMicPreparer`): the track is published disabled and muted once the server has granted
  /// publish. [isMicEnabled] stays false. Throws when the room is not ready (not connected, disposed): nothing was opened.
  Future<void> prepareMutedMicrophone() async {
    if (_disposed || _roomManager.localParticipant == null || !_canStartPublish) {
      throw StateError('the room is not ready to open the microphone');
    }
    await _roomManager.session.publishMicrophoneMuted();
  }

  /// Closes the microphone for real (the track is unpublished and its capture stopped) and shows the microphone as off.
  Future<void> releaseMicrophoneCapture() async {
    if (_disposed) return;
    await _roomManager.session.releaseMicrophone();
    isMicEnabled.value = false;
  }

  /// Set the admin-mute flag. Called by the controller when a `_force_mute`
  /// data message arrives for the local user. No-op after dispose.
  void setMutedByAdmin(bool value) {
    if (_disposed) return;
    if (mutedByAdmin.value != value) mutedByAdmin.value = value;
  }

  /// Apply a host/admin UNMUTE for the local user: clears [mutedByAdmin] so the
  /// user can toggle their own mic again.
  ///
  /// Deliberately does NO track op. The admin-unmute REST call already re-enabled
  /// the RTC track server-side (the engine dispatches an unmute to this client),
  /// so the mic returns to live on its own. Calling setMicrophoneEnabled(false)
  /// here would FIGHT that — re-muting a track the server just unmuted, creating a
  /// hot-mic-then-mute flip. Clearing the flag only keeps the local state
  /// consistent with the RTC state the REST call established.
  void applyAdminUnmute() {
    if (_disposed) return;
    if (mutedByAdmin.value) mutedByAdmin.value = false;
  }

  /// Subscribe to RTC mute/unmute events for the local mic.
  ///
  /// A host/admin server-side mute (UTD API `POST /seats/{i}/mute`) mutes the
  /// local published track via the RTC engine without going through [toggleMicrophone]
  /// or [setMicrophoneEnabled], so [isMicEnabled] would otherwise go stale and
  /// the controls-bar mic icon would keep showing the old state. Listening to
  /// [TrackMutedEvent]/[TrackUnmutedEvent] keeps [isMicEnabled] authoritative.
  ///
  /// Call after the room is connected (idempotent — safe to call again).
  void startListening() {
    final room = _roomManager.room;
    if (room == null) {
      utdLog(() => '[UTDMediaController] startListening — room is null, skipping');
      return;
    }
    // Seed the initial publish permission from the local participant.
    final lp = room.localParticipant;
    if (lp != null) canPublish.value = lp.permissions.canPublish;

    _eventsSub?.cancel();
    _eventsSub = _roomManager.session.events.listen(_onRoomEvent);
    _startRouteKeeping();
    scheduleRouteCheck();
  }

  /// Test seam: a room event, as the session delivers it.
  @visibleForTesting
  void debugOnRoomEvent(RoomEvent e) => _onRoomEvent(e);

  void _onRoomEvent(RoomEvent e) {
    if (_disposed) return;
    if (e is TrackMutedEvent) {
      _syncLocalMic(e.participant, e.publication, micOn: false);
    } else if (e is TrackUnmutedEvent) {
      _syncLocalMic(e.participant, e.publication, micOn: true);
      _applyRemoteMuteTo(e.participant, e.publication);
    } else if (e is TrackSubscribedEvent) {
      _enforceRemoteMuteOnNewTrack(e);
    } else if (e is ParticipantPermissionsUpdatedEvent) {
      _syncCanPublish(e);
    }
    // The room events after which the route is re-asserted: a local track published or unpublished (you take or leave a seat), a remote
    // track subscribed or unsubscribed (the first speaker arrives, the last one leaves: a listener has no local track, and each of those
    // changes the audio configuration of the audio library), and a reconnect.
    if (e is LocalTrackPublishedEvent ||
        e is LocalTrackUnpublishedEvent ||
        e is TrackSubscribedEvent ||
        e is TrackUnsubscribedEvent ||
        e is RoomReconnectedEvent) {
      scheduleRouteCheck();
    }
  }

  /// Re-applies "mute all remote audio" to tracks that are subscribed AFTER the
  /// mute-all toggle. [muteAllRemoteAudio] only loops over participants present
  /// at call time, so a late joiner (or someone who publishes their mic later)
  /// would otherwise play out loud while the UI still shows "sound off". This
  /// keeps the actual track state in sync with [isAllRemoteAudioMuted].
  void _enforceRemoteMuteOnNewTrack(TrackSubscribedEvent event) {
    if (_disposed) return;
    if (!isAllRemoteAudioMuted.value) return;
    if (event.publication.source != TrackSource.microphone) return;
    final localId = _roomManager.localParticipant?.identity;
    if (event.participant.identity == localId) return;
    event.publication.disable();
  }

  /// Brings ONE remote microphone in line with the speaker state, on the event
  /// that was never being watched: a remote **unmute**.
  ///
  /// Subscribing covered a newcomer, and the toggle covered whoever was
  /// publishing at the moment it was pressed. Nobody covered the ordinary case
  /// in between: a participant already in the room, already subscribed, who
  /// simply starts talking. With the speaker off they came through at full
  /// volume, which is how an integrator reported it — "mute applies to whoever
  /// was there, and anyone who speaks afterwards is heard anyway".
  ///
  /// It also heals the other direction: with the speaker ON, a publication left
  /// disabled by an earlier mute is enabled again, so a listener cannot end up
  /// permanently deaf to one person.
  void _applyRemoteMuteTo(Participant participant, TrackPublication pub) {
    if (_disposed) return;
    if (pub.source != TrackSource.microphone) return;
    if (pub is! RemoteTrackPublication) return;
    final localId = _roomManager.localParticipant?.identity;
    if (participant.identity == localId) return;
    try {
      isAllRemoteAudioMuted.value ? pub.disable() : pub.enable();
    } catch (_) {}
  }

  /// Updates [canPublish] from a permissions event, but only for the LOCAL
  /// participant. On a demotion (publish revoked) the engine stops the user's
  /// tracks; reflect that locally so the mic icon doesn't go stale.
  void _syncCanPublish(ParticipantPermissionsUpdatedEvent event) {
    if (_disposed) return;
    final localId = _roomManager.localParticipant?.identity;
    if (localId == null || event.participant.identity != localId) return;
    final allowed = event.permissions.canPublish;
    if (canPublish.value != allowed) {
      utdLog(() => '[UTDMediaController] local canPublish=$allowed via '
          'ParticipantPermissionsUpdatedEvent');
      canPublish.value = allowed;
    }
    if (!allowed && isMicEnabled.value) {
      isMicEnabled.value = false;
    }
    // A demoted user has no seat, so an admin-mute no longer applies — clear it
    // so a phantom block doesn't survive a later re-promotion.
    if (!allowed && mutedByAdmin.value) {
      mutedByAdmin.value = false;
    }
  }

  /// Updates [isMicEnabled] from a track mute/unmute event, but only for the
  /// LOCAL participant's microphone track (ignores remote participants, the
  /// camera, and screen-share tracks).
  /// Fired for EVERY participant whose microphone track is muted or unmuted.
  ///
  /// The room controller rides this to keep its participant index current — it
  /// is what replaced the 300ms sweep of the whole room. These events were
  /// already being received here, so nothing extra is subscribed for it.
  void Function(String identity, bool micOn)? onParticipantMicChanged;

  /// Test seam: the local mic's track was muted / unmuted by the engine.
  @visibleForTesting
  void debugLocalTrackChanged({required bool micOn}) => _applyLocalMicState(micOn);

  void _applyLocalMicState(bool micOn) {
    // The ENGINE unmuted the local track. A self-unmute cannot do it while the admin mute holds (it is refused), so this
    // is the real end of the admin mute: clear the flag. A mute event never sets it (that is the `_force_mute` message).
    if (micOn && mutedByAdmin.value) mutedByAdmin.value = false;
    if (isMicEnabled.value != micOn) {
      utdLog(() => '[UTDMediaController] local mic ${micOn ? "unmuted" : "muted"} '
          'via RTC event — syncing isMicEnabled=$micOn');
      isMicEnabled.value = micOn;
    }
  }

  void _syncLocalMic(
    Participant participant,
    TrackPublication publication, {
    required bool micOn,
  }) {
    if (_disposed) return;
    if (publication.source != TrackSource.microphone) return;

    // Announce first, for every participant; the local-only sync below is a
    // separate concern (the controls-bar icon).
    onParticipantMicChanged?.call(participant.identity.toString(), micOn);

    final localId = _roomManager.localParticipant?.identity;
    if (localId == null || participant.identity != localId) return;
    _applyLocalMicState(micOn);
  }

  /// Stop listening to track mute/unmute events.
  void stopListening() {
    _eventsSub?.cancel();
    _eventsSub = null;
    _stopRouteKeeping();
  }

  /// Toggle camera on/off.
  Future<void> toggleCamera() => setCameraEnabled(!isCameraEnabled.value);

  /// Set camera to a specific state.
  Future<void> setCameraEnabled(bool enabled) async {
    final lp = _roomManager.localParticipant;
    if (lp == null) return;
    // Same publish-on-dead-room guard as the mic (addTransceiver crash class).
    if (enabled && !_canStartPublish) {
      utdLog(() => '[UTDMediaController] setCameraEnabled($enabled) refused — '
          'room not connected (state=${_roomManager.connectionState.value})');
      return;
    }

    final epoch = _opEpoch;
    try {
      await _roomManager.session.setCamera(enabled);
      if (_disposed || epoch != _opEpoch) return;
      isCameraEnabled.value = enabled;
    } catch (e) {
      utdLog(() => '[UTDMediaController] setCameraEnabled FAILED: $e');
    }
  }

  /// Switch between front and back camera.
  Future<void> switchCamera() async {
    if (_roomManager.localParticipant == null) return;
    await _roomManager.session.switchCamera();
  }

  /// Set speaker on or off.
  ///
  /// OFF must SILENCE the room, not merely reroute: under the media profile
  /// neither platform routes a room to the earpiece (iOS runs a playback
  /// session; Android runs USAGE_MEDIA under MODE_NORMAL), so the plain
  /// speakerphone toggle was a no-op with a lying icon — the button showed
  /// muted while the room kept playing. Disable every remote audio track too
  /// (current AND future — [_enforceRemoteMuteOnNewTrack] re-applies the flag
  /// on new subscriptions). Same owner-decided semantic as the live kit
  /// (2026-06-11): the volume button mutes the room. State first, routing
  /// last and guarded — a routing hiccup must never leave the mute half-set.
  Future<void> setSpeakerOn(bool on) async {
    muteAllRemoteAudio(!on);
    isSpeakerOn.value = on;
    // The SDK session does the routing in the media profile (it silences the room, then routes; a routing failure is
    // swallowed there, so the mute is never left half-set).
    await _roomManager.session.setSpeakerOn(on);
  }

  /// Route audio to a connected Bluetooth headset when one is available,
  /// otherwise to the loudspeaker. Uses WebRTC's native BT-preferring routing
  /// (not the plain speakerphone toggle, which ignores Bluetooth). This is the
  /// correct default for a public audio room and the fix for "audio plays from
  /// the phone speaker instead of Bluetooth". Re-call it on device changes.
  Future<void> setSpeakerPreferBluetooth() async {
    await UTDAudioMode.preferBluetoothRouting(UTDAudioProfile.media);
    isSpeakerOn.value = true;
  }

  /// THE Bluetooth fix, in the media (non-call) profile: re-applies the audio configuration with device routing forced, so
  /// Bluetooth takes effect for playback AND mic capture WITHOUT re-arming the call profile. The logic is the SDK's
  /// (`UTDAudioMode.applyBluetoothRouting`), the one place that may name an audio configuration. Call it AFTER the room
  /// connected and AFTER the local mic track was published, and again on a device change or a reconnect.
  Future<void> applyBluetoothAudioRouting() async {
    if (await UTDAudioMode.applyBluetoothRouting(UTDAudioProfile.media)) isSpeakerOn.value = true;
  }

  /// Toggle speaker.
  Future<void> toggleSpeaker() async {
    await setSpeakerOn(!isSpeakerOn.value);
  }

  /// Mute or unmute all remote audio playback.
  /// Mutes or unmutes every remote audio stream at once.
  void muteAllRemoteAudio(bool mute) {
    // The SDK walks the remote tracks (synchronously, before its first await) and keeps its own flag for tracks that arrive
    // later; the kit's flag is set here, now.
    unawaited(_roomManager.session.muteAllRemoteAudio(mute).catchError((Object e) {
      utdLog(() => '[UTDMediaController] muteAllRemoteAudio($mute) failed: $e');
    }));
    isAllRemoteAudioMuted.value = mute;
  }

  bool _disposed = false;

  /// Dispose resources.
  void dispose() {
    if (_disposed) return;
    _disposed = true;
    // Invalidate any queued/in-flight publish so it can neither start nor
    // apply state against the dead controller.
    _opEpoch++;
    _eventsSub?.cancel();
    _eventsSub = null;
    if (voiceMode.value == UTDVoiceMode.music) unawaited(UtdmAudioProcessing.setMusicMode(false));
    voiceMode.dispose();
    _stopRouteKeeping();
    audioOutput.dispose();
    isMicEnabled.dispose();
    isCameraEnabled.dispose();
    isSpeakerOn.dispose();
    isAllRemoteAudioMuted.dispose();
    canPublish.dispose();
    mutedByAdmin.dispose();
  }
}

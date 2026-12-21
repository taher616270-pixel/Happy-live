import 'dart:io' show Platform;

import 'package:flutter/foundation.dart';
import 'package:flutter_webrtc/flutter_webrtc.dart' as rtc;
import 'package:utd_media_client/utd_media_client.dart';
import 'package:permission_handler/permission_handler.dart';

import '../core/audio_mode.dart';
import '../core/local_media_ops.dart';
import '../core/permission_prompt.dart';
import '../core/room_manager.dart';
import '../models/video_quality.dart';
import '../core/log.dart';

/// Controls mic, camera, and speaker state.
/// Mic/camera/speaker controls.
class UTDMediaController {
  final UTDRoomManager _roomManager;

  UTDMediaController(this._roomManager) : ops = UTDLocalMediaOps(_roomManager);

  /// The calls on the local participant and the preview track (a test seam; the default is what the controller always did).
  @visibleForTesting
  UTDLocalMediaOps ops;

  /// When true, switching the camera off while live only disables the track and keeps the camera open, so switching it on again is immediate
  /// (no `getUserMedia`, no freeze of the screen). Default false: the camera is closed when it is switched off, as before 4.3.1 (the camera
  /// light goes off). Set from `UTDLiveRoomConfig.keepCameraOpenOnMute`. The host's preview before Go Live always keeps the camera open.
  bool keepCameraOpenOnMute = false;

  /// True while the host is on the pre-live screen (the local preview, before Go Live). Nothing of the camera or the microphone is published
  /// then: [isCameraEnabled] and [isMicEnabled] show what Go Live will publish.
  final ValueNotifier<bool> isPreLive = ValueNotifier(false);

  /// Test seam: enter the pre-live state the way a started preview does.
  @visibleForTesting
  void debugBeginPreLive() {
    _beginPreLive();
    isCameraEnabled.value = true;
  }

  /// Enters the pre-live state (once): the microphone starts as "on" because that is what [goLive] publishes by default.
  void _beginPreLive() {
    if (isPreLive.value) return;
    isPreLive.value = true;
    isMicEnabled.value = true;
  }

  /// One publish change at a time (camera, microphone and Go Live share the line), in the order the taps came: a second tap that arrives
  /// while the first is still switching reads the state the first one left, not the one before it, and the microphone and the camera are
  /// never published at the same moment (they negotiated together in the Samsung log: `Failed to publish track`, m-lines order).
  Future<void> _publishChain = Future<void>.value();
  Future<void> _serialPublish(Future<void> Function() op) {
    final run = _publishChain.then((_) => op());
    _publishChain = run.catchError((Object _) {});
    return run;
  }

  /// Builds a fresh the media engine video-effects processor for each camera capture, or
  /// null for none (default). Attached to the host self-preview track in
  /// [startPreview] and re-attached by [ensureVideoProcessorAttached] whenever
  /// the media engine drops it (camera flip / unmute — see that method). preview→[goLive]
  /// publishes the same track object, so it carries the processor. The
  /// SDK-internal camera paths (reconnect, autoHostCamera, guest go-live) are
  /// covered by [UTDRoomManager.videoProcessorFactory] instead. Set via
  /// [UTDRoomController.setVideoProcessorFactory].
  TrackProcessor<VideoProcessorOptions> Function(bool entitled)?
      videoProcessorFactory;

  /// Listener for the media engine track mute/unmute events. Keeps [isMicEnabled] in
  /// sync with server/host-initiated mutes — not just local toggles.
  EventsListener<RoomEvent>? _listener;

  /// Whether the local mic is enabled.
  final ValueNotifier<bool> isMicEnabled = ValueNotifier(false);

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

  /// Current front/back position of the local camera. Kept authoritative across
  /// [switchCamera] and [startPreview] so flips are deterministic (the bare
  /// `restartTrack()` reused the same position and never actually flipped).
  final ValueNotifier<CameraPosition> cameraPosition =
      ValueNotifier(CameraPosition.front);

  /// Whether a LOCAL, UNPUBLISHED camera preview is active (host "Go Live"
  /// screen). The preview track is rendered locally only — no remote sees it.
  final ValueNotifier<bool> isPreviewing = ValueNotifier(false);

  /// Wall-clock instant the host first went live ([goLive]), or null before
  /// then. Set once and never reset for the session (camera toggles / reconnect
  /// don't restart it), so the header's host-only live-duration timer keeps
  /// counting for the whole broadcast. Only the host ever calls [goLive], so a
  /// non-null value here means "this device is the live host".
  final ValueNotifier<DateTime?> liveStartedAt = ValueNotifier(null);

  /// The local, unpublished camera preview track, or null. Reused by [goLive]
  /// so publishing continues the same camera session with no flicker.
  LocalVideoTrack? _previewTrack;

  /// The local, unpublished camera preview track (host "Go Live" screen).
  LocalVideoTrack? get previewTrack => _previewTrack;

  /// Toggle microphone on/off.
  /// Turns the microphone on.
  Future<void> toggleMicrophone() => _serialPublish(() => _setMic(!isMicEnabled.value));

  /// Set microphone to a specific state.
  ///
  /// Before Go Live (the host's preview) nothing is published: the choice is kept and [goLive] follows it. Never throws: a microphone that
  /// cannot be published (the connection is down) is logged and the state stays what it was.
  Future<void> setMicrophoneEnabled(bool enabled) => _serialPublish(() => _setMic(enabled));

  Future<void> _setMic(bool enabled) async {
    if (isPreLive.value) {
      isMicEnabled.value = enabled;
      return;
    }
    if (!ops.hasParticipant) {
      utdLog(() => '[UTDMediaController] setMicrophoneEnabled($enabled) — localParticipant is NULL, cannot set mic');
      return;
    }
    if (!ops.online) {
      utdLog(() => '[UTDMediaController] setMicrophoneEnabled($enabled) — not connected, nothing published');
      return;
    }

    try {
      await ops.setMic(enabled);
      isMicEnabled.value = enabled;
      utdLog(() => '[UTDMediaController] setMicrophoneEnabled SUCCESS — mic is now $enabled');
    } catch (e) {
      utdLog(() => '[UTDMediaController] setMicrophoneEnabled FAILED: $e');
    }
  }

  /// Subscribe to the media engine mute/unmute events for the local mic.
  ///
  /// A host/admin server-side mute (UTD API `POST /seats/{i}/mute`) mutes the
  /// local published track via media engine without going through [toggleMicrophone]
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
    if (lp != null) {
      canPublish.value = lp.permissions.canPublish;
      // Seed the mic/camera button state from the participant's ACTUAL track
      // state so the controls bar is honest the moment the room opens, before
      // any mute/unmute event fires. The event listeners below + the 300ms poll
      // keep them in sync afterwards.
      if (!isPreLive.value) {
        isMicEnabled.value = lp.isMicrophoneEnabled();
        isCameraEnabled.value = lp.isCameraEnabled();
      }
    }

    _listener?.dispose();
    _listener = room.createListener()
      ..on<TrackMutedEvent>((e) {
        _syncLocalMic(e.participant, e.publication, micOn: false);
        _syncLocalCamera(e.participant, e.publication, cameraOn: false);
      })
      ..on<TrackUnmutedEvent>((e) {
        _syncLocalMic(e.participant, e.publication, micOn: true);
        _syncLocalCamera(e.participant, e.publication, cameraOn: true);
        _reattachProcessorOnCameraUnmute(e.participant, e.publication);
      })
      ..on<ParticipantPermissionsUpdatedEvent>(_syncCanPublish)
      ..on<RoomReconnectedEvent>(_onRoomReconnected);
  }

  /// After a reconnect, re-assert local publish state: if the camera/mic were on
  /// before the blip but the track did not survive, re-publish so the host/guest
  /// doesn't silently go dark/quiet. Idempotent — no-op when already published.
  Future<void> _onRoomReconnected(RoomReconnectedEvent event) => debugHealAfterReconnect();

  @visibleForTesting
  Future<void> debugHealAfterReconnect() async {
    // On the pre-live screen the notifiers are what Go Live will publish, not what is published: nothing to heal.
    if (_disposed || isPreLive.value) return;
    if (!ops.hasParticipant) return;
    try {
      if (isCameraEnabled.value && !ops.cameraPublished) {
        await ops.setCamera(true, stopOnMute: true);
      }
      if (isMicEnabled.value && !ops.micPublished) {
        await ops.setMic(true);
      }
      // A reconnect can resurrect the camera via unmute/restart paths that
      // drop the effects processor — heal it here too (idempotent).
      await ensureVideoProcessorAttached();
    } catch (e) {
      utdLog(() => '[UTDMediaController] reconnect re-publish failed: $e');
    }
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
    if (!allowed && isCameraEnabled.value) {
      isCameraEnabled.value = false;
    }
  }

  /// Updates [isMicEnabled] from a track mute/unmute event, but only for the
  /// LOCAL participant's microphone track (ignores remote participants, the
  /// camera, and screen-share tracks).
  void _syncLocalMic(
    Participant participant,
    TrackPublication publication, {
    required bool micOn,
  }) {
    if (_disposed) return;
    if (publication.source != TrackSource.microphone) return;
    final localId = _roomManager.localParticipant?.identity;
    if (localId == null || participant.identity != localId) return;
    if (isMicEnabled.value != micOn) {
      utdLog(() => '[UTDMediaController] local mic ${micOn ? "unmuted" : "muted"} '
          'via media engine event — syncing isMicEnabled=$micOn');
      isMicEnabled.value = micOn;
    }
  }

  /// Updates [isCameraEnabled] from a track mute/unmute event, but only for the
  /// LOCAL participant's CAMERA track. This keeps the camera button honest when
  /// the host force-mutes a guest's camera server-side (a [TrackMutedEvent] that
  /// never goes through [toggleCamera]/[setCameraEnabled]).
  void _syncLocalCamera(
    Participant participant,
    TrackPublication publication, {
    required bool cameraOn,
  }) {
    if (_disposed) return;
    if (publication.source != TrackSource.camera) return;
    final localId = _roomManager.localParticipant?.identity;
    if (localId == null || participant.identity != localId) return;
    if (isCameraEnabled.value != cameraOn) {
      utdLog(() => 
          '[UTDMediaController] local camera ${cameraOn ? "on" : "off"} '
          'via media engine event — syncing isCameraEnabled=$cameraOn');
      isCameraEnabled.value = cameraOn;
    }
  }

  /// Stop listening to track mute/unmute events.
  void stopListening() {
    _listener?.dispose();
    _listener = null;
  }

  /// Ensures the OS camera permission is granted before any camera capture.
  /// `setCameraEnabled`/`createCameraTrack` throw without it (and without the
  /// manifest/Info.plist entry in the host app). Returns true when granted.
  Future<bool> _ensureCameraPermission() async {
    final status = await utdAskPermission(Permission.camera, requester: requestPermission, tag: '[UTDMediaController]');
    return status.isGranted;
  }

  /// How the kit asks the user for the camera permission. `null` (the default): the kit calls `permission_handler` itself, one
  /// request at a time across the whole kit. See [UTDPermissionRequester]. The widget sets it from `UTDLiveRoomConfig.requestPermission`.
  UTDPermissionRequester? requestPermission;

  @visibleForTesting
  Future<bool> debugEnsureCameraPermission() => _ensureCameraPermission();

  /// Toggle camera on/off.
  Future<void> toggleCamera() => _serialPublish(() => _setCamera(!isCameraEnabled.value));

  /// Set camera to a specific state.
  ///
  /// Before Go Live (the host's preview) this switches the LOCAL preview only: the track is muted or unmuted, nothing is published and no
  /// new camera is opened. While live it publishes (and, with [keepCameraOpenOnMute], keeps the camera open when it is switched off).
  /// Never throws: a camera that cannot be published (the connection is down) is logged and the state stays what it was.
  Future<void> setCameraEnabled(bool enabled) => _serialPublish(() => _setCamera(enabled));

  Future<void> _setCamera(bool enabled) async {
    try {
      if (isPreLive.value) {
        await _setPreviewCamera(enabled);
        return;
      }
      if (!ops.hasParticipant) return;
      if (!ops.online) {
        utdLog(() => '[UTDMediaController] setCameraEnabled($enabled) — not connected, nothing published');
        return;
      }
      if (enabled && !await _ensureCameraPermission()) return;
      await ops.setCamera(enabled, stopOnMute: !keepCameraOpenOnMute);
      isCameraEnabled.value = enabled;
    } catch (e) {
      utdLog(() => '[UTDMediaController] setCameraEnabled($enabled) FAILED: $e');
    }
  }

  Future<void> _setPreviewCamera(bool enabled) async {
    if (enabled && _previewTrack == null) {
      // The preview never started (the permission was refused) or was released: start it, a local capture and nothing more.
      await startPreview(position: cameraPosition.value);
      return;
    }
    await ops.setPreviewCamera(_previewTrack, enabled);
    isCameraEnabled.value = enabled;
  }

  /// The ACTIVE local camera track — the published camera when live, otherwise
  /// the unpublished preview (host "Go Live" screen), or null when neither.
  LocalVideoTrack? get _activeCameraTrack {
    final lp = _roomManager.localParticipant;
    final published = lp?.videoTrackPublications
        .where((pub) => pub.source == TrackSource.camera)
        .map((pub) => pub.track)
        .whereType<LocalVideoTrack>()
        .firstOrNull;
    return published ?? _previewTrack;
  }

  /// Switch between front and back camera.
  ///
  /// Uses `setCameraPosition` with the explicitly flipped position. The old
  /// implementation called a bare `restartTrack()`, which reuses the SAME
  /// `cameraPosition` in the track's current options and therefore never
  /// actually flipped the camera.
  ///
  /// Flips the published camera when live, otherwise the unpublished preview
  /// track (host "Go Live" screen).
  Future<void> switchCamera() async {
    final target = _activeCameraTrack;
    if (target == null) return;

    final next = cameraPosition.value.switched();
    try {
      if (!target.isPublished) {
        // Unpublished preview (host "Go Live" screen): setCameraPosition runs
        // restartTrack, which THROWS when the track has no RTP sender — the
        // flip silently failed here. Switch the native capturer in place
        // instead: same track object, renderer and the attached video-effects
        // processor keep working.
        await rtc.Helper.switchCamera(target.mediaStreamTrack);
        cameraPosition.value = next;
        return;
      }
      await target.setCameraPosition(next);
      cameraPosition.value = next;
      // setCameraPosition runs restartTrack, which drops the processor (see
      // ensureVideoProcessorAttached) — put beauty/filters back on the flip.
      await ensureVideoProcessorAttached();
    } catch (e) {
      utdLog(() => '[UTDMediaController] switchCamera failed: $e');
    }
  }

  /// Re-attaches the video-effects processor if the active camera track lost it.
  ///
  /// utd_media_client 2.8.0's `restartTrack()` calls `stop()` first, and `stop()`
  /// now runs `stopProcessor()` — which destroys AND nulls `_processor` — so
  /// restartTrack's later `final processor = _processor;` capture is always null
  /// and the processor is never re-attached. Every camera flip
  /// ([switchCamera] → `setCameraPosition`) and camera re-enable
  /// (unmute → `restartTrack`) therefore silently kills beauty/filters until the
  /// next capture. This guard re-attaches a processor from
  /// [videoProcessorFactory]; the app's factory returns its session-scoped
  /// instance, which re-applies the user's current effect state (filter,
  /// smoothing, whitening) to the new native session.
  ///
  /// Idempotent — no-op when there is no factory, no camera track, or the track
  /// still has its processor.
  Future<void> ensureVideoProcessorAttached() async {
    final factory = videoProcessorFactory;
    if (factory == null) return;
    final track = _activeCameraTrack;
    if (track == null || track.processor != null) return;
    try {
      await track.setProcessor(factory.call(_roomManager.videoEffectsEntitled));
      utdLog(() => '[UTDMediaController] video processor re-attached after '
          'track restart (sid=${track.sid})');
    } catch (e) {
      utdLog(() => '[UTDMediaController] processor re-attach failed: $e');
    }
  }

  /// [ensureVideoProcessorAttached] on every LOCAL camera unmute. Camera
  /// re-enable goes `unmute → restartTrack`, which drops the processor (see
  /// above) — this catches ALL unmute paths (toggle, setCameraEnabled,
  /// reconnect, server-side) regardless of which code initiated them.
  void _reattachProcessorOnCameraUnmute(
    Participant participant,
    TrackPublication publication,
  ) {
    if (_disposed) return;
    if (publication.source != TrackSource.camera) return;
    final localId = _roomManager.localParticipant?.identity;
    if (localId == null || participant.identity != localId) return;
    ensureVideoProcessorAttached();
  }

  /// Attaches (or detaches, when [processor] is null) a video-effects processor
  /// to the ACTIVE local camera track at runtime — the published camera track if
  /// live, otherwise the unpublished preview. Use to toggle beauty on/off
  /// mid-live without re-capturing.
  ///
  /// To turn effects OFF without re-capturing, prefer the processor's own
  /// `setEnabled(false)` (a cheap native call that keeps the processor attached);
  /// passing `null` here fully detaches the processor instead. For intensity
  /// tweaks, use the processor's setters (e.g. `setSmoothing`) rather than
  /// re-attaching.
  ///
  /// No-op when there is no local camera track yet.
  Future<void> setVideoProcessor(
    TrackProcessor<VideoProcessorOptions>? processor,
  ) async {
    final target = _activeCameraTrack;
    if (target == null) return;
    try {
      if (processor == null) {
        // `setProcessor(null)` is a no-op in utd_media_client; stopProcessor is the
        // real detach path (marked @internal but functional cross-package).
        // ignore: invalid_use_of_internal_member
        await target.stopProcessor();
      } else {
        await target.setProcessor(processor);
      }
    } catch (e) {
      utdLog(() => '[UTDMediaController] setVideoProcessor failed: $e');
    }
  }

  // ---------------------------------------------------------------------------
  // Preview → Go Live (host)
  // ---------------------------------------------------------------------------

  /// Creates a LOCAL, UNPUBLISHED camera preview for the host's "Go Live"
  /// screen. No remote participant sees this track until [goLive] publishes it.
  /// Idempotent — returns the existing preview track if one is already running.
  Future<LocalVideoTrack?> startPreview({
    CameraPosition position = CameraPosition.front,
  }) async {
    _beginPreLive();
    if (_previewTrack != null) return _previewTrack;
    if (!await _ensureCameraPermission()) {
      utdLog(() => '[UTDMediaController] startPreview — camera permission denied');
      isCameraEnabled.value = false;
      return null;
    }
    try {
      cameraPosition.value = position;
      _previewTrack = await ops.createPreviewTrack(
        CameraCaptureOptions(
          cameraPosition: position,
          // Capture at the configured publish quality so preview→goLive keeps
          // the same camera session (no re-capture) at the right resolution.
          params: _roomManager.videoQuality.parameters,
          // Beauty/filters on the host self-preview. preview→goLive publishes
          // this same track object, so the processor carries over; flips and
          // unmutes drop it (the media engine restartTrack bug) and are healed by
          // ensureVideoProcessorAttached. null = none. The factory receives the
          // trusted entitlement so unpaid sessions build a passthrough processor.
          processor: videoProcessorFactory?.call(_roomManager.videoEffectsEntitled),
          frameRateMode: UTDRoomManager.cameraFrameRateMode(videoProcessorFactory != null),
        ),
      );
      isPreviewing.value = true;
      isCameraEnabled.value = true;
      return _previewTrack;
    } catch (e) {
      utdLog(() => '[UTDMediaController] startPreview failed: $e');
      isCameraEnabled.value = false;
      return null;
    }
  }

  /// Stops and releases the preview track WITHOUT publishing it (host backs out
  /// of "Go Live"). Safe to call when no preview is active.
  Future<void> stopPreview() async {
    final t = _previewTrack;
    _previewTrack = null;
    isPreviewing.value = false;
    if (isPreLive.value) {
      isPreLive.value = false;
      isCameraEnabled.value = false;
      isMicEnabled.value = false;
    }
    if (t != null) {
      try {
        await t.stop();
      } catch (e) {
        utdLog(() => '[UTDMediaController] stopPreview failed: $e');
      }
    }
  }

  /// Host "Go Live": publishes the camera — reusing the [previewTrack] when one
  /// exists so the same camera session continues with no flicker — and, by
  /// default, enables the mic. After this the host's tile is live for everyone.
  Future<void> goLive({bool withMic = true}) => _serialPublish(() => _goLive(withMic));

  Future<void> _goLive(bool withMic) async {
    if (!ops.hasParticipant) {
      utdLog(() => '[UTDMediaController] goLive — localParticipant is null');
      return;
    }
    if (!ops.online) {
      utdLog(() => '[UTDMediaController] goLive — not connected, nothing published');
      return;
    }
    try {
      final preview = _previewTrack;
      // What the host chose on the preview screen is what goes out: a microphone switched off there stays off.
      final micWanted = withMic && (!isPreLive.value || isMicEnabled.value);
      if (preview != null) {
        // A preview muted on the screen is published muted (the camera button then shows it as off).
        await ops.publishPreview(preview);
        _previewTrack = null;
        isPreviewing.value = false;
      } else {
        await ops.setCamera(true, stopOnMute: !keepCameraOpenOnMute);
        isCameraEnabled.value = true;
      }
      // Anchor the live-duration timer on the first successful go-live only.
      liveStartedAt.value ??= DateTime.now();
      isPreLive.value = false;
      if (micWanted) {
        try {
          await ops.setMic(true);
          isMicEnabled.value = true;
        } catch (e) {
          // The live is on without a microphone: the button says so, instead of a microphone that is not there.
          isMicEnabled.value = false;
          utdLog(() => '[UTDMediaController] goLive: microphone not published: $e');
        }
      } else {
        isMicEnabled.value = false;
      }
      // Publishing is when the RTC engine re-applies its own audio config —
      // re-assert media-mode routing so capture and playback stay on the
      // media-profile devices instead of falling back to the call path.
      await applyBluetoothAudioRouting();
    } catch (e) {
      utdLog(() => '[UTDMediaController] goLive failed: $e');
    }
  }

  /// Set speaker on or off.
  /// Routes audio to the loudspeaker.
  ///
  /// OFF must SILENCE the room, not merely reroute: setSpeakerphoneOn(false)
  /// alone moves playback to the earpiece and the room stays audible (owner
  /// report 2026-06-11). Disable every remote audio track too (current AND
  /// future — the room manager re-applies the flag on new subscriptions).
  Future<void> setSpeakerOn(bool on) async {
    await Hardware.instance.setSpeakerphoneOn(on);
    _roomManager.setAllRemoteAudioEnabled(on);
    isSpeakerOn.value = on;
  }

  /// Route audio to a connected Bluetooth headset when one is available,
  /// otherwise to the loudspeaker. Uses WebRTC's native BT-preferring routing
  /// (not the plain speakerphone toggle, which ignores Bluetooth). This is the
  /// correct default for a public live stream and the fix for "audio plays
  /// from the phone speaker instead of Bluetooth". Re-call it on device
  /// changes.
  Future<void> setSpeakerPreferBluetooth() async {
    await _preferBluetoothRouting();
    isSpeakerOn.value = true;
  }

  /// The ONE place allowed to call flutter_webrtc's speakerphone helper.
  ///
  /// On iOS that helper talks to the AVAudioSession directly and sets WebRTC's
  /// call profile — `playAndRecord` + `voiceChat` + setActive — which throws
  /// away the media session `UTDAudioMode` installs: earpiece routing at call
  /// volume for a media stream, and a session a permissionless viewer cannot
  /// even activate (silence). On Android it is still the right call: under
  /// MODE_NORMAL, WebRTC turns its own routing off and this is what re-enables
  /// device selection. Keeping it behind one guarded method is what stops it
  /// drifting back onto the iOS path.
  Future<void> _preferBluetoothRouting() async {
    if (!kIsWeb && Platform.isAndroid) {
      await rtc.Helper.setSpeakerphoneOnButPreferBluetooth();
      return;
    }
    await UTDAudioMode.reapplyNativeAudio();
  }

  /// THE Bluetooth fix — in media (non-call) mode.
  ///
  /// The stream deliberately runs in the MEDIA audio profile (see
  /// `UTDAudioMode.enableMediaMode`) so the OS never enters telephony/VoIP
  /// ("you're in a call") mode. Under `MODE_NORMAL` native WebRTC turns its own
  /// audio routing OFF, so `setSpeakerphoneOnButPreferBluetooth()` becomes a
  /// no-op and audio can fall back to the earpiece/phone speaker.
  ///
  /// Re-applying the media config with `forceHandleAudioRouting: true` tells
  /// WebRTC to perform device selection even in media mode, so BT routing
  /// actually takes effect — for both playback (viewer) AND mic capture
  /// (broadcaster) — WITHOUT re-arming the call profile. MUST be called AFTER
  /// room.connect() and AFTER publishing the local mic track (that is when the
  /// RTC engine (re)applies its own config), and again on
  /// device-change/reconnect.
  Future<void> applyBluetoothAudioRouting() async {
    if (kIsWeb || !Platform.isAndroid) {
      // iOS: re-assert OUR media recipe. Bluetooth needs nothing extra per
      // state: a viewer's `playback` session routes A2DP implicitly (and must
      // not request it — the option is playAndRecord-only and voids the whole
      // setCategory), while the publishing recipe carries HFP +
      // defaultToSpeaker. See _preferBluetoothRouting for what used to happen.
      await _preferBluetoothRouting();
      isSpeakerOn.value = true;
      return;
    }
    try {
      await rtc.Helper.setAndroidAudioConfiguration(
        rtc.AndroidAudioConfiguration(
          manageAudioFocus: true,
          androidAudioMode: rtc.AndroidAudioMode.normal,
          androidAudioFocusMode: rtc.AndroidAudioFocusMode.gain,
          androidAudioStreamType: rtc.AndroidAudioStreamType.music,
          androidAudioAttributesUsageType:
              rtc.AndroidAudioAttributesUsageType.media,
          androidAudioAttributesContentType:
              rtc.AndroidAudioAttributesContentType.unknown,
          forceHandleAudioRouting: true, // route devices even in media mode
        ),
      );
      await _preferBluetoothRouting();
      isSpeakerOn.value = true;
    } catch (e) {
      utdLog(() => '[UTDMediaController] applyBluetoothAudioRouting failed: $e');
    }
  }

  /// Toggle speaker.
  Future<void> toggleSpeaker() async {
    await setSpeakerOn(!isSpeakerOn.value);
  }

  /// Mute or unmute all remote audio playback.
  ///
  /// Delegates: [UTDRoomManager.setAllRemoteAudioEnabled] is the single owner
  /// of this state. This method used to be a SECOND implementation with its own
  /// flag — one disabled publications, the other disabled tracks, and neither
  /// knew about the other. A room muted through one and unmuted through the
  /// other left a speaker silenced with every flag reading "unmuted", and that
  /// listener never heard that person again. [isAllRemoteAudioMuted] stays, as
  /// what it always should have been: the mirror the UI reads.
  void muteAllRemoteAudio(bool mute) {
    _roomManager.setAllRemoteAudioEnabled(!mute);
    isAllRemoteAudioMuted.value = mute;
  }

  bool _disposed = false;

  /// Dispose resources.
  void dispose() {
    if (_disposed) return;
    _disposed = true;
    _listener?.dispose();
    _listener = null;
    // Release an unpublished preview track if "Go Live" was never tapped.
    _previewTrack?.stop();
    _previewTrack = null;
    isMicEnabled.dispose();
    isCameraEnabled.dispose();
    isSpeakerOn.dispose();
    isAllRemoteAudioMuted.dispose();
    canPublish.dispose();
    cameraPosition.dispose();
    isPreviewing.dispose();
    isPreLive.dispose();
    liveStartedAt.dispose();
  }
}

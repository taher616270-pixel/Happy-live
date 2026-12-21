import 'dart:async';
import 'dart:convert';
import 'dart:developer';
import 'package:flutter/foundation.dart';
import 'package:flutter_webrtc/flutter_webrtc.dart' as rtc;
import 'package:utd_media_client/utd_media_client.dart';
import 'audio_mode.dart';
import 'constants.dart';
import 'join_timeline.dart';
import 'reconnect_policy.dart';
import 'reserved_frames.dart';
import 'rtt_probe.dart';
import 'token_entitlement.dart';
import '../models/data_frame.dart';
import '../models/video_quality.dart';
import 'log.dart';

/// Connection state for the room.
enum UTDConnectionState {
  disconnected,
  connecting,
  connected,
  reconnecting,
  error,
}

/// Wraps the media engine [Room] and exposes a simplified API.
/// The kit's central RTC engine + UI handle.
class UTDRoomManager {
  /// The camera frame-rate mode the kit asks for: [CameraFrameRateMode.balanced] (a minimum of 24 fps, Android) when a video-effects
  /// processor is attached, otherwise [CameraFrameRateMode.auto] (the behavior of earlier kit versions).
  static CameraFrameRateMode cameraFrameRateMode(bool hasEffects) =>
      hasEffects ? CameraFrameRateMode.balanced : CameraFrameRateMode.auto;

  Room? _room;
  EventsListener<RoomEvent>? _listener;

  /// Which Room generation the handlers below belong to.
  ///
  /// `EventsListener.dispose()` is ASYNC and the teardown does not await it:
  /// it cancels its twelve subscriptions one after another, so the data
  /// handler (eighth of them) stops only after seven awaits. In practice those
  /// resolve as microtasks and drain before the next platform message, but
  /// nothing in the construction guarantees it — and a connect RETRY builds a
  /// new Room immediately, with the previous teardown bounded to two seconds
  /// and allowed to finish in the background. A handler from a Room we have
  /// already let go must never reach the app, so every one of them checks the
  /// generation it was created in instead of relying on that timing.
  int _roomGeneration = 0;

  /// Builds a fresh the media engine video-effects processor for each camera capture, or
  /// null for none (default). Applied to [RoomOptions.defaultCameraCaptureOptions]
  /// so every SDK-internal camera creation — `setCameraEnabled(true)`, reconnect
  /// re-publish, autoHostCamera, guest go-live — carries the effects. The host
  /// self-preview path is handled separately in [UTDMediaController.startPreview].
  /// Set via [UTDRoomController.setVideoProcessorFactory] BEFORE [connect].
  TrackProcessor<VideoProcessorOptions> Function(bool entitled)?
      videoProcessorFactory;

  /// Trusted Video Effects entitlement decoded from the join token's signed
  /// `videoEffects` claim (set at the top of [connect]). Passed into the factory
  /// so the processor runs effects only when the customer has activated + paid.
  bool videoEffectsEntitled = true;

  /// Video publish quality for local camera tracks (capture resolution +
  /// publish encoding). Baked into [RoomOptions] at Room construction, so it
  /// must be set BEFORE [connect] (via [UTDRoomController.setVideoQuality] /
  /// [UTDLiveRoomConfig.videoQuality]). Default HD (720p).
  UTDVideoQuality videoQuality = UTDVideoQuality.hd;

  /// Notifies UI of connection state changes.
  final ValueNotifier<UTDConnectionState> connectionState =
      ValueNotifier(UTDConnectionState.disconnected);

  /// Remote camera [VideoTrack]s, keyed by participant identity. Populated from
  /// [TrackSubscribedEvent]/[TrackUnsubscribedEvent] filtered to the camera
  /// source (mic / screen-share tracks are ignored here).
  ///
  /// The LOCAL camera track is NOT in this map — there is no "subscribe" to
  /// your own track; resolve it directly via
  /// `localParticipant.getTrackPublicationBySource(TrackSource.camera)?.track`.
  ///
  /// A NEW map instance is assigned on every change so [ValueNotifier] fires
  /// (Map has no value equality).
  final ValueNotifier<Map<String, VideoTrack>> videoTracksNotifier =
      ValueNotifier<Map<String, VideoTrack>>(const {});

  /// The current remote camera [VideoTrack] for [identity], or null when that
  /// participant is not publishing a camera track (or it is not yet subscribed).
  VideoTrack? getRemoteVideoTrack(String identity) =>
      videoTracksNotifier.value[identity];

  /// Reason for the most recent room disconnect (if any).
  DisconnectReason? lastDisconnectReason;

  /// Fired when the SERVER removed us from the room
  /// (`DisconnectReason.participantRemoved`). Used as a ban fallback when the
  /// `_banned` data message is not delivered before removal.
  void Function()? onParticipantRemoved;

  /// Stream of incoming data channel messages (the kit's in-room data channel).
  final StreamController<Map<String, dynamic>> _dataController =
      StreamController.broadcast();

  /// Stream of incoming data messages.
  Stream<Map<String, dynamic>> get dataStream => _dataController.stream;

  final StreamController<UTDDataFrame> _dataFrameController =
      StreamController<UTDDataFrame>.broadcast();

  /// The same messages as [dataStream], plus the transport metadata the
  /// decoded payload cannot carry — most importantly the per-send id.
  ///
  /// [dataStream] hands over the decoded payload alone, so an app cannot tell
  /// ONE message delivered twice from TWO separate sends of the same content —
  /// and that distinction is the whole difference between a transport fault and
  /// a sender sending twice. Listen here when you need to tell them apart;
  /// [dataStream] is unchanged for everyone who does not.
  Stream<UTDDataFrame> get dataFrameStream => _dataFrameController.stream;

  /// Stream of room metadata changes — emits new metadata JSON string
  /// whenever the backend updates room metadata (e.g., _seats).
  final StreamController<String> _roomMetadataController =
      StreamController<String>.broadcast();

  /// Listen to this for room metadata changes (includes _seats updates).
  Stream<String> get roomMetadataStream => _roomMetadataController.stream;

  /// Stream controllers for participant events.
  final StreamController<Participant> _participantJoinedController =
      StreamController.broadcast();
  final StreamController<Participant> _participantLeftController =
      StreamController.broadcast();
  final StreamController<Participant> _participantAttributesChangedController =
      StreamController.broadcast();
  final StreamController<Participant> _participantMetadataChangedController =
      StreamController.broadcast();

  Stream<Participant> get participantJoinedStream =>
      _participantJoinedController.stream;
  Stream<Participant> get participantLeftStream =>
      _participantLeftController.stream;
  Stream<Participant> get participantAttributesChangedStream =>
      _participantAttributesChangedController.stream;

  /// Emits a participant whenever their metadata changes (e.g. the engine
  /// rewrites their `role`).
  Stream<Participant> get participantMetadataChangedStream =>
      _participantMetadataChangedController.stream;

  /// Stream of the current active-speaker list, emitted by the media engine the instant
  /// the SFU's audio-level detection flips a participant in/out of "speaking"
  /// (includes the local participant; audio-driven, independent of camera). This
  /// drives the camera-off avatar wave rings without waiting for the 300ms poll.
  final StreamController<List<Participant>> _activeSpeakersController =
      StreamController.broadcast();

  /// Listen for active-speaker changes (loudest first; includes local).
  Stream<List<Participant>> get activeSpeakersStream =>
      _activeSpeakersController.stream;

  /// The underlying the media engine room (for advanced usage).
  Room? get room => _room;

  /// Local participant.
  LocalParticipant? get localParticipant => _room?.localParticipant;

  /// The room's metadata JSON as the server last wrote it, or null. The seat controller reads it on join.
  String? get roomMetadata => debugRoomMetadata ?? _room?.metadata;

  /// Whether there is a room to read metadata from.
  bool get hasRoom => _room != null || debugRoomMetadata != null;

  /// Identity of the local participant, or null before connect.
  String? get localIdentity => debugLocalIdentity ?? localParticipant?.identity;

  /// Test seams: a room's metadata and the local identity without a live SFU connection.
  @visibleForTesting
  String? debugRoomMetadata;

  @visibleForTesting
  String? debugLocalIdentity;

  /// Test seam: deliver a room-metadata change as the SFU would.
  @visibleForTesting
  void debugEmitRoomMetadata(String metadata) => _roomMetadataController.add(metadata);

  /// All remote participants.
  List<RemoteParticipant> get remoteParticipants =>
      _room?.remoteParticipants.values.toList() ?? [];

  /// Paces repeated dials of the same room so a retry loop cannot exhaust the
  /// user's TURN allocations (see [UTDRedialPacer]).
  final UTDRedialPacer _pacer = UTDRedialPacer(
    policy: const UTDReconnectPolicy(
      initialDelay: UTDConstants.reconnectInitialDelay,
      maxDelay: UTDConstants.reconnectMaxDelay,
      jitterFraction: UTDConstants.reconnectJitterFraction,
    ),
  );

  /// The room this manager currently holds a session for, or null.
  String? get currentRoomName => _room?.name;

  /// Stops every further dial after a refusal the engine called FINAL (a
  /// suspended project or client, a ban, a product type the project never
  /// enabled).
  ///
  /// Enforced here rather than in the controller because this is the single
  /// place a session is opened: an app that calls [connect] in its own loop is
  /// stopped by the same line that stops the kit's own recovery.
  void stopDialing(Object refusal) => _pacer.halt(refusal);

  /// Allows dialing again after [stopDialing] — for an app that knows the
  /// reason is gone (the bill was settled, the user tried again much later).
  void resumeDialing() => _pacer.clearHalt();

  /// The refusal that stopped dialing, or null while dialing is allowed.
  Object? get dialingStoppedBy => _pacer.haltedBy;

  /// Connect to a media engine room with automatic retry on timeout.
  ///
  /// [roomName] identifies the dial for pacing purposes: consecutive dials of
  /// the same room back off, a different room starts fresh. Falls back to the
  /// URL when the caller does not know the name.
  Future<void> connect(String url, String token, {String? roomName}) async {
    if (_disposed) return;
    // The engine's final answer is not re-asked. A suspended project refuses
    // every dial identically, so pacing it — even at a 30-second ceiling — is
    // 120 knocks an hour per device for an answer already in hand. The refusal
    // is rethrown so the caller shows the reason instead of a spinner.
    final stopped = _pacer.haltedBy;
    if (stopped != null) {
      utdLog(() => '[UTDRoomManager] dialing is stopped: $stopped');
      connectionState.value = UTDConnectionState.disconnected;
      throw stopped;
    }

    // Media (non-call) audio profile — MUST be installed before the engine
    // initializes: viewers get a playback session (media volume, no "in call"
    // state), broadcasters record without the telephony mode. Idempotent.
    UTDAudioMode.enableMediaMode();
    // Resolve the trusted (server-signed) Video Effects entitlement from the token
    // before any camera track is created, so passthrough is enforced on the very
    // first capture when the customer hasn't activated/paid for this platform.
    videoEffectsEntitled = videoEffectsEntitledFromToken(token);
    connectionState.value = UTDConnectionState.connecting;

    // A still-connected previous Room MUST be torn down before `_room` is
    // reassigned: overwriting the reference while it is live orphans a
    // the media engine session that stays subscribed to every audio/video track (room
    // audio keeps playing after exit) with nothing left able to disconnect
    // it (e.g. the admin token re-issue + reconnect fallback).
    await _releaseCurrentRoom();

    // Wait out the backoff BEFORE building anything: the cost this protects
    // against (a TURN allocation) is paid at session creation, so the pause
    // has to come first.
    final pacing = _pacer.nextDelay(roomName ?? url);
    if (pacing > Duration.zero) {
      utdLog(() => '[UTDRoomManager] pacing redial of '
          '${roomName ?? url} by ${pacing.inMilliseconds}ms');
      await Future.delayed(pacing);
      if (_disposed) return;
    }

    for (var attempt = 0;
        attempt <= UTDConstants.maxConnectRetries;
        attempt++) {
      if (_disposed) return;
      try {
        UTDJoinTimeline.mark('dial${attempt + 1}');
        _room = Room(
          // NOT const: defaultCameraCaptureOptions.processor is a runtime value
          // (the video-effects factory). Keeping const here would forbid it.
          roomOptions: RoomOptions(
            adaptiveStream: UTDConstants.defaultAdaptiveStream,
            dynacast: UTDConstants.defaultDynacast,
            // Live room: every seat is a camera tile. Default new camera tracks
            // to the front camera at the configured [videoQuality] (HD 720p 16:9
            // unless the app overrides it). NOTE: adaptiveStream/dynacast pause
            // offscreen tiles — every rendered tile (incl. minimized/PIP) must
            // stay laid out or its video goes black.
            defaultCameraCaptureOptions: CameraCaptureOptions(
              cameraPosition: CameraPosition.front,
              params: videoQuality.parameters,
              // Cap the CAPTURE rate too, not just the encoding. Without this the
              // camera keeps producing 30 fps and every one of those frames is
              // colour-converted, run through the effects processor and handed to an
              // encoder that then throws the surplus away — work paid for twice on
              // exactly the devices that can least afford it.
              maxFrameRate: videoQuality.parameters.encoding!.maxFramerate.toDouble(),
              // Beauty/filters on SDK-internal camera creations (setCameraEnabled,
              // reconnect re-publish, autoHostCamera, guest go-live). null = none.
              // The factory receives the trusted entitlement so the processor is
              // built in passthrough mode when the customer hasn't activated/paid.
              processor: videoProcessorFactory?.call(videoEffectsEntitled),
              // With effects the camera must not fall to ~16 fps in a dim room (Android; no effect elsewhere).
              frameRateMode: cameraFrameRateMode(videoProcessorFactory != null),
            ),
            // Publish encoding must FOLLOW the quality tier, not just capture:
            // without it the media engine derives bitrate from its own table and the
            // developer's chosen tier would only change capture dimensions.
            defaultVideoPublishOptions: VideoPublishOptions(
              videoEncoding: videoQuality.parameters.encoding,
              videoSimulcastLayers: videoQuality.simulcastLayers,
              // Hardware H.264 instead of the engine's software VP8 default — see
              // [UTDConstants.defaultVideoCodec]. The largest battery item here.
              videoCodec: UTDConstants.defaultVideoCodec,
              backupVideoCodec: const BackupVideoCodec(
                enabled: true,
                codec: UTDConstants.backupVideoCodec,
              ),
            ),
            // 48 kbps, not 24. We dropped to the speech preset to save uplink on
            // the argument that opus carries a talking voice at 24 kbps mono "with
            // no audible loss". On a live broadcast that argument was wrong: the
            // audience listens to a stream the way they listen to media, often with
            // music playing behind the host, and 24 kbps is where that starts
            // sounding thin — measured at 20-23 kbps on a live battle, with a host
            // reporting the voice was not clear while the network was flawless
            // (zero packet loss).
            //
            // The saving was never the point either: audio at 48 kbps is under 3% of
            // a stream that already carries 1-2 Mbps of video.
            //
            // DTX (silence suppression) stays on, and stays explicit, so it is a
            // decision of ours rather than an inherited default that could move.
            defaultAudioPublishOptions: const AudioPublishOptions(
              encoding: AudioEncoding.presetMusic,
              dtx: true,
            ),
          ),
        );

        // Wire events BEFORE connecting.
        _setupListeners();

        await _connectSession(url, token, connectOptionsFor(attempt));
        if (_disposed) {
          // disconnect()/dispose() ran while the connect was in flight (fast
          // exit during join) — tear the fresh session down, don't keep it.
          await _releaseCurrentRoom();
          return;
        }
        connectionState.value = UTDConnectionState.connected;
        // Connected: the next failure starts its schedule from the beginning.
        _pacer.reset();

        utdLog(() => '🏠 [UTDRoomManager] ✅ Connected to the media engine room');
        utdLog(() => '🏠 [UTDRoomManager] Room name: ${_room?.name}');
        utdLog(() => '🏠 [UTDRoomManager] Room metadata: ${_room?.metadata}');
        utdLog(() => 
            '🏠 [UTDRoomManager] Remote participants: ${_room?.remoteParticipants.length}');
        // Diagnostic: if canPublishData is false, EVERY client-originated data
        // broadcast (cinema video, shared music, app events) is silently dropped by
        // the server — only backend-originated room state (mode/seats) flows.
        final perms = _room?.localParticipant?.permissions;
        utdLog(() => 
            '🏠 [UTDRoomManager] Permissions: canPublish=${perms?.canPublish} '
            'canPublishData=${perms?.canPublishData} canSubscribe=${perms?.canSubscribe}');

        return;
      } catch (e) {
        UTDJoinTimeline.mark('dial${attempt + 1}Failed');
        log('[UTDRoomManager] Connection error (attempt ${attempt + 1}/${UTDConstants.maxConnectRetries + 1}): $e');

        // The failed attempt may still complete its handshake in the
        // background — tear it down before the next attempt or it leaks a
        // live session.
        await _releaseCurrentRoom();
        if (_disposed) return;

        if (attempt < UTDConstants.maxConnectRetries) {
          await Future.delayed(_pacer.policy.delayFor(attempt));
        } else {
          connectionState.value = UTDConnectionState.error;
          rethrow;
        }
      }
    }
  }

  /// Connect options of attempt [attempt] (0-based). Only the FIRST attempt
  /// differs from the SDK defaults, and only in the signal budget (4 s instead
  /// of 10 s). Every retry gets exactly what an app on the kit before 3.11.0
  /// got: the SDK defaults (10 s per phase, 20 ms debounce).
  @visibleForTesting
  static ConnectOptions connectOptionsFor(int attempt) => ConnectOptions(
        timeouts: Timeouts(
          connection: UTDConstants.signalTimeoutFor(attempt),
          debounce: const Duration(milliseconds: 20),
          publish: const Duration(seconds: 10),
          subscribe: const Duration(seconds: 10),
          peerConnection: const Duration(seconds: 10),
          iceRestart: const Duration(seconds: 10),
        ),
      );

  /// Test seam: replaces the SFU connect call itself and receives the exact
  /// [ConnectOptions] the manager chose for that attempt. Production leaves
  /// this null.
  @visibleForTesting
  Future<void> Function(String url, String token, ConnectOptions options)?
      debugConnect;

  Future<void> _connectSession(String url, String token, ConnectOptions o) =>
      (debugConnect ??
          (u, t, opts) => _room!.connect(u, t, connectOptions: opts))(
          url, token, o);

  bool _disposed = false;

  /// RTT in milliseconds measured on the session's selected ICE candidate
  /// pair, or null when there is no session or no measurement yet.
  ///
  /// Read from the TRANSPORT rather than from a sender, because a viewer
  /// publishes nothing and would otherwise report no latency at all.
  ///
  /// The raw stats are taken through the published track handles (a local
  /// sender when publishing, otherwise any remote receiver): the peer
  /// connections themselves are internal to the media engine, and a kit has no
  /// business reaching into them.
  Future<double?> transportRttMs() async {
    final reports = await _rawStatsReports();
    if (reports.isEmpty) return null;
    return utdRttMsFromStats(reports);
  }

  Future<List<rtc.StatsReport>> _rawStatsReports() async {
    final room = _room;
    if (room == null) return const [];
    try {
      final local = room.localParticipant;
      if (local != null) {
        for (final pub in local.audioTrackPublications) {
          final sender = pub.track?.sender;
          if (sender != null) return await sender.getStats();
        }
      }
      for (final participant in room.remoteParticipants.values) {
        for (final pub in participant.audioTrackPublications) {
          final receiver = pub.track?.receiver;
          if (receiver != null) return await receiver.getStats();
        }
      }
    } catch (e) {
      utdLog(() => '[UTDRoomManager] transport stats read failed: $e');
    }
    return const [];
  }

  /// Disconnect from the room and clean up.
  Future<void> disconnect() async {
    await _releaseCurrentRoom();

    if (!_disposed) {
      connectionState.value = UTDConnectionState.disconnected;
    }
  }

  /// Detaches the current [_room]/[_listener] (if any) and fully tears the
  /// Room down. Single teardown path for disconnect(), pre-connect cleanup
  /// and failed/aborted connect attempts.
  Future<void> _releaseCurrentRoom() async {
    // Invalidate this Room's handlers BEFORE anything can await: from here on
    // a late event from the old listener is ignored no matter when its
    // cancellation actually completes.
    _roomGeneration++;
    _listener?.dispose();
    _listener = null;
    final room = _room;
    _room = null;
    if (room != null) await _teardownRoom(room);
  }

  /// Disconnects + disposes [room]. Disposing matters: without it the Room's
  /// engine/participant listeners keep firing after we drop our reference,
  /// and late events touch already-disposed Participant objects.
  Future<void> _teardownRoom(Room room) async {
    try {
      await room.disconnect();
    } catch (e) {
      utdLog(() => '[UTDRoomManager] room.disconnect failed (non-fatal): $e');
    }
    try {
      await room.dispose();
    } catch (e) {
      utdLog(() => '[UTDRoomManager] room.dispose failed (non-fatal): $e');
    }
  }

  /// Send data to all or specific participants.
  /// Sends an in-room command to all or specific participants.
  ///
  /// [lossy] — best-effort UDP-style delivery for high-frequency ephemeral
  /// signals (tap-hearts pulses): no retransmission, no ordering, never
  /// queues behind reliable traffic. Default false (reliable channel).
  Future<void> sendData(
    Map<String, dynamic> data, {
    List<String>? destinationIdentities,
    bool lossy = false,
  }) async {
    if (_room == null || localParticipant == null) return;

    // Diagnostic only. `permissions.canPublishData` is a local cache that the
    // SDK hydrates from the server (JoinResponse / participant_update); it can
    // read false transiently before hydration. The packet is still sent below,
    // and the engine now grants canPublishData as an invariant for every
    // participant, so a stale false here does not mean the packet is dropped.
    if (!localParticipant!.permissions.canPublishData) {
      utdLog(() => 'ℹ️ [UTDRoomManager] local canPublishData cache is false '
          '(may be pre-hydration); sending data packet anyway.');
    }

    final jsonString = jsonEncode(data);
    final bytes = Uint8List.fromList(utf8.encode(jsonString));

    try {
      await localParticipant!.publishData(
        bytes,
        reliable: lossy ? false : UTDConstants.reliableDataChannel,
        destinationIdentities: destinationIdentities,
      );
    } catch (e) {
      utdLog(() => '⚠️ [UTDRoomManager] sendData failed: $e');
    }
  }

  // ---------------------------------------------------------------------------
  // Private — the media engine event wiring
  // ---------------------------------------------------------------------------

  void _setupListeners() {
    final generation = _roomGeneration;
    _listener = _room!.createListener();

    _listener!
      ..on<ParticipantConnectedEvent>(_onParticipantConnected)
      ..on<ParticipantDisconnectedEvent>(_onParticipantDisconnected)
      ..on<ParticipantAttributesChanged>(_onParticipantAttributesChanged)
      ..on<ParticipantMetadataUpdatedEvent>(_onParticipantMetadataChanged)
      ..on<TrackSubscribedEvent>(_onTrackSubscribed)
      ..on<TrackUnsubscribedEvent>(_onTrackUnsubscribed)
      ..on<TrackMutedEvent>(_onRemoteTrackMuteChanged)
      ..on<TrackUnmutedEvent>(_onRemoteTrackMuteChanged)
      ..on<DataReceivedEvent>((e) => _onDataReceived(e, generation))
      ..on<ActiveSpeakersChangedEvent>(_onActiveSpeakersChanged)
      ..on<RoomDisconnectedEvent>(_onRoomDisconnected)
      ..on<RoomReconnectingEvent>(_onRoomReconnecting)
      ..on<RoomReconnectedEvent>(_onRoomReconnected)
      ..on<RoomMetadataChangedEvent>(_onRoomMetadataChanged);
  }

  void _onParticipantConnected(ParticipantConnectedEvent event) {
    if (_disposed || _participantJoinedController.isClosed) return;
    _participantJoinedController.add(event.participant);
  }

  void _onParticipantDisconnected(ParticipantDisconnectedEvent event) {
    if (_disposed) return;
    // Clear any lingering camera tile for the departed participant in case the
    // unsubscribe event did not arrive before the disconnect.
    _dropRemoteVideoTrack(event.participant.identity);
    if (_participantLeftController.isClosed) return;
    _participantLeftController.add(event.participant);
  }

  void _onParticipantAttributesChanged(ParticipantAttributesChanged event) {
    if (_disposed || _participantAttributesChangedController.isClosed) return;
    _participantAttributesChangedController.add(event.participant);
  }

  void _onParticipantMetadataChanged(ParticipantMetadataUpdatedEvent event) {
    if (_disposed || _participantMetadataChangedController.isClosed) return;
    _participantMetadataChangedController.add(event.participant);
  }

  /// Emits the remote participant whose track mute state just changed, so the
  /// room's mute/camera sets update on the event instead of on the next poll.
  Stream<RemoteParticipant> get remoteTrackStateStream =>
      _remoteTrackStateController.stream;
  final StreamController<RemoteParticipant> _remoteTrackStateController =
      StreamController<RemoteParticipant>.broadcast();

  /// When true, every remote AUDIO track is disabled on subscribe — the
  /// "speaker off" state must silence ALL output (earpiece included), not
  /// just reroute the speakerphone. Maintained by UTDMediaController.
  bool remoteAudioMuted = false;

  /// When true, every remote VIDEO publication is disabled on subscribe — the
  /// app is backgrounded (screen dark), so decoding video is pure battery/
  /// network waste. Covers tracks that arrive WHILE backgrounded (a guest
  /// going live); tracks already subscribed are toggled directly by
  /// UTDRoomController. Maintained by the controller's lifecycle watcher.
  bool remoteVideoPaused = false;

  /// Enable/disable playback of every remote audio publication. THE one place
  /// "speaker off" is applied.
  ///
  /// It used to have a rival: the media controller kept its own flag and
  /// disabled PUBLICATIONS while this disabled TRACKS. Neither knew about the
  /// other, so a room muted through one path and unmuted through the other left
  /// a remote speaker disabled with every flag reading "unmuted" — and that
  /// listener never heard that person again for the rest of the session. An
  /// integrator reported exactly that: a host unmuted their microphone and the
  /// listener heard nothing, while the engine correctly showed the track live.
  ///
  /// Publication scope, not track scope: a publication that has not been
  /// subscribed yet has no track to disable, which is how a newcomer's audio
  /// escaped the mute entirely. Disabling the publication also stops the server
  /// sending audio nobody is listening to.
  void setAllRemoteAudioEnabled(bool enabled) {
    remoteAudioMuted = !enabled;
    final room = _room;
    if (room == null) return;
    for (final participant in room.remoteParticipants.values) {
      for (final pub in participant.audioTrackPublications) {
        _applyRemoteAudioMute(pub);
      }
    }
  }

  /// Brings one remote audio publication in line with the current speaker
  /// state. Every path that can change either one goes through here.
  void _applyRemoteAudioMute(TrackPublication pub) {
    if (pub is! RemoteTrackPublication) return;
    try {
      remoteAudioMuted ? pub.disable() : pub.enable();
    } catch (_) {}
  }

  /// A REMOTE participant muted or unmuted one of their tracks.
  ///
  /// Two things have to happen, and neither did:
  ///
  /// 1. **Audio has to obey the speaker state.** Nothing was listening for
  ///    unmute, so with the speaker off, a participant who was already in the
  ///    room and simply started talking came through at full volume — the mute
  ///    only ever reached people who were publishing at the moment it was
  ///    pressed, or who joined afterwards. And with the speaker ON, a
  ///    publication left disabled by an earlier mute stayed disabled for ever;
  ///    this is what heals it.
  /// 2. **The room's own view of who is muted / who has a camera has to
  ///    change.** That was driven only by a 2-second poll, so a camera going
  ///    on or off showed up late, and an integrator on two devices reported it
  ///    as not showing up at all.
  void _onRemoteTrackMuteChanged(dynamic event) {
    if (_disposed) return;
    // TrackMutedEvent and TrackUnmutedEvent carry the same two fields but share
    // no common supertype that exposes them, so they are read structurally.
    final TrackPublication pub = event.publication as TrackPublication;
    final participant = event.participant;
    if (participant is! RemoteParticipant) return;
    if (pub.source == TrackSource.microphone) _applyRemoteAudioMute(pub);
    if (!_remoteTrackStateController.isClosed) {
      _remoteTrackStateController.add(participant);
    }
  }

  void _onTrackSubscribed(TrackSubscribedEvent event) {
    if (_disposed) return;
    // Speaker-off must also silence audio that arrives AFTER the mute.
    if (event.publication.source == TrackSource.microphone) {
      _applyRemoteAudioMute(event.publication);
    }
    // Only camera video tiles are tracked here. Mic + screen-share are handled
    // elsewhere (audio playback / mute-all) and must not land in the tile map.
    if (event.publication.source != TrackSource.camera) return;
    final track = event.track;
    if (track is! VideoTrack) return;
    // Backgrounded viewer: stop the SFU from forwarding this fresh video track
    // (the already-subscribed ones were disabled by the lifecycle watcher).
    if (remoteVideoPaused) {
      try {
        unawaited(event.publication.disable());
      } catch (_) {}
    }
    final identity = event.participant.identity;
    final next = Map<String, VideoTrack>.from(videoTracksNotifier.value)
      ..[identity] = track;
    videoTracksNotifier.value = next;
    utdLog(() => '🎥 [UTDRoomManager] camera track subscribed: $identity');
  }

  void _onTrackUnsubscribed(TrackUnsubscribedEvent event) {
    if (_disposed) return;
    if (event.publication.source != TrackSource.camera) return;
    final identity = event.participant.identity;
    if (!videoTracksNotifier.value.containsKey(identity)) return;
    final next = Map<String, VideoTrack>.from(videoTracksNotifier.value)
      ..remove(identity);
    videoTracksNotifier.value = next;
    utdLog(() => '🎥 [UTDRoomManager] camera track unsubscribed: $identity');
  }

  /// Drops [identity]'s remote camera track from [videoTracksNotifier] if
  /// present. Belt-and-suspenders for the case where a participant disconnects
  /// without a preceding [TrackUnsubscribedEvent].
  void _dropRemoteVideoTrack(String identity) {
    if (!videoTracksNotifier.value.containsKey(identity)) return;
    final next = Map<String, VideoTrack>.from(videoTracksNotifier.value)
      ..remove(identity);
    videoTracksNotifier.value = next;
  }

  /// Ids of messages already delivered on [dataStream], newest last.
  ///
  /// The SFU's own reliable-data de-duplication keys on the sending PARTICIPANT
  /// (participant sid + per-sender sequence). A message injected through the
  /// SERVER API has neither, and the SFU stamps no sequence on it — so every
  /// message the engine broadcasts (seat updates, role changes, PK scores,
  /// force-mutes, invitations, and app payloads sent through `/send-data`)
  /// travelled with NO duplicate protection at all, while participant-to-
  /// participant messages were covered. A customer measured the same frame
  /// delivered 3x in 76ms: one animation played three times on every receiver, and
  /// anything else on the channel — a seat update, a PK score — was exposed to
  /// exactly the same thing with nobody watching for it.
  ///
  /// The engine now puts a unique id in each message's TOPIC, so a repeat is
  /// identified EXACTLY. Two separate sends carry two different ids and are
  /// both delivered: this drops a duplicate DELIVERY, never a duplicate
  /// ACTION — a sender that publishes the same frame three times still
  /// produces three messages here.
  final _seenMessageIds = <String>{};
  final _seenMessageOrder = <String>[];

  /// Bound on remembered ids. A duplicate delivery arrives within milliseconds
  /// of the original (the observed window was 76ms), so a few hundred ids is
  /// far more history than the mechanism needs, and memory stays fixed no
  /// matter how long the room runs.
  static const _maxRememberedMessageIds = 512;

  /// True when this exact message was already delivered — and records it when
  /// new. A message with no id (an older engine, or a sender that sets its own
  /// topic) is always delivered: the guard never drops what it cannot
  /// positively identify as a repeat.
  /// Exposes the duplicate check so the contract it encodes — drop a repeated
  /// DELIVERY, never a distinct send — can be asserted without a live SFU.
  @visibleForTesting
  bool debugIsDuplicateDelivery(String? messageId) =>
      _isDuplicateDelivery(messageId);

  /// Test seam: run a raw SDK data event through the same handler the live room uses.
  @visibleForTesting
  void debugReceive(DataReceivedEvent event) => _onDataReceived(event, _roomGeneration);

  /// Test seam: deliver a frame (payload + the transport-authenticated sender) as if it had arrived.
  @visibleForTesting
  void debugEmitFrame(UTDDataFrame frame) => _dataFrameController.add(frame);

  bool _isDuplicateDelivery(String? messageId) {
    if (messageId == null || messageId.isEmpty) return false;

    if (!_seenMessageIds.add(messageId)) return true;

    _seenMessageOrder.add(messageId);
    if (_seenMessageOrder.length > _maxRememberedMessageIds) {
      _seenMessageIds.remove(_seenMessageOrder.removeAt(0));
    }
    return false;
  }

  /// A reserved (`_`) type a PARTICIPANT may send, by the rule of the room: the live host's `_live_ended`. Set by the controller; null accepts none.
  bool Function(String type, String sender, Map<String, dynamic> data)? reservedFrameAllow;

  void _onDataReceived(DataReceivedEvent event, int generation) {
    if (_disposed || _dataController.isClosed) return;
    if (generation != _roomGeneration) return;
    // Checked before decoding: a duplicate costs nothing to reject.
    if (_isDuplicateDelivery(event.topic)) {
      if (kDebugMode) {
        utdLog(() => '📨 [UTDRoomManager] dropped duplicate delivery '
            '(topic=${event.topic})');
      }
      return;
    }
    try {
      final jsonString = utf8.decode(event.data);
      final data = jsonDecode(jsonString) as Map<String, dynamic>;
      // The engine's own `_` messages are accepted from the server only: a participant can publish any frame, and must not be able to
      // say "you are banned", "this user is the host" or "the live is over" in the server's name.
      final refusal = reservedFrameRefusal(data, event.participant?.identity ?? event.senderIdentity, allow: reservedFrameAllow);
      if (refusal != null) {
        utdLog(() => '[UTDRoomManager] dropped a reserved frame: $refusal');
        return;
      }
      utdLog(() => '📨 [UTDRoomManager] Data received: $data');

      _dataController.add(data);
      if (!_dataFrameController.isClosed) {
        _dataFrameController.add(UTDDataFrame(
          payload: data,
          id: event.topic == null || event.topic!.isEmpty ? null : event.topic,
          // The participant when the SDK resolved him, else the identity the packet itself names (SDK 2.9.9+):
          // a participant the SDK cannot resolve at that moment (join race, just left) is still identified,
          // and only data with no identity at all (the Server API) reaches the app as a frame with none.
          senderIdentity: event.participant?.identity ?? event.senderIdentity,
        ));
      }
    } catch (e) {
      utdLog(() => '[UTDRoomManager] Failed to parse data message: $e');
    }
  }

  void _onActiveSpeakersChanged(ActiveSpeakersChangedEvent event) {
    if (_disposed || _activeSpeakersController.isClosed) return;
    _activeSpeakersController.add(event.speakers);
  }

  /// Called when room metadata changes (backend updates _seats, etc.)
  void _onRoomMetadataChanged(RoomMetadataChangedEvent event) {
    if (_disposed || _roomMetadataController.isClosed) return;
    final metadata = event.metadata;
    if (metadata != null && metadata.isNotEmpty) {
      utdLog(() => '🏠 [UTDRoomManager] Room metadata changed: ${metadata.length} chars');
      _roomMetadataController.add(metadata);
    }
  }

  void _onRoomDisconnected(RoomDisconnectedEvent event) {
    if (_disposed) return;
    lastDisconnectReason = event.reason;
    connectionState.value = UTDConnectionState.disconnected;
    if (event.reason == DisconnectReason.participantRemoved) {
      onParticipantRemoved?.call();
    }
  }

  void _onRoomReconnecting(RoomReconnectingEvent event) {
    if (_disposed) return;
    connectionState.value = UTDConnectionState.reconnecting;
  }

  void _onRoomReconnected(RoomReconnectedEvent event) {
    if (_disposed) return;
    connectionState.value = UTDConnectionState.connected;
  }

  /// Dispose all resources.
  void dispose() {
    if (_disposed) return;
    _disposed = true;
    _listener?.dispose();
    _dataController.close();
    _roomMetadataController.close();
    _participantJoinedController.close();
    _participantLeftController.close();
    _participantAttributesChangedController.close();
    _participantMetadataChangedController.close();
    _activeSpeakersController.close();
    connectionState.dispose();
    videoTracksNotifier.dispose();
    // Defense-in-depth: every reachable exit path calls leave()/disconnect()
    // first (so _room is usually already null here), but if a consumer destroys
    // the controller while still connected, tear down the SFU socket + published
    // tracks rather than leak them. Fire-and-forget — dispose() is synchronous.
    final room = _room;
    _room = null;
    if (room != null) unawaited(_teardownRoom(room));
  }
}

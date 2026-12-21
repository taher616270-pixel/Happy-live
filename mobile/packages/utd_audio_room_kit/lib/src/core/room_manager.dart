// ignore_for_file: invalid_use_of_visible_for_testing_member
import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:utd_media_client/utd_media_client.dart';
import 'package:utd_stream_sdk/utd_stream_sdk.dart' as sdk;

import '../models/data_frame.dart';
import 'audio_mode.dart';
import 'connection_state.dart';
import 'constants.dart';
import 'join_timeline.dart';
import 'log.dart';
import 'reserved_frames.dart';
import 'room_feed.dart';

export 'connection_state.dart';

/// The kit's handle on the real-time room, now a thin layer over a session of `utd_stream_sdk` ([sdk.UTDRoom], 4.0).
///
/// The SDK owns the connection: the dial and its budget, the pacing of repeated dials, the engine's final answer, the
/// recovery after a drop on the published reconnection table, the force-exit, the de-duplication of repeated deliveries
/// and the data plane. This class keeps what the kit's controllers read (the members below, unchanged for the apps that
/// reach them through `controller.roomManager`), adds the kit's room options (audio bitrate, no video) and maps the SDK's
/// state onto the kit's own [UTDConnectionState].
///
/// Deprecated in 4.0 as an app-facing type: apps read [UTDRoomController.session], `dialingStoppedBy` and `resumeDialing` instead. The
/// class stays (the kit's own controllers still ride it) and `controller.roomManager` keeps working until 5.0.
@Deprecated('Use UTDRoomController.session (the SDK UTDRoom). Removed in 5.0.')
class UTDRoomManager implements UTDRoomFeed {
  UTDRoomManager({sdk.UTDRoom? session})
      : session = session ?? sdk.UTDRoom(
          roomOptions: kitRoomOptions,
          pacer: _pacer(),
          // A voice room keeps the microphone alive when the app moves to the background (the app can restyle or turn it off).
          foregroundService: sdk.UTDForegroundServiceConfig.enabledDefault,
        ) {
    this.session.dialTrace = UTDJoinTimeline.mark;
    this.session.connectionState.addListener(_mirrorState);
    _subs
      ..add(this.session.dataFrames.listen(_onFrame))
      ..add(this.session.roomMetadataStream.listen(_roomMetadata.add))
      ..add(this.session.forceExit.listen(_onForceExit))
      ..add(this.session.events.listen(_onEvent));
  }

  /// The SDK session this manager rides.
  final sdk.UTDRoom session;

  @override
  ValueListenable<Set<String>> get micMutedByMessage => session.mutedByMessage;

  static sdk.UTDRedialPacer _pacer() => sdk.UTDRedialPacer(
        policy: const sdk.UTDReconnectPolicy(
          initialDelay: UTDConstants.reconnectInitialDelay,
          maxDelay: UTDConstants.reconnectMaxDelay,
          jitterFraction: UTDConstants.reconnectJitterFraction,
        ),
      );

  /// What the kit asks of the media engine: 48 kbps music preset for the voice (measured: 24 kbps was a thin voice on a
  /// clean network), DTX on, a camera ceiling nobody should pay for in an audio room, adaptive stream and dynacast.
  static const RoomOptions kitRoomOptions = RoomOptions(
    adaptiveStream: UTDConstants.defaultAdaptiveStream,
    dynacast: UTDConstants.defaultDynacast,
    defaultAudioPublishOptions: AudioPublishOptions(encoding: AudioEncoding.presetMusic, dtx: true),
    defaultCameraCaptureOptions: CameraCaptureOptions(
      params: VideoParameters(
        description: 'utd_audio_room_camera',
        dimensions: VideoDimensions(320, 180),
        encoding: VideoEncoding(maxFramerate: 15, maxBitrate: 120 * 1000),
      ),
      maxFrameRate: 15,
    ),
    defaultVideoPublishOptions: VideoPublishOptions(
      videoEncoding: VideoEncoding(maxFramerate: 15, maxBitrate: 120 * 1000),
      simulcast: false,
      videoCodec: UTDConstants.defaultVideoCodec,
    ),
  );

  final List<StreamSubscription<dynamic>> _subs = [];
  bool _disposed = false;

  /// Notifies UI of connection state changes (the SDK's state, with `forceExit` read as `disconnected`; `error` is set
  /// by [connect] when the dial gave up).
  final ValueNotifier<UTDConnectionState> connectionState = ValueNotifier(UTDConnectionState.disconnected);

  Room? _lastConnectedRoom;
  UTDConnectionState _previous = UTDConnectionState.disconnected;

  /// Fired when the SDK re-established the session on a NEW media-engine room after a drop (everything that held the old
  /// room, such as the media controller's listener, must attach to the new one).
  void Function()? onReestablished;

  /// Hooks of the SDK's tiered recovery: a short outage re-reads the room's state, a longer one re-syncs it in full.
  set onLightSync(Future<void> Function()? v) => session.onLightSync = v;
  set onFullSync(Future<void> Function()? v) => session.onFullSync = v;

  void _mirrorState() {
    if (_disposed) return;
    final next = _mapState(session.connectionState.value);
    final back = _previous == UTDConnectionState.reconnecting && next == UTDConnectionState.connected;
    _previous = next;
    connectionState.value = next;
    if (next == UTDConnectionState.connected) {
      final room = session.room;
      if (back && _lastConnectedRoom != null && !identical(room, _lastConnectedRoom)) {
        _lastConnectedRoom = room;
        onReestablished?.call();
      }
      _lastConnectedRoom = room;
    }
  }

  static UTDConnectionState _mapState(sdk.UTDConnectionState s) => switch (s) {
        sdk.UTDConnectionState.disconnected => UTDConnectionState.disconnected,
        sdk.UTDConnectionState.connecting => UTDConnectionState.connecting,
        sdk.UTDConnectionState.connected => UTDConnectionState.connected,
        sdk.UTDConnectionState.reconnecting => UTDConnectionState.reconnecting,
        sdk.UTDConnectionState.forceExit => UTDConnectionState.disconnected,
      };

  /// Reason for the most recent room disconnect (if any).
  DisconnectReason? get lastDisconnectReason => session.lastDisconnectReason;

  /// Fired when the SERVER removed us from the room (a ban, or the identity signed in elsewhere). Used as a ban fallback
  /// when the `_banned` data message is not delivered before the removal.
  void Function()? onParticipantRemoved;

  void _onForceExit(sdk.UTDForceExitReason reason) {
    if (_disposed) return;
    if (reason == sdk.UTDForceExitReason.banned) onParticipantRemoved?.call();
  }

  /// Fired when the SDK gave up getting the user back (the table's 20 minutes, or a final refusal).
  Stream<sdk.UTDForceExitReason> get forceExit => session.forceExit;

  // ── Data plane ───────────────────────────────────────────────────────────────────────────────────────────────────

  final StreamController<UTDDataFrame> _frames = StreamController.broadcast();
  final StreamController<String> _roomMetadata = StreamController.broadcast();

  void _onFrame(sdk.UTDDataFrame f) {
    if (_disposed || _frames.isClosed) return;
    // The SDK (0.5.6 and later) already accepts the engine's `_` messages from the server only; the kit checks again, so a regression there does not reopen it.
    if (reservedFrameRefusal(f.payload, f.senderIdentity, allow: (type, sender, data) => type == '_utd_cue' && data['sender_id'] == sender) != null) return;
    _frames.add(UTDDataFrame(payload: f.payload, id: f.id, senderIdentity: f.senderIdentity));
  }

  /// Incoming data channel messages (the kit's in-room data channel), decoded.
  Stream<Map<String, dynamic>> get dataStream => session.dataStream;

  /// The same messages with the transport metadata the payload cannot carry (the engine's id, the sender the server
  /// stamped). A repeated delivery was already dropped by the SDK.
  @override
  Stream<UTDDataFrame> get dataFrameStream => _frames.stream;

  Stream<String> get roomMetadataStream => _roomMetadata.stream;

  @visibleForTesting
  void debugEmitRoomMetadata(String metadata) => _roomMetadata.add(metadata);

  /// Test seam: deliver a frame as if it had arrived.
  @visibleForTesting
  void debugEmitFrame(UTDDataFrame frame) => _frames.add(frame);

  /// Test seam: run a raw media-client data event through the same handler the live room uses.
  @visibleForTesting
  void debugReceive(DataReceivedEvent event) => session.debugReceiveEvent(event);

  @visibleForTesting
  bool debugIsDuplicateDelivery(String? messageId) => session.debugIsDuplicateDelivery(messageId);

  /// Sends one JSON message. Never throws: a failure (offline, a writing ban the SDK refuses) is logged, so a banned or
  /// disconnected sender cannot break the UI.
  @override
  Future<void> sendData(Map<String, dynamic> data, {List<String>? destinationIdentities}) async {
    try {
      await session.sendJson(data, to: destinationIdentities);
    } catch (e) {
      utdLog(() => '⚠️ [UTDRoomManager] sendData failed: $e');
    }
  }

  // ── Participants ─────────────────────────────────────────────────────────────────────────────────────────────────

  Stream<T> _only<T extends RoomEvent>() => session.events.where((e) => e is T).cast<T>();

  @override
  Stream<Participant> get participantJoinedStream => _only<ParticipantConnectedEvent>().map((e) => e.participant);
  @override
  Stream<Participant> get participantLeftStream => _only<ParticipantDisconnectedEvent>().map((e) => e.participant);
  @override
  Stream<Participant> get participantAttributesChangedStream =>
      _only<ParticipantAttributesChanged>().map((e) => e.participant);
  @override
  Stream<Participant> get participantMetadataChangedStream =>
      _only<ParticipantMetadataUpdatedEvent>().map((e) => e.participant);

  /// The server's active-speaker list, in the same turn as the media update.
  Stream<List<Participant>> get activeSpeakersStream => _only<ActiveSpeakersChangedEvent>().map((e) => e.speakers);

  /// Drops any remote VIDEO subscription the moment it appears: this kit renders no video, and subscribing cannot be
  /// filtered by kind (autoSubscribe off would take the AUDIO with it). The SFU's dynacast then stops the sender uploading.
  void _onEvent(RoomEvent event) {
    if (_disposed || event is! TrackPublishedEvent) return;
    if (!shouldDropRemoteSubscription(event.publication.kind)) return;
    utdLog(() => '🏠 [UTDRoomManager] dropping remote video subscription from ${event.participant.identity} — '
        'this kit renders no video');
    event.publication.unsubscribe();
  }

  Room? get room => session.room;

  @override
  LocalParticipant? get localParticipant => session.localParticipant;

  @override
  List<RemoteParticipant> get remoteParticipants => session.room?.remoteParticipants.values.toList() ?? [];

  String? get currentRoomName => session.room?.name;

  // ── Permissions and identity (read by the chat and seat gates) ─────────────────────────────────────────────────────

  @visibleForTesting
  ParticipantPermissions? debugPermissions;

  @visibleForTesting
  bool? Function()? debugCanPublishData;

  /// True when the engine took `canPublishData` from the local user (a writing ban): every data packet of the device is
  /// dropped without an error. A ban takes canPublishData away but never canSubscribe; the media client's default object
  /// (read before the join answer is applied) has both false: "not loaded yet", never a ban.
  bool get dataPublishDenied {
    final probe = debugCanPublishData;
    if (probe != null) return probe() == false;
    if (connectionState.value != UTDConnectionState.connected) return false;
    final lp = localParticipant;
    if (lp == null && debugPermissions == null) return false;
    final p = debugPermissions ?? lp!.permissions;
    return !p.canPublishData && p.canSubscribe;
  }

  @visibleForTesting
  String? debugRoomMetadata;

  @visibleForTesting
  String? debugLocalIdentity;

  String? get roomMetadata => debugRoomMetadata ?? session.room?.metadata;

  bool get hasRoom => session.room != null || debugRoomMetadata != null;

  String? get localIdentity => debugLocalIdentity ?? localParticipant?.identity;

  // ── Dialing ────────────────────────────────────────────────────────────────────────────────────────────────────────

  /// Refuses every further dial: the engine's final answer (a suspended project, a ban...). The SDK rethrows it from
  /// [connect], so an app that calls connect in its own loop is stopped too.
  void stopDialing(Object refusal) => session.stopDialing(refusal);

  /// Allows dialing again after [stopDialing].
  void resumeDialing() => session.resumeDialing();

  /// The refusal that stopped dialing, or null while dialing is allowed.
  Object? get dialingStoppedBy => session.dialingStoppedBy;

  /// Connect options of attempt [attempt] (0-based): the first gives up its signal phase sooner.
  @visibleForTesting
  static ConnectOptions connectOptionsFor(int attempt) => sdk.UTDRoom.connectOptionsFor(attempt);

  /// Test seam: replaces the media-engine connect call and receives the options chosen for that attempt.
  @visibleForTesting
  Future<void> Function(String url, String token, ConnectOptions options)? get debugConnect => session.debugConnect;
  set debugConnect(Future<void> Function(String url, String token, ConnectOptions options)? v) =>
      session.debugConnect = v;

  /// Test seam: replaces the media-engine dial, for the first connect and for the SDK's recovery redials alike.
  @visibleForTesting
  Future<void> Function(String url, String token)? get debugDialer => _debugDialer;
  set debugDialer(Future<void> Function(String url, String token)? v) {
    _debugDialer = v;
    session.debugConnect = v == null ? null : (url, token, options) => v(url, token);
    session.debugDialer = v == null ? null : (res) => v(res.url, res.token);
  }

  Future<void> Function(String url, String token)? _debugDialer;

  /// Test seam: replaces only the dial the SDK's RECOVERY performs (the first connect stays real).
  @visibleForTesting
  set debugRejoinDialer(Future<void> Function(String url, String token)? v) =>
      session.debugDialer = v == null ? null : (res) => v(res.url, res.token);

  /// Connects to the room. [roomName] identifies the dial for pacing: consecutive dials of the same room back off, a
  /// different room starts fresh. Throws the engine's final refusal when dialing was stopped; a dial that gave up throws a
  /// `UTDStreamException` (network) and leaves the state at `error`.
  Future<void> connect(String url, String token, {String? roomName}) async {
    if (_disposed) return;
    // Keep the OS out of telephony/VoIP mode for the whole room: it must run before the engine connects.
    UTDAudioMode.enableMediaMode();
    try {
      await session.connect(url, token, roomName: roomName);
    } catch (e) {
      if (!_disposed && session.dialingStoppedBy == null) connectionState.value = UTDConnectionState.error;
      rethrow;
    }
    UTDJoinTimeline.mark('connected');
  }

  /// Cancels a dial in flight (a leave is about to follow).
  void cancelDial() => session.cancelDial();

  /// Leaves the room. The manager stays reusable.
  Future<void> disconnect() => session.disconnect();

  /// RTT in ms on the session's selected ICE candidate pair, or null with no session or measurement.
  Future<double?> transportRttMs() => session.transportRttMs();

  // ── Recovery (the SDK's) ────────────────────────────────────────────────────────────────────────────────────────────

  /// How the SDK mints a fresh token when it has to re-establish the session.
  set rejoinTokenProvider(Future<sdk.UTDTokenResponse> Function()? v) => session.rejoinTokenProvider = v;

  /// The reconnection table the SDK follows (see `UTDReconnectSchedule`); the default is the published one.
  sdk.UTDReconnectSchedule get reconnectSchedule => session.schedule;
  set reconnectSchedule(sdk.UTDReconnectSchedule v) => session.schedule = v;

  /// Test seam: a virtual clock and sleep for the SDK's pacing and recovery loop.
  @visibleForTesting
  void debugClock(DateTime Function() now, Future<void> Function(Duration) wait) => session.debugClock(now, wait);

  /// Ends any recovery in progress and keeps another from starting (see `UTDRoom.stopRecovery`).
  void stopRecovery() => session.stopRecovery();

  /// Gets back into the room now (see `UTDRoom.rejoinNow`).
  Future<bool> rejoinNow() => session.rejoinNow();

  bool get isRejoining => session.isRejoining;

  /// Dispose. A still-live room cannot outlive the manager (it is torn down by the SDK).
  void dispose() {
    if (_disposed) return;
    _disposed = true;
    for (final s in _subs) {
      s.cancel();
    }
    session.connectionState.removeListener(_mirrorState);
    unawaited(session.dispose());
    _frames.close();
    _roomMetadata.close();
    connectionState.dispose();
  }
}

bool shouldDropRemoteSubscription(TrackType kind) => kind == TrackType.VIDEO;

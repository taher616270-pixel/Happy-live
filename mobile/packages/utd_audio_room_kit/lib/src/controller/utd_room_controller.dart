import 'dart:async';

import 'package:dio/dio.dart' show DioException;
import 'package:flutter/material.dart';
import 'package:utd_stream_sdk/utd_stream_sdk.dart' as sdk;
import 'package:utd_media_client/utd_media_client.dart';

import '../api/utd_api_client.dart';
import 'muted_mic_preparer.dart';
import 'music_controller.dart';
import '../api/token_api.dart';
import '../api/seat_api.dart';
import '../api/speaker_api.dart';
import '../api/ban_api.dart';
import '../api/role_api.dart';
import '../api/comment_api.dart';
import '../models/room_mode.dart';
import '../models/slots.dart';
import '../core/attribute_keys.dart';
import '../core/audio_mode.dart';
import '../core/chat_ban.dart';
import '../core/connection_prewarm.dart';
import '../core/constants.dart';
import '../core/room_manager.dart';
import '../core/token_refresh.dart';
import '../core/token_source.dart';
import '../core/device_id.dart';
import '../core/device_info.dart';
import '../minimizing/minimize_controller.dart';
import '../minimizing/pip_controller.dart';
import '../core/participant_registry.dart';
import '../models/participant_model.dart';
import '../models/seat_model.dart';
import '../theme/utd_room_strings.dart';
import '../theme/utd_room_theme.dart';
import '../widgets/speaker_invitation_dialog.dart';
import 'chat_controller.dart';
import 'invitation_flow.dart';
import 'media_controller.dart';
import 'host_actions.dart';
import 'kit_apis.dart';
import '../core/chat_mute.dart';
import 'roster.dart';
import 'session_wiring.dart';
import 'mic_tracker.dart';
import 'seat_controller.dart';
import '../core/device_identity.dart';
import '../core/log.dart';
export 'invitation_flow.dart' show UTDInvitationFailure;

part 'parts/surface.dart';
part 'parts/token_flow.dart';
part 'parts/join_leave.dart';
part 'parts/lifecycle.dart';
part 'parts/attributes.dart';
part 'parts/ban_invitation.dart';
part 'parts/api_setup.dart';

class UTDRoomController with _UTDSurface, _UTDTokenFlow, _UTDJoinLeave, _UTDLifecycle, _UTDAttributes, _UTDBanInvitation, _UTDApiSetup {
  static UTDRoomController? _activeController;

  /// The currently active room controller, if any.
  static UTDRoomController? get activeController => _activeController;

  /// Whether any room is currently active.
  /// Whether this controller may touch process-wide state (the system PiP
  /// registration, the single minimize overlay): it is the active room, or no
  /// room is active. A late `leave()` of an OLD room returns false once a newer
  /// room is active, so it cannot cancel that room's PiP or dismiss its overlay.
  bool get ownsProcessWideState =>
      _activeController == null || identical(_activeController, this);

  static bool get hasActiveRoom => _activeController?.isConnected == true;

  /// Optional app-side warm-up that makes the NEXT room entry faster. Call it
  /// when entering a room becomes likely (e.g. the rooms lobby opens): it
  /// pre-opens the TLS connection to the token host, heats the device-id and
  /// device-info caches, and pre-warms DNS/TLS to the RTC edge of the last
  /// join — all off the critical path.   /// Best-effort: never throws, safe to fire-and-forget, cheap to call
  /// repeatedly (everything is cached).
  ///
  /// Call it as early as the app can: at launch, or when the room list opens,
  /// not on the first tap. [rtcUrl] is the RTC edge (`wss://...`) to warm on a
  /// first launch, before any join has taught the kit one; once a join has
  /// happened the edge it used is remembered across launches and wins. Calls
  /// within [UTDConnectionPrewarm.freshFor] of an earlier one reuse its result.
  static Future<void> warmUp({String? rtcUrl}) async {
    if (rtcUrl != null) UTDConnectionPrewarm.seedRtcUrl(rtcUrl);
    await Future.wait<void>([
      UTDConnectionPrewarm.prewarmRtc(),
      UTDDeviceId.resolve(),
      UTDDeviceInfoCollector.collect(),
    ]);
  }

  /// The ONE call a rooms list needs: call it when the list appears (again on
  /// refresh, it only extends the window). Warms the RTC
  /// edge now, keeps it warm while the list is up, and lets go by itself
  /// after 45 s without another call, on [stopWarmingRoomList], or when the
  /// app leaves the foreground. HEAD requests only: no token, no room, no
  /// presence, no audio. See [UTDConnectionPrewarm.warmForRoomList].
  static Future<void> warmForRoomList({String? rtcUrl}) async {
    await Future.wait<void>([
      UTDConnectionPrewarm.warmForRoomList(rtcUrl: rtcUrl),
      UTDDeviceId.resolve(),
      UTDDeviceInfoCollector.collect(),
    ]);
  }

  /// Stops the room-list warm-up now (list closed). Idempotent.
  static void stopWarmingRoomList() => UTDConnectionPrewarm.stopWarming();

  /// Why accepting a speaker invitation failed — surfaced through [onInvitationFailed].
  static UTDInvitationFailure mapInvitationAcceptFailure(int? statusCode) =>
      UTDInvitationFlow.mapAcceptFailure(statusCode);

  final UTDRoomManager _roomManager = UTDRoomManager();

  /// The SDK session this controller rides (`utd_stream_sdk`'s `UTDRoom`): the connection, its recovery and the dialing stop.
  /// This is where a 4.0 app reads what it used to read on [roomManager].
  sdk.UTDRoom get session => _roomManager.session;

  /// The refusal that stopped dialing (the engine's final answer: a suspended project, a ban), or null while dialing is allowed.
  Object? get dialingStoppedBy => _roomManager.dialingStoppedBy;

  /// Allows dialing again after the engine's final refusal (see [dialingStoppedBy]).
  void resumeDialing() => _roomManager.resumeDialing();

  /// The kit's layer over the SDK session, kept so 3.x code still compiles.
  ///
  /// Deprecated in 4.0: the connection is the SDK's, so use [session] (the `UTDRoom`), [dialingStoppedBy] and [resumeDialing]. It
  /// keeps working in 4.0 and is removed in 5.0.
  @Deprecated('Use UTDRoomController.session (the SDK UTDRoom), dialingStoppedBy and resumeDialing. Removed in 5.0.')
  UTDRoomManager get roomManager => _roomManager;
  late final UTDSeatController seatController;
  late final UTDMediaController mediaController;

  /// Opens the microphone capture muted once the user is on a seat and may publish (4.0.5); closes it when they leave the seat or the room.
  late final UTDMutedMicPreparer _mutedMic;

  /// The host's music player of the room (see `UTDAudioRoomConfig.musicFilePicker`).
  final UTDMusicController music = UTDMusicController();

  /// Test seam: the muted-microphone preparer.
  @visibleForTesting
  UTDMutedMicPreparer get debugMutedMic => _mutedMic;

  /// The Android foreground service that keeps the room's audio alive while the app is in the background (without one Android silences
  /// it). On by default; `UTDAudioRoomConfig.foregroundService` changes the notification or turns it off, or set `foreground.config`
  /// yourself when you use the controller without the widget. The same object as in 3.x: it is the SDK session's.
  sdk.UTDForegroundService get foreground => _roomManager.session.foreground;

  /// Called when the app stayed in the background for `UTDForegroundServiceConfig.maxDuration` (10 hours by default) and the kit
  /// took the user out of the room: the microphone off, the seat freed, the room left, the notification removed. Show a message or
  /// close the room screen here.
  void Function()? onBackgroundLimitReached;

  /// Called when Android refused the microphone type of the foreground service (the app is in the background, or `RECORD_AUDIO` is
  /// missing) and the kit took the user off the microphone; the user still hears the room. Tell them to come back to the app.
  void Function()? onBackgroundMicrophoneRefused;

  Future<void> _leaveForBackgroundLimit() async {
    try {
      await mediaController.setMicrophoneEnabled(false);
    } catch (_) {
      // leaving frees the seat and ends the session anyway
    }
    await leave();
  }
  late final UTDChatController chatController;
  late final UTDMinimizeController minimize;

  /// Android OS-level Picture-in-Picture controller. Active only while in-room
  /// and only when [UTDMinimizeConfig.enableOSPip] is set; no-op on iOS /
  /// Android < 31, where the in-app minimize overlay remains the fallback.
  late final UTDPipController pip;

  /// The engine API clients (in-room engine host and token edge host), built by [initApi].
  final UTDKitApis _apis = UTDKitApis();

  late final UTDQualityTelemetry _quality = UTDQualityTelemetry(
    roomManager: _roomManager,
    apiClient: () => _apis.apiClient,
    isConnected: () => isConnected,
  );

  /// Access the seat API for direct seat operations.
  UTDSeatApi? get seatApi => _apis.seatApi;

  /// Access the speaker API for request/invitation operations.
  UTDSpeakerApi? get speakerApi => _apis.speakerApi;

  /// Access the ban API for ban/unban/list operations.
  UTDBanApi? get banApi => _apis.banApi;

  /// Access the role API for change-role / list-by-role operations.
  UTDRoleApi? get roleApi => _apis.roleApi;

  /// Access the comment API for chat lock/unlock operations.
  UTDCommentApi? get commentApi => _apis.commentApi;
  late final UTDSessionWiring _wiring = UTDSessionWiring(
    roomManager: _roomManager,
    seats: seatController,
    media: mediaController,
    activeSpeakers: activeSpeakers,
    isDisposed: () => _disposed,
    emitBanned: _emitBanned,
    handleRoleChange: _handleRoleChange,
    onForceExit: () {
      // Free our seat first (best-effort) so we don't linger as a ghost speaker; the bubbled onForceExit then
      // tears the room down and navigates away.
      if (freeSeatOnForceExit) _leaveSeatBestEffort();
      onForceExit?.call();
    },
  );

  /// Set of user IDs currently speaking — updated via RTC events.
  final ValueNotifier<Set<String>> activeSpeakers = ValueNotifier({});

  /// Set of user IDs whose mic is disabled — polled from RTC participants.
  final ValueNotifier<Set<String>> mutedParticipants = ValueNotifier({});

  /// Whether room chat is currently locked (host/admin-only). Driven by the
  /// server: the `_chat_lock` broadcast and the `chat_locked` room-metadata
  /// field, routed through [seatController]. The UI gates the composer on this
  /// plus [isHostOrAdmin] (see [canIComment]); it is never set optimistically.
  final ValueNotifier<bool> commentsLocked = ValueNotifier(false);

  late final UTDRoster _roster = UTDRoster(
    roomManager: _roomManager,
    isDisposed: () => _disposed,
    onParticipantLeft: (identity) => seatController.onParticipantLeft(identity),
    onParticipantJoined: (identity) => seatController.onParticipantJoined(identity),
  );

  /// Stream of all room participants — emits on join/leave.
  Stream<List<UTDParticipant>> get participantsStream => _roster.stream;

  /// Stream of occupied seats — emits whenever seat state changes.
  Stream<List<SeatState>> get occupiedSeatsStream =>
      seatController.occupiedSeatsStream;

  /// Stream of speaker events (requests, invitations, approvals, rejections).
  Stream<Map<String, dynamic>> get speakerEventStream =>
      seatController.speakerEventStream;

  final StreamController<UTDRoleChangeEvent> _roleChangeController =
      StreamController<UTDRoleChangeEvent>.broadcast();

  /// Stream of role changes (`_role_change`) for ALL participants. Emits for
  /// promotions/demotions by the owner and for engine auto-corrections.
  Stream<UTDRoleChangeEvent> get roleChangeStream =>
      _roleChangeController.stream;

  Stream<Participant> get participantJoinedStream =>
      _roomManager.participantJoinedStream;

  Stream<Participant> get participantLeftStream =>
      _roomManager.participantLeftStream;

  /// Fired for every `_role_change` (self or others). The affected user is
  /// [UTDRoleChangeEvent.identity] — the RTC event sender is null.
  void Function(UTDRoleChangeEvent event)? onRoleChanged;

  /// Localized strings used for controller-emitted room-chat lines (e.g. the
  /// admin promote/demote announcements). Wired from the host app's
  /// [UTDAudioRoomConfig]; falls back to [UTDRoomStrings.en] when unset.
  UTDRoomStrings? strings;

  /// Fired when the room stays disconnected past the reconnection handler's
  /// force-exit threshold (>60s). The app should tear down the room and
  /// navigate away. Wired from [seatController] in [connect].
  void Function()? onForceExit;

  /// When true (default), a >60s force-exit also frees the local seat
  /// server-side (best-effort) so the departing user isn't left as a ghost
  /// speaker for everyone else. Safe on a true outage — the POST just fails fast
  /// and the server (participant_left webhook + seat reconciler) is the
  /// authoritative backstop.
  bool freeSeatOnForceExit = true;

  /// When true (default), an app kill ([AppLifecycleState.detached]) best-effort
  /// frees the local seat and disconnects. Backgrounding / minimize / OS PiP are
  /// deliberately NOT affected (those are paused/inactive, not detached).
  bool leaveSeatOnAppKill = true;

  /// Applies an incoming role change to the cache and notifies listeners.
  void _handleRoleChange(UTDRoleChangeEvent event) {
    if (event.identity.isEmpty) return;
    _roster.registry.applyRoleOverlay(event.identity, event.role);
    if (!_roleChangeController.isClosed) {
      _roleChangeController.add(event);
    }
    onRoleChanged?.call(event);
    // Refresh participant-derived UI (seat badges) so the new role shows.
    refreshParticipants();
  }

  /// Applies a comment-lock state change from either the live `_chat_lock`
  /// broadcast or the `chat_locked` room-metadata sync (initial join /
  /// reconnect / missed-event backstop). Only the lock state is updated; no
  /// chat announcement is posted.
  void _handleChatLockChange(bool locked) {
    commentsLocked.value = locked; // ValueNotifier dedups UI rebuilds.
  }

  // ========== Mode Registry ==========
  final Map<String, UTDRoomMode> _modeRegistry = {
    UTDRoomMode.defaultMode.id: UTDRoomMode.defaultMode,
  };

  final ValueNotifier<UTDRoomMode> currentMode = ValueNotifier(
    UTDRoomMode.defaultMode,
  );

  VoidCallback? _modeIdSyncListener;

  /// Wires the modeId → currentMode sync if not already attached, then runs
  /// one immediate sync. The immediate run matters: the pre-connect seat
  /// snapshot ([primeSeats]) can set modeId BEFORE any listener exists, and
  /// ValueNotifier dedups equal writes — so the later identical metadata
  /// apply at connect would never notify, leaving currentMode stuck on the
  /// default layout for the whole session.
  void _ensureModeIdSync() {
    if (_modeIdSyncListener == null) {
      _modeIdSyncListener = () {
        final id = seatController.modeId.value;
        if (id != null) currentMode.value = resolveMode(id);
      };
      seatController.modeId.addListener(_modeIdSyncListener!);
    }
    _modeIdSyncListener!();
  }

  void registerModes(List<UTDRoomMode> modes) {
    for (final mode in modes) {
      _modeRegistry[mode.id] = mode;
    }
  }

  List<UTDRoomMode> get registeredModes => _modeRegistry.values.toList();

  UTDRoomMode resolveMode(String? modeId) {
    if (modeId == null) return UTDRoomMode.defaultMode;
    return _modeRegistry[modeId] ?? UTDRoomMode.defaultMode;
  }

  /// [tokenProvider] is required: the room's tokens come from YOUR server and from nowhere else (see [UTDTokenProvider]).
  UTDRoomController({required UTDTokenProvider tokenProvider}) : _tokenProvider = tokenProvider {
    _roomManager.onReestablished = _onReestablished;
    _forceExitSub = _roomManager.forceExit.listen(_onSessionForceExit);
    _roomManager.connectionState.addListener(_mic.reconcileAdminMuteAfterReconnect);
    _roomManager.connectionState.addListener(_armLeaveOnConnected);
    seatController = UTDSeatController(_roomManager);
    mediaController = UTDMediaController(_roomManager);
    _mutedMic = UTDMutedMicPreparer(
      seats: seatController.seats,
      canPublish: mediaController.canPublish,
      identity: () => _roomManager.localIdentity,
      publishMuted: mediaController.prepareMutedMicrophone,
      release: mediaController.releaseMicrophoneCapture,
    );
    final fg = _roomManager.session.foreground;
    fg.leaveRoom = _leaveForBackgroundLimit;
    fg.onBackgroundLimitReached = () => onBackgroundLimitReached?.call();
    fg.onMicrophoneRefused = () => onBackgroundMicrophoneRefused?.call();
    chatController = UTDChatController(_roomManager);
    // The chat gates and what feeds them never change for the life of this controller, so they are
    // connected once, here, not on every connect.
    wireChatGates();
    minimize = UTDMinimizeController(this);
    pip = UTDPipController(this);
    // PiP entry can race the paused lifecycle event — restore any video the
    // moment PiP is confirmed so a PiP window never shows black video.
    pip.isInPip.addListener(_onPipChangedForBackgroundVideo);
    // Media (non-call) audio profile at the EARLIEST kit entry point: the
    // native engine is built once per process by the first thing that touches
    // it, and options passed later are silently dropped — so claim it the
    // moment the app creates a controller, not first at connect. Idempotent;
    // prepareConnect()/connect() still call it as the safety net.
    UTDAudioMode.enableMediaMode();
    // Start the handset lookup now, unawaited: it is one platform call, and
    // having the answer before the first quality report costs nothing while
    // waiting for it would delay the controller.
    UTDDeviceIdentity.resolve();
  }

  /// OS PiP entry can be reported AFTER the paused transition that accompanies
  /// it (the event channel races the lifecycle callback) — the instant PiP is
  /// confirmed, restore video (no-op when none was paused).
  void _onPipChangedForBackgroundVideo() {
    if (_disposed) return;
    if (pip.isInPip.value) _setRemoteVideoPaused(false);
  }

  ValueNotifier<UTDConnectionState> get connectionState =>
      _roomManager.connectionState;

  bool get isConnected =>
      _roomManager.connectionState.value == UTDConnectionState.connected;

  /// Where this controller's tokens come from: YOUR server (see [UTDTokenProvider]). Required at construction: without one the kit could
  /// not join, redial or renew anything. Asked for the first token, for every redial after a drop and for every renewal of the user
  /// token. Replacing it (the widget sets its own) takes effect on the next request.
  UTDTokenProvider get tokenProvider => _tokenProvider;
  set tokenProvider(UTDTokenProvider v) {
    _tokenProvider = v;
    _syncRejoinProvider();
  }

  UTDTokenProvider _tokenProvider;

  /// Renews the user token: once per expiry refusal, and ahead of time at 80%
  /// of its life.
  UTDTokenRefresher? _tokenRefresher;


  /// The room this controller is currently joined to, as the APP names it.
  /// The engine may prefix the RTC room name, so a resume decision compares
  /// against this rather than against the RTC session's own name.
  String? _joinedRoomName;

  /// Brings a dropped session back by itself: the recovery is the SDK room's (4.0), on its published reconnection table
  /// (waits of 4, 10, 20, 40 s, then 60 s, with a fresh token each time; `UTDForceExitReason.reconnectTimeout` after 20
  /// minutes). The kit hands the SDK a way to mint ([_syncRejoinProvider]) and re-attaches what held the old media room
  /// ([_onReestablished]).
  StreamSubscription<sdk.UTDForceExitReason>? _forceExitSub;

  /// The SDK can recover once a first token was asked for (its arguments are replayed to the app's [tokenProvider]).
  void _syncRejoinProvider() => _roomManager.rejoinTokenProvider = _tokenSource.canMint ? _mintForSdk : null;

  Future<sdk.UTDTokenResponse> _mintForSdk() async {
    try {
      // The token of a REDIAL after a drop: marked `rejoin`, so a provider that caches must mint a fresh one.
      final res = await _mintFreshToken(rejoin: true);
      return sdk.UTDTokenResponse(
        token: res.token,
        url: res.url,
        roomName: res.roomName,
        userToken: res.userToken,
        userTokenExpiresIn: res.userTokenExpiresIn,
      );
    } catch (e) {
      // Final means final: a suspended project, a ban, a product type the project never enabled.
      if (utdIsTerminalRefusal(e)) {
        _noteTerminalRefusal(e);
        // The SDK ends recovery on this; a ban stays a ban there (it is what tells the app it was removed). The original
        // refusal stays what `dialingStoppedBy` returns: it was recorded above and the SDK never overwrites it.
        if (e is UTDBannedException) throw sdk.UTDBannedException('$e');
        throw sdk.UTDStreamException('$e', code: sdk.UTDErrorCode.forbidden);
      }
      utdLog(() => '[UTDRoomController] token mint for the recovery failed: $e');
      if (e is DioException) throw sdk.utdStreamExceptionFromDio(e);
      rethrow;
    }
  }

  /// The media room was replaced by the SDK's recovery: listen to the new one.
  void _onReestablished() {
    if (_disposed) return;
    mediaController.startListening();
  }

  void _onSessionForceExit(sdk.UTDForceExitReason reason) {
    if (_disposed) return;
    // The SDK ended the session (any reason): the user is out of the room, so no leave request stays armed in the service.
    _clearLeave();
    if (reason == sdk.UTDForceExitReason.reconnectTimeout ||
        reason == sdk.UTDForceExitReason.refused ||
        reason == sdk.UTDForceExitReason.roomClosed) {
      // The SDK gave up getting the user back: free the seat, tear the room down (the app navigates away).
      seatController.onForceExit?.call();
      onRejoinFailed?.call();
    }
  }

  /// Test seam: replaces the dial the SDK's recovery performs, so the address the kit re-establishes on can be asserted
  /// without an SFU. Production leaves this null.
  @visibleForTesting
  Future<void> Function(String url, String token, String? roomName)? get debugRejoinDialer => _debugRejoinDialer;
  set debugRejoinDialer(Future<void> Function(String url, String token, String? roomName)? v) {
    _debugRejoinDialer = v;
    // ignore: invalid_use_of_visible_for_testing_member
    _roomManager.debugRejoinDialer =
        v == null ? null : (url, token) => v(url, token, _lastJoin?.roomName ?? _joinedRoomName);
  }

  Future<void> Function(String url, String token, String? roomName)? _debugRejoinDialer;

  /// Fired when the SDK has stopped trying to get the user back into the room: the table's 20 minutes ran out, or the
  /// engine gave a final answer. The app's cue to show an error and leave the room. Not fired when the app itself ended
  /// the session ([leave]), when the user was banned or signed in elsewhere, or on dispose.
  void Function()? onRejoinFailed;

  /// Get the configured App ID.
  String? get appId => _apis.appId;



  static const Duration micRecoveryInterval = UTDMicTracker.recoveryInterval;

  late final UTDMicTracker _mic = UTDMicTracker(
    roomManager: _roomManager,
    registry: _roster.registry,
    seats: () => seatController,
    media: () => mediaController,
    muted: mutedParticipants,
    isDisposed: () => _disposed,
    isConnected: () => isConnected,
    isBackgrounded: () => _appBackgrounded,
  );

  /// Test seam: what the 3 s recovery tick does with the local mic state.
  @visibleForTesting
  void debugSyncLocalMicBackstop(bool localMicOn) => _mic.syncLocalMicBackstop(localMicOn);


  // --- App lifecycle (auto-leave on app kill) -------------------------------


  Future<void> sendChatMessage(String text) async {
    await chatController.sendMessage(text);
  }

  Future<void> sendRoomMessage(Map<String, dynamic> data) async {
    await _roomManager.sendData(data);
  }

  Future<void> sendTargetedMessage(
    Map<String, dynamic> data,
    List<String> identities,
  ) async {
    await _roomManager.sendData(data, destinationIdentities: identities);
  }


  Stream<Map<String, dynamic>> get dataStream => _roomManager.dataStream;

  /// Cached identity→role map for the default seat grid's badges; changes only when participants or roles do.
  ValueNotifier<Map<String, String>> get participantRolesNotifier => _roster.rolesNotifier;

  void refreshParticipants() => _roster.refresh();

  /// The room's participants. Served from the index — a read costs nothing unless something changed.
  List<UTDParticipant> get participants => _roster.participants;

  /// Gets the participant's role, as the engine told it (the `_role_change` messages and the by-role lists), and `audience`, the default, for
  /// somebody in the room it said nothing about. Never from the participant's own metadata (he can write it).
  String? getParticipantRole(String identity) => _roster.roleOf(identity);

  /// Gets the local participant's role.
  String? get localRole {
    final identity = _roomManager.localIdentity;
    if (identity == null) return null;
    return getParticipantRole(identity);
  }

  /// The local participant's identity, or `null` before connect. Convenience for
  /// the built-in default UI (seat sheet, controls bar, member list), which
  /// references the local identity repeatedly.
  String? get localIdentity => _roomManager.localIdentity;

  /// Test seam: the list starts listening to the room's events, as it does on connect.
  @visibleForTesting
  void debugListenRoster() => _roster.listen();

  /// Test seam: a participant joins the room's list, as if the media engine had reported them.
  @visibleForTesting
  void debugUpsertParticipant(UTDParticipantFacts facts, {String? role}) {
    _roster.registry.upsert(facts);
    // [role] is what the engine said about him (a `_role_change` or the by-role list); his own metadata is never a role
    if (role != null) _roster.registry.applyRoleOverlay(facts.identity, role);
    _roster.emit();
  }

  /// What the room knows about [identity] as slot builders see it, or null when they are not in the room: name, role,
  /// attributes, speaking and mic state, seat.
  UTDMemberData? memberData(String identity) {
    final f = _roster.registry.byIdentity(identity);
    if (f == null) return null;
    final seat = seatController.getSeatIndexByUserId(identity);
    return UTDMemberData(
      id: identity,
      name: f.attributes['name']?.isNotEmpty == true ? f.attributes['name']! : (f.name.isNotEmpty ? f.name : identity),
      role: getParticipantRole(identity),
      attributes: f.attributes,
      isLocal: identity == localIdentity,
      isSpeaking: activeSpeakers.value.contains(identity),
      isMuted: mutedParticipants.value.contains(identity) || !f.isMicEnabled || _roster.registry.isMicMutedByMessage(identity),
      seatIndex: seat >= 0 ? seat : null,
    );
  }

  /// The host-seat fallback (see `UTDAudioRoomConfig.autoSeatHost`): after connecting, a host whose token carried no seat takes [index] when
  /// it is free. A host the engine already seated, or a seat someone else holds or the host locked, sends nothing.
  Future<bool> autoSeatHost(int index) async {
    final me = localIdentity;
    if (me == null) return false;
    return seatController.seatHostIfEmpty(index, me);
  }

  /// The seat index the local user currently occupies, or `-1` if not seated.
  int get localSeatIndex =>
      seatController.getSeatIndexByUserId(localIdentity ?? '');

  /// Whether the local participant is a host or admin.
  bool get isHostOrAdmin {
    final role = localRole;
    return role == 'host' || role == 'admin';
  }

  /// Whether the local user may currently send chat: always when comments are
  /// unlocked, otherwise only host/admin. The composer gates on this.
  bool get canIComment => (!commentsLocked.value || isHostOrAdmin) && !chatBanned.value && !chatMuted.value;

  /// True while the server has banned the LOCAL user from writing (room metadata
  /// `_chat_bans`). Drives the composer; [canIComment] already includes it.
  /// Server-owned, so it is never set optimistically.
  final ValueNotifier<bool> chatBanned = ValueNotifier(false);

  final UTDChatBanList _chatBans = UTDChatBanList();

  /// Whether [identity] is banned from writing, per the room metadata the server alone writes.
  /// Their chat is dropped on receipt, keyed on the transport's sender identity, so a tampered
  /// client that keeps publishing (or forges the id inside the message) is still silent.
  bool isParticipantChatBanned(String identity) => _chatBans.isBanned(identity);

  void _syncLocalChatBan() {
    final local = _roomManager.localIdentity;
    chatBanned.value = local != null && _chatBans.isBanned(local);
  }

  /// True while a host or an admin has muted the LOCAL user in the chat of this room (engine `chat_muted`): he stays in the room and
  /// cannot write. Server-owned like [chatBanned], never set optimistically. [canIComment] includes it; the chat capsule says so.
  @override
  final ValueNotifier<bool> chatMuted = ValueNotifier(false);

  final UTDChatMuteList _chatMutes = UTDChatMuteList();

  /// The members muted in the chat of this room now (what the member menu shows as "Allow comments").
  final ValueNotifier<Set<String>> chatMutedIdentities = ValueNotifier(const {});

  /// `chat_muted: true` of the token answer: the local user is muted before his identity is known to the room.
  bool _tokenChatMuted = false;
  String? _tokenChatMutedRoom;

  /// Whether [identity] is muted in the chat, per the metadata and the frames the server alone sends. Their chat is dropped on receipt, keyed
  /// on the transport's sender identity, so a tampered client that keeps publishing (or forges the id inside the message) is still silent.
  bool isParticipantChatMuted(String identity) => _chatMutes.isMuted(identity);

  void _syncLocalChatMute() {
    final local = _roomManager.localIdentity;
    chatMuted.value = _tokenChatMuted || (local != null && _chatMutes.isMuted(local));
    chatMutedIdentities.value = Set.unmodifiable(_chatMutes.ids);
  }

  /// A new session starts with nobody muted; the room's own list is read at initSeats.
  @override
  void resetChatMute(String? roomName) {
    _chatMutes.apply(null);
    // The token answer of THIS room (asked just before this connect) said he is muted: that survives the reset; a flag of another room does not.
    if (!_sameRoom(_tokenChatMutedRoom, roomName)) _tokenChatMuted = false;
    _syncLocalChatMute();
  }

  static bool _sameRoom(String? a, String? b) =>
      a != null && b != null && (a == b || a.endsWith('_$b') || b.endsWith('_$a'));

  /// `chat_muted` of a token answer (see [UTDTokenResponse.chatMuted]).
  @override
  void noteTokenChatMuted(bool muted, String? roomName) {
    _tokenChatMuted = muted;
    _tokenChatMutedRoom = muted ? roomName : null;
    if (muted) _syncLocalChatMute();
  }

  /// Host or admin: mute ([muted] true) or allow ([muted] false) the comments of [targetIdentity]; he stays in the room. Goes through the engine
  /// (`POST /rooms/:room/chat-mutes`), which tells the whole room; the state changes when that frame arrives, not here. True on success.
  Future<bool> setParticipantChatMuted(String targetIdentity, bool muted) async {
    final api = _apis.chatMuteApi;
    final room = _speakerRoomId;
    if (api == null || room == null) return false;
    try {
      await api.setMuted(roomName: room, identity: targetIdentity, muted: muted);
      return true;
    } catch (e) {
      utdLog(() => '[UTDRoomController] setParticipantChatMuted error: $e');
      return false;
    }
  }

  /// Host or admin: remove [targetIdentity] from the room (`DELETE /rooms/:room/participants/:identity`); he can come back (a ban cannot).
  Future<bool> kickParticipant(String targetIdentity) async {
    final client = _apis.apiClient;
    final room = _speakerRoomId;
    if (client == null || room == null) return false;
    try {
      await client.delete('/api/v1/rooms/${Uri.encodeComponent(room)}/participants/${Uri.encodeComponent(targetIdentity)}');
      return true;
    } catch (e) {
      utdLog(() => '[UTDRoomController] kickParticipant error: $e');
      return false;
    }
  }

  /// Connects the chat gates to what feeds them: comment lock and the writing-ban list, both read from
  /// the room metadata on join and on every change (and the lock also from its live broadcast), and the
  /// send / receive gates of the chat controller. One place, called when a session connects, so a test
  /// can walk the whole path (room metadata -> seats -> this controller -> chat) without a live SFU.
  @visibleForTesting
  void wireChatGates() {
    // Comment lock: enforce the chat gate, and track the lock state from both
    // the live `_chat_lock` broadcast and the `chat_locked` room metadata
    // (covers a late joiner / a missed event). Neither path announces in chat.
    chatController.canSendChat = () => canIComment;
    // A writing ban: the room's `_chat_bans` list naming this user, or the engine having taken canPublishData away.
    chatController.dataBlocked = () => dataSendBlocked;
    // The comment lock judges the proved identity when there is one (roles are keyed by identity) and the
    // id in the message when there is not, as it always did. An app that sets canReceiveChatFrom itself
    // replaces this gate, as it always could; the ban below is not replaceable.
    chatController.commentLockGate = (identity, userId) =>
        !commentsLocked.value || _isPrivileged(identity ?? userId);
    chatController.banGate = (identity) => !_chatBans.isBanned(identity) && !_chatMutes.isMuted(identity);
    seatController.onChatMuteMetadata = (ids) {
      // A list from the engine is the authority: it replaces what the token answer said (a flag that outlived its mute would keep him silent).
      if (ids is List) _tokenChatMuted = false;
      _chatMutes.apply(ids);
      _syncLocalChatMute();
    };
    // The frame the server sends the whole room the moment a mute changes (a reserved `_` frame: a participant cannot forge it).
    seatController.onChatMuteFrame = (data) {
      final id = data['identity'];
      final muted = data['muted'];
      if (id is! String || muted is! bool) return;
      _chatMutes.set(id, muted);
      if (id == _roomManager.localIdentity && !muted) _tokenChatMuted = false;
      _syncLocalChatMute();
    };
    seatController.onChatLockEvent = _handleChatLockChange;
    seatController.onChatLockMetadata = _handleChatLockChange;
    seatController.onChatBanMetadata = (ids) {
      _chatBans.apply(ids);
      _syncLocalChatBan();
    };
  }
  /// Whether [identity]'s role is privileged (host or admin) — host/admin chat
  /// is still rendered while comments are locked.
  bool _isPrivileged(String identity) {
    final role = getParticipantRole(identity);
    return role == 'host' || role == 'admin';
  }

  /// identity → role, for the seat grid's badges. as the engine told it.
  Map<String, String> get participantRoles => _roster.roles;

  /// All moderators currently IN the room — the host first, then admins, each carrying the attributes the app
  /// published for them. Refresh on [roleChangeStream] / [participantsStream] events.
  List<UTDRoomAdmin> get roomAdmins => _roster.admins;

  /// Pure core of [roomAdmins]: filters [all] down to host/admin using [roles], host first, then admins by name.
  @visibleForTesting
  static List<UTDRoomAdmin> adminsFrom(List<UTDParticipant> all, Map<String, String> roles,
          {bool includeHost = true}) =>
      UTDRoster.adminsFrom(all, roles, includeHost: includeHost);

  /// Gets the user back into the room now and reports whether it did: true at once when connected, otherwise it joins the
  /// SDK's recovery (kicking it so it does not sit out its wait) or starts one. False when the SDK gave up, the user left,
  /// or the kit has no way to mint a token (no token was asked for yet). [maxAttempts] is
  /// ignored: the attempts follow the SDK's published table.
  Future<bool> rejoin({int? maxAttempts}) {
    // A precondition, not a failure to retry: with no token source the kit would be dialing an address it cannot get.
    if (!_tokenSource.canMint) {
      utdLog(() => '[UTDRoomController] nothing to rejoin with: no token was asked for yet.');
      return Future.value(false);
    }
    return _roomManager.rejoinNow();
  }

  /// Test seam: a virtual clock and sleep for the recovery loop.
  @visibleForTesting
  void debugRecoveryClock(DateTime Function() now, Future<void> Function(Duration) wait) =>
      // ignore: invalid_use_of_visible_for_testing_member
      _roomManager.debugClock(now, wait);

  /// The reconnection table used when the session drops: waits of 4, 10, 20, 40 s, then 60 s (each x0.5 to x1.5), a fresh
  /// token every attempt, and the end of the room after `giveUpAfter` (20 minutes). Replace it before [connect] to change the
  /// waits, the jitter or the give-up; `UTDReconnectSchedule.disabled` turns recovery off. A change applies to the next
  /// recovery, not to one already running.
  sdk.UTDReconnectSchedule get reconnectSchedule => _roomManager.reconnectSchedule;
  set reconnectSchedule(sdk.UTDReconnectSchedule v) => _roomManager.reconnectSchedule = v;

  /// True while a re-establish is running.
  bool get isRejoining => _roomManager.isRejoining;

  /// Test seam: puts the controller in the state a server-side removal (ban, signed in on another device) leaves it
  /// in, so the "do not bring a removed user back" rule can be asserted without a live engine.
  @visibleForTesting
  void debugMarkRemovedByServer() {
    _banHandled = true;
    _roomManager.stopRecovery();
  }


  // ---------------------------------------------------------------------------
  // Speaker Request helpers (convenience wrappers around speakerApi)
  // ---------------------------------------------------------------------------

  /// The room ID used for speaker API calls.
  /// Prefers [seatController.roomId] (set via connect roomName param),
  /// falls back to the RTC room name.
  String? get _speakerRoomId => seatController.roomId ?? _roomManager.room?.name;

  /// The speaker flow, bans, roles and chat lock run in [UTDHostActions] (the wire in the SDK's `UTDRoomOps`).
  late final UTDHostActions _host = UTDHostActions(
    apiClient: () => _apis.apiClient,
    roomId: () => _speakerRoomId,
    localIdentity: () => _roomManager.localParticipant?.identity,
    seats: () => seatController,
    applyRoleOverlay: (identity, role) => _roster.registry.applyRoleOverlay(identity, role),
    invitationTimeout: () => invitationTimeout,
  );

  /// Request to speak (audience in request mode).
  Future<Map<String, dynamic>?> requestToSpeak() => _host.requestToSpeak();

  /// Cancel speaker request.
  Future<bool> cancelSpeakerRequest() => _host.cancelSpeakerRequest();

  /// Approve a speaker request (host/admin).
  Future<Map<String, dynamic>?> approveSpeakerRequest(int requestId) =>
      _host.approveSpeakerRequest(requestId);

  /// Reject a speaker request (host/admin).
  Future<bool> rejectSpeakerRequest(int requestId) => _host.rejectSpeakerRequest(requestId);

  /// Invite a user to speak (host/admin).
  ///
  /// [seatIndex] — optional target seat index. If provided, the invited user
  /// will be seated on this specific seat when they accept.
  Future<Map<String, dynamic>?> inviteToSpeak(String targetIdentity, {int? seatIndex, Duration? expiresIn}) =>
      _host.inviteToSpeak(targetIdentity, seatIndex: seatIndex, expiresIn: expiresIn);

  /// How long an invitation this room sends stays acceptable. Set it once (the
  /// widget applies `UTDRoomConfig.invitationTimeout`) and every invite uses
  /// it; pass `expiresIn` to [inviteToSpeak] to override a single invite.
  ///
  /// `null` = no expiry — an ignored invitation stays open indefinitely, which
  /// is the behaviour every kit before 3.3.0 had.
  Duration? invitationTimeout;

  /// Accept a speaker invitation.
  Future<Map<String, dynamic>?> acceptInvitation(int invitationId) =>
      _host.acceptInvitation(invitationId);

  // ---------------------------------------------------------------------------
  // Ban helpers (the wire lives in the SDK's UTDRoomOps)
  // ---------------------------------------------------------------------------

  /// Ban a user. Room-scoped by default; pass [global] `true` for a project-wide
  /// ban. [durationSeconds] null => permanent. Returns `true` on success.
  Future<bool> banUser(String identity, {String? reason, int? durationSeconds, bool global = false}) =>
      _host.banUser(identity, reason: reason, durationSeconds: durationSeconds, global: global);

  /// Remove a ban. Pass [global] `true` to lift a project-wide ban (sends no
  /// `room_name`). For a room-scoped ban, pass the ban's own [roomName] (the
  /// bans list is account-wide, so it may belong to a different room than the
  /// current one); when omitted it defaults to the current room. Returns `true`
  /// on success.
  Future<bool> unbanUser(String identity, {bool global = false, String? roomName}) =>
      _host.unbanUser(identity, global: global, roomName: roomName);

  /// List the project's active bans (paginated). Returns `null` on error.
  Future<UTDBanListPage?> listBans({int page = 1, int perPage = 20}) => _host.listBans(page: page, perPage: perPage);

  // ---------------------------------------------------------------------------
  // Role helpers
  // ---------------------------------------------------------------------------

  /// Locks every lockable seat (host/admin): occupied seats keep their
  /// speakers, already-locked seats are untouched, the reserved host seat is
  /// never locked — one atomic server write, one broadcast. Returns the
  /// number of seats locked, or `null` on failure.
  Future<int?> lockAllSeats() {
    final id = localIdentity;
    if (id == null) return Future.value(null);
    return seatController.lockAllSeats(identity: id);
  }

  /// Unlocks every locked seat (host/admin); open seats are untouched.
  /// Returns the number of seats unlocked, or `null` on failure.
  Future<int?> unlockAllSeats() {
    final id = localIdentity;
    if (id == null) return Future.value(null);
    return seatController.unlockAllSeats(identity: id);
  }

  /// Changes [targetIdentity]'s [role]. Owner-only (the server enforces this and
  /// returns `403` for anyone else — gate the UI to the owner too).
  ///
  /// The actor is the local participant and the room is the current room.
  /// Returns the result on success; **throws** on REST error so the caller can
  /// map `403/404/409/422` to a user-facing message.
  Future<UTDRoleChangeResult> changeRole({required String targetIdentity, required String role}) =>
      _host.changeRole(targetIdentity: targetIdentity, role: role);

  /// Lists participants holding [role] (paginated). Returns `null` on error.
  Future<UTDRoleListPage?> listByRole(String role, {int page = 1, int perPage = 20}) =>
      _host.listByRole(role, page: page, perPage: perPage);

  // ---------------------------------------------------------------------------
  // Comment lock helpers (rate guard and wire live in the SDK's UTDRoomOps)
  // ---------------------------------------------------------------------------

  /// Lock room chat so only host/admin can send (host/admin-only action).
  /// Returns `true` on success. State is NOT flipped optimistically — the
  /// server's `_chat_lock` broadcast + `chat_locked` metadata update
  /// [commentsLocked] on every device (including this one).
  Future<bool> lockComments() => setCommentsLocked(true);

  /// Unlock room chat for everyone (host/admin-only action). See [lockComments].
  Future<bool> unlockComments() => setCommentsLocked(false);

  /// Lock ([locked] true) or unlock room chat. Host/admin-only; the server
  /// returns `403` for anyone else, so gate the UI to host/admin too. Returns
  /// `true` on success, `false` on any error or when the rate guard dropped the call (never faster than one a
  /// second; see [allowCommentLockCall]).
  Future<bool> setCommentsLocked(bool locked) => _host.setCommentsLocked(locked);

  /// Whether a comment-lock call made at [now] may leave the device (the floor on the RATE, never a no-op on the
  /// VALUE: a host pressing "unlock" on a room that really is locked must always be able to).
  @visibleForTesting
  bool allowCommentLockCall(DateTime now) => _host.ops.allowCommentLockCall(now);

  @visibleForTesting
  static const int commentLockLoopThreshold = sdk.UTDRoomOps.commentLockLoopThreshold;

  /// Calls dropped since the last one the server accepted.
  @visibleForTesting
  int get commentLockSuppressed => _host.ops.commentLockSuppressed;



  /// The native leave on task removal. When the user swipes the app away the system kills the process about 150 ms after the Flutter
  /// engine is destroyed, so nothing in Dart can leave the room in time. The room's foreground service is the one part still alive: it
  /// holds `POST {engine}/api/v1/rooms/{room}/leave` with the user's bearer and sends it when the task is removed, staying up for at most
  /// 3 seconds; the engine then drops the user (seat and picture) at once instead of after the media server's timeout of about 20
  /// seconds. The kit owns its token flow, so it sets the request itself, with the NEWEST bearer (every mint, renewal and redial), and
  /// clears it when the user leaves. Android only; it needs the foreground service ([UTDAudioRoomConfig.foregroundService]).
  void _armLeave() {
    final room = seatController.roomId;
    final bearer = _apis.lastUserToken;
    final base = _apis.apiClient?.baseUrl;
    if (room == null || room.isEmpty || bearer == null || bearer.isEmpty || base == null || base.isEmpty) return;
    session.foreground.setLeaveRequest(
      url: '${base.replaceAll(RegExp(r'/+$'), '')}/api/v1/rooms/${Uri.encodeComponent(room)}/leave',
      bearer: bearer,
    );
  }

  void _clearLeave() => session.foreground.clearLeaveRequest();

  /// The room id of the seat API is known only after the first token; arm again when the connection comes up.
  void _armLeaveOnConnected() {
    if (_roomManager.connectionState.value == UTDConnectionState.connected) _armLeave();
  }

  void dispose() {
    _roomManager.connectionState.removeListener(_mic.reconcileAdminMuteAfterReconnect);
    _roomManager.connectionState.removeListener(_armLeaveOnConnected);
    _clearLeave();
    _mutedMic.dispose();
    music.dispose();
    _forceExitSub?.cancel();
    _tokenRefresher?.dispose();
    _tokenRefresher = null;
    if (_disposed) return;
    _disposed = true;
    _unregisterLifecycleWatcher();
    pip.isInPip.removeListener(_onPipChangedForBackgroundVideo);
    if (_activeController == this) _activeController = null;
    utdLog(() => 
      '🚪 [EXIT] UTDRoomController.dispose() — releasing all resources...',
    );

    _quality.stop();
    _mic.stop();
    _mic.detachSeats();
    _wiring.cancelActiveSpeakers();
    _roleChangeController.close();
    onRoleChanged = null;
    _roster.dispose();
    if (_modeIdSyncListener != null) {
      seatController.modeId.removeListener(_modeIdSyncListener!);
      _modeIdSyncListener = null;
    }
    pip.dispose();
    activeSpeakers.dispose();
    mutedParticipants.dispose();
    commentsLocked.dispose();
    chatBanned.dispose();
    chatMuted.dispose();
    chatMutedIdentities.dispose();
    currentMode.dispose();
    seatController.dispose();
    mediaController.dispose();
    chatController.dispose();
    _roomManager.dispose();
    _apis.dispose();
    _quality.api = null;
    onBanned = null;
    utdLog(() => 
      '🚪 [EXIT] UTDRoomController.dispose() — done, all resources released',
    );
  }
}

/// Minimal [WidgetsBindingObserver] that forwards every lifecycle transition
/// to the controller (`detached` → leave-seat/disconnect; `paused`/`resumed` →
/// background video gating). Owned by [UTDRoomController] so lifecycle
/// observation survives a room minimize (where the room widget — and its own
/// observers — are disposed, but the controller lives on for the floating
/// overlay).
class _UTDAppLifecycleWatcher with WidgetsBindingObserver {
  _UTDAppLifecycleWatcher(this.onStateChanged);

  final void Function(AppLifecycleState state) onStateChanged;

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    onStateChanged(state);
  }
}

/// The join options of the last [UTDRoomController.connect], so a
/// re-established session lands in the same room with the same setup.
class _UTDJoinRequest {
  const _UTDJoinRequest({
    required this.roomName,
    required this.seatCount,
    required this.enableMicOnJoin,
    required this.useSpeaker,
    required this.userAttributes,
  });

  final String? roomName;
  final int seatCount;
  final bool enableMicOnJoin;
  final bool useSpeaker;
  final Map<String, String> userAttributes;
}

import 'dart:async';
import 'dart:io' show Platform;

import 'package:dio/dio.dart' show Dio, DioException;
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:utd_media_client/utd_media_client.dart';

import '../api/utd_api_client.dart';
import '../api/token_api.dart';
import '../api/stage_api.dart';
import '../api/ban_api.dart';
import '../api/role_api.dart';
import '../api/participant_api.dart';
import '../api/pk_api.dart';
import '../api/quality_api.dart';
import '../core/attribute_keys.dart';
import '../core/audio_mode.dart';
import '../core/chat_ban.dart';
import '../core/connection_prewarm.dart';
import '../core/constants.dart';
import '../core/quality_reporter.dart';
import '../core/reconnect_policy.dart';
import '../core/room_manager.dart';
import '../core/session_resume.dart';
import '../core/token_refresh.dart';
import '../core/device_id.dart';
import '../minimizing/minimize_controller.dart';
import '../minimizing/pip_controller.dart';
import '../models/participant_model.dart';
import '../core/participant_registry.dart';
import '../core/role_seeder.dart';
import '../models/seat_model.dart';
import '../models/video_quality.dart';
import 'chat_controller.dart';
import 'media_controller.dart';
import 'pk_controller.dart';
import 'seat_controller.dart';
import '../core/device_identity.dart';
import '../models/pk_battle_model.dart';
import '../core/log.dart';

class UTDRoomController {
  static UTDRoomController? _activeController;

  /// The currently active room controller, if any.
  static UTDRoomController? get activeController => _activeController;

  /// Whether any room is currently active.
  static bool get hasActiveRoom => _activeController?.isConnected == true;

  final UTDRoomManager roomManager = UTDRoomManager();
  late final UTDSeatController seatController;
  late final UTDMediaController mediaController;
  late final UTDChatController chatController;
  late final UTDMinimizeController minimize;

  /// Android OS-level Picture-in-Picture controller. Active only while in-room
  /// and only when [UTDMinimizeConfig.enableOSPip] is set; no-op on iOS /
  /// Android < 31, where the in-app minimize overlay remains the fallback.
  late final UTDPipController pip;

  /// Identity of the room owner (host), set on [connect]. Used to detect when
  /// the host leaves so every other client can end the live (show the
  /// "live ended" dialog + leave). Null until [connect] is called with it.
  String? hostIdentity;

  /// The ENGINE room name (raw, e.g. "16"), set on [connect]. The SFU reports
  /// the PREFIXED name (`p<appId>_<room>`) via `roomManager.room.name`, but the
  /// engine's REST surfaces (stage, PK) store and look up the RAW name —
  /// sending the prefixed one 404s. Null when [connect] was called without
  /// `roomName` (callers then fall back to stripping the prefix).
  String? engineRoomName;

  /// Whether THIS device is the host (room owner).
  bool get isLocalHost =>
      hostIdentity != null && hostIdentity == localIdentity;

  /// In-room ops client (`/api/v1/rooms/...`) — targets [UTDApiClient.defaultEngineBaseUrl].
  /// Stage, roles, bans and participant ops all ride this client.
  UTDApiClient? _engineClient;
  UTDStageApi? _stageApi;
  UTDBanApi? _banApi;
  UTDRoleApi? _roleApi;
  UTDParticipantApi? _participantApi;
  UTDPkApi? _pkApi;

  /// PK battles controller — invite/answer/end + the SFU-native cross-room
  /// dual-publish + live battle state for the prebuilt PK UI. Built in [initApi],
  /// started on [connect], stopped on [leave], disposed in [dispose]. Null before
  /// [initApi]. Bind the PK UI to [UTDPkController.battle] / `.incomingInvite`.
  UTDPkController? pkController;

  /// Last per-user bearer minted by the token flow (from your server's token). Persisted (not just
  /// pushed onto the live Dio headers) so it can be re-applied after [initApi] rebuilds the API
  /// clients — e.g. on the restore-from-minimize reuse path, which re-inits without re-minting a
  /// token.
  String? _lastUserToken;

  /// Where this controller's tokens come from: YOUR server (see [UTDTokenProvider]). Required at construction: without one the kit could
  /// not join, redial or renew anything. Asked for the first token, for every redial after a drop and for every renewal of the user
  /// token. Replacing it (the widget sets its own) takes effect on the next request.
  UTDTokenProvider tokenProvider;

  /// Renews the user token: once per expiry refusal, and ahead of time at 80%
  /// of its life.
  UTDTokenRefresher? _tokenRefresher;

  /// The arguments of the last [requestToken] call, replayed when the kit has
  /// to ask for a token on its own.
  UTDTokenRequest? _lastTokenRequest;

  /// The join options of the last [connect], so a re-established session lands
  /// in the same room with the same setup.
  _UTDJoinRequest? _lastJoin;

  /// The room this controller is currently joined to, as the APP names it. The
  /// engine prefixes the RTC room name, so a resume decision compares against
  /// this rather than against the RTC session's own name.
  String? _joinedRoomName;

  /// Posts the periodic quality snapshot to the engine.
  UTDQualityApi? _qualityApi;
  UTDQualityReporter? _qualityReporter;
  bool _warnedQualityNoToken = false;

  /// Test seam: replaces the dial [rejoin] performs, so the address the kit
  /// re-establishes on can be asserted without an SFU. Production leaves this
  /// null and [rejoin] calls [connect].
  @visibleForTesting
  Future<void> Function(String url, String token, String? roomName)?
      debugRejoinDialer;

  /// Schedule used when the kit re-establishes a session by itself.
  UTDReconnectPolicy rejoinPolicy = const UTDReconnectPolicy(
    initialDelay: UTDConstants.reconnectInitialDelay,
    maxDelay: UTDConstants.reconnectMaxDelay,
    jitterFraction: UTDConstants.reconnectJitterFraction,
  );

  /// Whether the kit re-establishes a dropped session by itself. Default true.
  ///
  /// The kit used to report the drop and stop there, which left every host app
  /// writing the same retry loop - and writing it the only way an app can, with
  /// no view of the TURN quota it is spending. Turn this off only if your app
  /// genuinely owns recovery; [rejoin] stays available either way. Clearing it
  /// mid-recovery also stops an attempt already running.
  bool autoRejoinEnabled = true;

  /// How many attempts the automatic re-establish makes before giving up and
  /// calling [onRejoinFailed].
  int autoRejoinMaxAttempts = 10;

  /// Fired when the kit has stopped trying to get the user back into the room:
  /// [autoRejoinMaxAttempts] attempts failed, or there was no way to mint a
  /// token. This is the app's cue to show an error and leave the room - the
  /// kit will not try again on its own until the next [connect].
  ///
  /// Not fired when the app itself ended the session ([leave]), when the user
  /// was banned or signed in elsewhere, or when the controller was disposed.
  void Function()? onRejoinFailed;

  /// The re-establish currently running, so two of them can never race: a
  /// second caller (or a second disconnect event) joins the attempt already in
  /// flight instead of opening a competing session.
  Future<bool>? _rejoinInFlight;

  /// Set when recovery must stop for good: the app left, the user was removed,
  /// or the controller was disposed.
  bool _rejoinStopped = false;

  VoidCallback? _autoRejoinListener;

  /// Access the stage API for direct stage operations.
  UTDStageApi? get stageApi => _stageApi;

  /// Access the ban API for ban/unban/list operations.
  UTDBanApi? get banApi => _banApi;

  /// Access the role API for change-role / list-by-role operations.
  UTDRoleApi? get roleApi => _roleApi;
  StreamSubscription<Participant>? _participantJoinedSub;
  StreamSubscription<Participant>? _participantLeftSub;
  StreamSubscription<Participant>? _participantAttributesChangedSub;
  StreamSubscription<Participant>? _participantMetadataChangedSub;
  StreamSubscription<List<Participant>>? _activeSpeakersSub;

  /// Set of user IDs currently speaking. Updated instantly from the media engine's
  /// [ActiveSpeakersChangedEvent] (see [_activeSpeakersSub]) — event-driven
  /// only; the mute/camera backstop poll does not write it. Drives the
  /// speaking border on camera tiles and the wave rings on camera-off avatars.
  final ValueNotifier<Set<String>> activeSpeakers = ValueNotifier({});

  /// Set of user IDs whose mic is disabled — polled from the media engine participants.
  final ValueNotifier<Set<String>> mutedParticipants = ValueNotifier({});

  /// Set of user IDs whose CAMERA is currently published+unmuted — polled from
  /// the media engine participants alongside the speaking/mute poll. Drives the live tile
  /// grid's camera-on/off rendering for participants we already have a track for.
  final ValueNotifier<Set<String>> cameraOnParticipants = ValueNotifier({});

  Timer? _speakingPollTimer;
  StreamSubscription<RemoteParticipant>? _remoteTrackStateSub;

  final StreamController<List<UTDParticipant>> _participantsController =
      StreamController<List<UTDParticipant>>.broadcast();

  /// Stream of all room participants — emits on join/leave.
  Stream<List<UTDParticipant>> get participantsStream =>
      _participantsController.stream;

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

  /// Fired for every `_role_change` (self or others). The affected user is
  /// [UTDRoleChangeEvent.identity] — the media engine event sender is null.
  void Function(UTDRoleChangeEvent event)? onRoleChanged;

  /// Fired when the room stays disconnected past the reconnection handler's
  /// force-exit threshold (>60s). The app should tear down the room and
  /// navigate away. Wired from [seatController] in [connect].
  void Function()? onForceExit;

  /// Applies an incoming role change to the cache and notifies listeners.
  void _handleRoleChange(UTDRoleChangeEvent event) {
    if (event.identity.isEmpty) return;
    _registry.applyRoleOverlay(event.identity, event.role);
    if (!_roleChangeController.isClosed) {
      _roleChangeController.add(event);
    }
    onRoleChanged?.call(event);
    // Refresh participant-derived UI (seat badges) so the new role shows.
    refreshParticipants();
  }

  /// [tokenProvider] is required: the room's tokens come from YOUR server and from nowhere else (see [UTDTokenProvider]).
  UTDRoomController({required this.tokenProvider}) {
    // Watch the session for drops. A session that ends without the app asking
    // is the case this exists for; leave()/ban/dispose set _rejoinStopped, and
    // a controller that never joined has no token source to mint from, so
    // neither of those reaches the recovery path.
    _autoRejoinListener = _onConnectionStateChangedForRejoin;
    roomManager.connectionState.addListener(_autoRejoinListener!);
    // Media (non-call) audio profile at the EARLIEST kit entry point: the
    // native engine is built once per process by the first thing that touches
    // it, and options passed later are silently dropped — so claim it the
    // moment the app creates a controller (a host's camera preview otherwise
    // races it). Idempotent; connect() still calls it as the safety net.
    UTDAudioMode.enableMediaMode();
    // Start the handset lookup now, unawaited: it is one platform call, and
    // having the answer before the first quality report costs nothing while
    // waiting for it would delay the controller.
    UTDDeviceIdentity.resolve();
    seatController = UTDSeatController(roomManager);
    mediaController = UTDMediaController(roomManager);
    chatController = UTDChatController(roomManager);
    wireChatGates();
    minimize = UTDMinimizeController(this);
    pip = UTDPipController(this);
    seatController.seats.addListener(_onSeatsChangedLocalDemotion);
    // PiP entry can race the paused lifecycle event — restore video the
    // moment PiP is confirmed so the PiP window never shows black video.
    pip.isInPip.addListener(_onPipChangedForBackgroundVideo);
  }

  /// Whether the LOCAL user held a seat on the last seats update — drives the
  /// seated→unseated transition detection below.
  bool _localWasSeated = false;

  /// When the local (non-host) user LOSES their seat — kicked by the host or
  /// the seat freed any other way — stop publishing camera/mic. Nothing else
  /// does this: the engine keeps the publish permission, so without it a
  /// kicked guest kept broadcasting and their controls bar stayed in guest
  /// mode instead of reverting to the audience request-to-speak flow.
  void _onSeatsChangedLocalDemotion() {
    final seated = localSeatIndex >= 0;
    final wasSeated = _localWasSeated;
    _localWasSeated = seated;
    if (!wasSeated || seated || isLocalHost) return;
    utdLog(() => 
        '🏠 [UTDRoomController] local user lost their seat → stopping mic/camera');
    mediaController.setCameraEnabled(false);
    mediaController.setMicrophoneEnabled(false);
  }

  ValueNotifier<UTDConnectionState> get connectionState =>
      roomManager.connectionState;

  bool get isConnected =>
      roomManager.connectionState.value == UTDConnectionState.connected;

  /// App ID for the UTD Stream Engine (e.g. "9325906999").
  String? _appId;

  /// Get the configured App ID.
  String? get appId => _appId;

  /// Initializes the UTD Stream Engine API clients for the in-room operations (stage, roles, bans, participants, PK).
  ///
  /// Must be called before [connect]. [engineBaseUrl] is the in-room host, defaults to [UTDApiClient.defaultEngineBaseUrl]
  /// (`https://engine.udt-stream.com`). [appId] is the App ID (X-App-Id header). Tokens do not come from the engine's hosts: they come
  /// from your server through [tokenProvider], and there is no app key.
  /// [debugHttpClient] is a test seam only: the Dio the API client runs on, so a flow can be exercised without an engine.
  void initApi({
    String engineBaseUrl = UTDApiClient.defaultEngineBaseUrl,
    String? appId,
    @visibleForTesting Dio? debugHttpClient,
  }) {
    _appId = appId;
    // In-room calls authenticate with the per-user bearer your server minted, applied after the first token.
    _engineClient = UTDApiClient(
      baseUrl: engineBaseUrl,
      appId: appId,
      dio: debugHttpClient,
    );
    _stageApi = UTDStageApi(_engineClient!);
    _banApi = UTDBanApi(_engineClient!);
    _roleApi = UTDRoleApi(_engineClient!);
    _participantApi = UTDParticipantApi(_engineClient!);
    // PK battles ride the engine (in-room) client on the per-user bearer, same as
    // stage/ban/role. The controller INSTANCE is kept across re-inits so a live
    // battle's dual-publish survives (restore-from-minimize), but it must be
    // re-pointed at the fresh client: initApi can run more than once (widget
    // defaults first, then the app's real hosts in onControllerReady) and a
    // stale client would send every PK call to the wrong host.
    _pkApi = UTDPkApi(_engineClient!);
    _qualityApi = UTDQualityApi(_engineClient!);
    // Recover from an expired user token on the in-room client: renew once,
    // replay the refused call. Installed on the in-room client ONLY - the token
    // client is where a renewal is minted, and letting a mint retry itself
    // would be a loop rather than a recovery.
    _tokenRefresher ??= UTDTokenRefresher(
      mint: _mintFreshToken,
      onToken: adoptTokenResponse,
      isRetryable: _isRenewalWorthRetrying,
    );
    _engineClient!.setTokenExpiryHandler(_renewUserToken);
    if (pkController == null) {
      pkController = UTDPkController(this, _pkApi!);
    } else {
      pkController!.updateApi(_pkApi!);
    }
    // Re-apply the per-user bearer to the freshly built clients so secure-mode credentials
    // survive a re-init. The reuse path (restore-from-minimize) calls initApi() again without
    // re-minting a token; without this the new clients would carry neither secret nor bearer and
    // every in-room/moderation call would go out unauthenticated.
    if (_lastUserToken != null) {
      _applyUserToken(_lastUserToken!);
    }
    utdLog(() => '[UTDRoomController] API initialized: engine=$engineBaseUrl'
        '${appId != null ? ', appId: $appId' : ''}');
  }

  /// Apply the per-user bearer returned by the token flow to every in-room API client, so
  /// seat/speaker/ban/role/participant calls authenticate as the verified user (secure mode).
  void _applyUserToken(String userToken) {
    if (userToken.isEmpty) return;
    _lastUserToken = userToken;
    _engineClient?.updateToken(userToken);
    if (_fgRunning) _armForegroundLeave();
  }

  /// Sets the factory used to build a video-effects (beauty/filter) processor for
  /// each local camera capture. Propagates to BOTH capture paths:
  /// - the host self-preview ([UTDMediaController.startPreview]), and
  /// - the SDK's default camera options ([UTDRoomManager] → reconnect /
  ///   autoHostCamera / guest go-live / `setCameraEnabled`).
  ///
  /// Call BEFORE [connect] so the very first capture carries the processor.
  /// `null` (default) disables effects. The processor type is from utd_media_client
  /// so no dependency on an effects package is required. The kit passes the
  /// trusted, server-signed `entitled` flag (from the join token's `videoEffects`
  /// claim) into the factory — forward it so effects run only when activated+paid:
  /// `(entitled) => VideoEffectsProcessor.create(entitled: entitled)`.
  void setVideoProcessorFactory(
    TrackProcessor<VideoProcessorOptions> Function(bool entitled)? factory,
  ) {
    roomManager.videoProcessorFactory = factory;
    mediaController.videoProcessorFactory = factory;
  }

  /// Trusted Video Effects entitlement for this session, decoded from the join
  /// token's signed `videoEffects` claim (valid after [connect]). `true` until a
  /// token resolves to "not entitled". Bind UI to surface an "activate to unlock"
  /// hint; the processor enforces passthrough regardless.
  bool get videoEffectsEntitled => roomManager.videoEffectsEntitled;

  /// Sets the video publish quality (capture resolution + publish bitrate/
  /// framerate) for local camera tracks — the host preview → Go Live path,
  /// guest go-live, `setCameraEnabled`, and reconnect re-publish.
  ///
  /// Call BEFORE [connect]: the quality is baked into the media engine RoomOptions
  /// when the Room is constructed, so changing it on an open room has no
  /// effect. Apps using [UTDLiveRoom] set it via [UTDLiveRoomConfig.videoQuality]
  /// instead. Default: [UTDVideoQuality.hd] (720p).
  void setVideoQuality(UTDVideoQuality quality) {
    roomManager.videoQuality = quality;
  }

  /// The configured video publish quality (default [UTDVideoQuality.hd]).
  UTDVideoQuality get videoQuality => roomManager.videoQuality;

  /// The ONE call a rooms list needs: call it when the list appears (again on
  /// refresh, it only extends the window). Warms the RTC
  /// edge now and keeps it warm while the list is up; lets go by itself after
  /// 45 s without another call, on [stopWarmingRoomList], or when the app leaves
  /// the foreground. HEAD requests only: no token, no room, no presence.
  /// [rtcUrl] is the edge to warm on a first launch, before any join taught the
  /// kit one.
  static Future<void> warmForRoomList({String? rtcUrl}) =>
      UTDConnectionPrewarm.warmForRoomList(rtcUrl: rtcUrl);

  /// Stops the room-list warm-up now (list closed). Idempotent.
  static void stopWarmingRoomList() => UTDConnectionPrewarm.stopWarming();

  Future<void> connect({
    required String url,
    required String token,
    int seatCount = 9,
    bool enableMicOnJoin = false,
    bool useSpeaker = true,
    Map<String, String> userAttributes = const {},
    String? roomName,
    String? hostIdentity,
  }) async {
    // Coming back to the room we are already in (returning from the
    // background, restoring from minimize) is a RESUME, not a join. Joining
    // again evicts the session we already hold - the engine allows one per
    // identity - and the viewer's stream drops for the length of a fresh
    // establishment. Give the session in hand a bounded chance to come back
    // first; a fresh join is what happens when it does not.
    if (roomName != null) {
      final resumable = utdCanResumeSession(
        currentRoomName: _joinedRoomName ?? roomManager.currentRoomName,
        targetRoomName: roomName,
        state: roomManager.connectionState.value,
      );
      if (resumable) {
        final resumed = await utdAwaitResumed(
          roomManager.connectionState,
          timeout: UTDConstants.sessionResumeTimeout,
        );
        if (resumed) {
          utdLog(() => '[UTDRoomController] resumed the existing session for '
              '$roomName - no re-join, no eviction');
          return;
        }
        utdLog(() => '[UTDRoomController] resume of $roomName did not come '
            'back within ${UTDConstants.sessionResumeTimeout.inSeconds}s - '
            'joining fresh');
      }
    }

    // An app-initiated join re-arms recovery for the new session. A dial that
    // comes FROM recovery must not clear a stop that arrived while it ran.
    if (_rejoinInFlight == null) _rejoinStopped = false;

    _lastJoin = _UTDJoinRequest(
      roomName: roomName,
      enableMicOnJoin: enableMicOnJoin,
      useSpeaker: useSpeaker,
      userAttributes: userAttributes,
    );

    this.hostIdentity = hostIdentity;
    // The ENGINE room name (raw, e.g. "16") — distinct from the SFU's prefixed
    // name ("p<appId>_16") that roomManager.room.name reports after connect.
    // Every engine REST surface (stage, PK) must use THIS name; sending the
    // prefixed one 404s (rooms.room_name stores the raw name).
    engineRoomName = roomName;
    // A new session starts with nobody banned from writing; the room's own list is read at initSeats.
    _chatBans.apply(null);
    chatBanned.value = false;
    await _cleanupPreviousRoom();

    // Same-instance reconnect (admin token re-issue fallback, room switch on
    // one controller): _cleanupPreviousRoom only handles a DIFFERENT previous
    // controller, so explicitly tear down our own still-live the media engine session
    // before dialing the new one — otherwise the old Room is orphaned while
    // connected and keeps playing room audio/video after exit.
    if (roomManager.room != null) {
      await roomManager.disconnect();
    }

    // Re-entrancy guard: if connect() is called again on this same instance
    // without an intervening leave(), cancel the previous participant
    // subscriptions first, otherwise they leak and every participant event
    // fires twice.
    _participantJoinedSub?.cancel();
    _participantLeftSub?.cancel();
    _participantAttributesChangedSub?.cancel();
    _participantMetadataChangedSub?.cancel();
    _participantJoinedSub = null;
    _participantLeftSub = null;
    _participantAttributesChangedSub = null;
    _participantMetadataChangedSub = null;

    _banHandled = false;
    _serviceSuspended = false;
    _liveEndedHandled = false;
    _registry.clear();
    if (url.isNotEmpty) UTDConnectionPrewarm.rememberRtcUrl(url);
    await roomManager.connect(url, token, roomName: roomName);
    _seedRegistry(); // the allowed `_live_ended`, the participants already in the room, and the role seeder (it listens to the claims from here)
    _joinedRoomName = roomName;
    _activeController = this;
    _startQualityReporting(roomName);

    // A targeted stage invitation goes through the ask/answer flow — the kit
    // owns it end to end so every integration gets the handshake, not just the
    // apps that happen to build their own.
    seatController.onStageInvitation = handleIncomingStageInvitation;

    _wireSeatSignals();

    // Route the host's `_live_ended` broadcast to the live-ended funnel so
    // non-host clients end instantly (the host-disconnect detection in
    // [_participantLeftSub] is the guaranteed fallback).
    seatController.onLiveEnded = _emitLiveEnded;

    // Route `_role_change` data messages into the role cache + stream.
    seatController.onRoleChanged =
        (data) => _handleRoleChange(UTDRoleChangeEvent.fromData(data));

    // Surface the reconnection handler's force-exit (>60s disconnect) to the app.
    seatController.onForceExit = () => onForceExit?.call();

    // Configure the stage API with the room name if available.
    if (_stageApi != null && roomName != null) {
      seatController.setStageApi(_stageApi!, roomName);
    } else if (_stageApi != null && roomManager.room?.name != null) {
      seatController.setStageApi(_stageApi!, roomManager.room!.name!);
    }

    seatController.initSeats(seatCount);

    // When the host adds the local (non-host) user to the stage, the engine
    // grants publish → ParticipantPermissionsUpdatedEvent flips canPublish. Go
    // live (mic + camera) reactively; on demotion the seats-change handler stops
    // media. Replaces the old invitation accept/decline handshake.
    // removeListener first so a same-instance reconnect (connect() without leave())
    // doesn't register the listener twice (no-op when not yet added).
    mediaController.canPublish.removeListener(_onCanPublishChanged);
    mediaController.canPublish.addListener(_onCanPublishChanged);

    chatController.startListening();
    // Listen for the media engine mute/unmute events so the controls-bar mic icon
    // reflects host/admin server-side mutes, not just local toggles.
    mediaController.startListening();
    // AFTER startListening: it plants the real publish permission (the notifier starts at true), so a viewer is never taken for a
    // publisher for a moment.
    _watchForeground();

    // Post-connect audio/identity setup. Not required for receiving the
    // stream, so for the non-publishing audience join (the latency-critical
    // 99% case) it runs UNAWAITED off the join critical path. The host path
    // stays awaited to keep the publish-related ordering deterministic.
    Future<void> audioSetup() async {
      try {
        // When the room wants loud output, prefer a connected Bluetooth
        // headset over the phone speaker (privacy). Plain speaker-on ignores
        // Bluetooth. applyBluetoothAudioRouting re-applies the Android audio
        // config with forceHandleAudioRouting:true AFTER the RTC engine's
        // connect (which otherwise disables routing under the media profile)
        // — this is what makes BT actually work.
        if (useSpeaker) {
          await mediaController.applyBluetoothAudioRouting();
        } else {
          await mediaController.setSpeakerOn(false);
        }
        if (enableMicOnJoin) {
          await mediaController.setMicrophoneEnabled(true);
          // Publishing the local mic track is when the engine re-applies its
          // own audio config — re-assert media-mode routing after it.
          if (useSpeaker) {
            await mediaController.applyBluetoothAudioRouting();
          }
        }

        // Cosmetics (avatar, frame, color `cn`, name, …) live in
        // the media engine participant ATTRIBUTES — that is where every reader looks
        // (avatarUrlFor, displayNameFor, the stage/seat/member widgets). We do
        // NOT mirror them into participant METADATA: metadata is server-owned
        // (the engine writes `role`, `_device`, …) and a self-written copy is a
        // client-trust/spoofing vector (a peer faking `role` or a badge in broadcast
        // metadata). See security_edits §3 / M2.
        //
        // NOTE: the media engine gates setAttributes under the SAME metadata-update
        // permission as setMetadata (server token grant `canUpdateOwnMetadata`,
        // surfaced on the client as `ParticipantPermissions.canUpdateMetadata`),
        // so once the backend locks that grant for non-privileged roles this call
        // starts failing (silently, by design — it is already best-effort). At
        // that point the engine must set these attributes server-side; see the
        // coordinated §3 rollout.
        if (userAttributes.isNotEmpty) {
          try {
            await roomManager.localParticipant
              ?.setAttributes(UTDAttributeKeys.forPublish(userAttributes));
          } catch (e) {
            utdLog(() => 
                '[UTDRoomController] setAttributes failed (non-fatal): $e');
          }
        }
      } catch (e) {
        utdLog(() => 
            '[UTDRoomController] post-connect audio setup failed (non-fatal): $e');
      }
    }

    if (enableMicOnJoin || isLocalHost) {
      await audioSetup();
    } else {
      unawaited(audioSetup());
    }

    _participantJoinedSub = roomManager.participantJoinedStream.listen((p) {
      if (_disposed || _participantsController.isClosed) return;
      // Host came back within the disconnect grace window — the live goes on.
      if (hostIdentity != null && p.identity.toString() == hostIdentity) {
        _hostDisconnectGraceTimer?.cancel();
        _hostDisconnectGraceTimer = null;
      }
      _registry.upsert(_factsOf(p));
      seatController.onParticipantJoined(p.identity.toString());
      utdLog(() =>
          '👤 [VISITORS] joined: ${p.identity} — total: ${_registry.length}');
      _scheduleEmit();
    });
    _participantLeftSub = roomManager.participantLeftStream.listen((p) {
      if (_disposed || _participantsController.isClosed) return;
      // Host left → grace window, NOT an instant end. A host whose app was
      // killed (OOM during an animation — incident 2026-06-11) or who hit
      // a network blip reconnects within seconds; ending instantly threw the
      // whole audience out. The explicit `_live_ended` broadcast (the host
      // pressing end) still ends immediately via [seatController.onLiveEnded].
      final left = p.identity.toString();
      if (hostIdentity != null && left == hostIdentity && !isLocalHost) {
        _hostDisconnectGraceTimer ??= Timer(hostDisconnectGrace, () {
          _hostDisconnectGraceTimer = null;
          _emitLiveEnded();
        });
      }
      // The engine also cleans the stage (its participant_left webhook, then a `_stage_update`), but that can be late or lost, so the
      // guest's tile empties here too, at once.
      seatController.onParticipantLeft(left);
      // Drop any role-cache overlay for the departed user so a stale role
      // can't outlive them (the cache otherwise wins over live metadata).
      _registry.remove(left);
      utdLog(() =>
          '👤 [VISITORS] left: ${p.identity} — total: ${_registry.length}');
      _scheduleEmit();
    });
    _participantAttributesChangedSub =
        roomManager.participantAttributesChangedStream.listen((p) {
      if (_disposed || _participantsController.isClosed) return;
      // Avatar / badge / frame updates are the app's most frequent write; the
      // index re-decodes metadata only when the metadata itself changed.
      _registry.upsert(_factsOf(p));
      _scheduleEmit();
    });
    _participantMetadataChangedSub =
        roomManager.participantMetadataChangedStream.listen((p) {
      if (_disposed || _participantsController.isClosed) return;
      // Metadata is only read for a CLAIM of host/admin (a reason to ask the engine); the roles come from the engine's answer. The index
      // is updated in place: re-seeding it here would drop the roles the engine told.
      utdLog(() => '👤 [VISITORS] participantMetadataChanged: ${p.identity}');
      _registry.upsert(_factsOf(p));
      _emitParticipants();
    });
    // Event-driven speaking state: the media engine fires this the instant the SFU's
    // audio-level detection flips someone in/out of "speaking" (camera-off,
    // mic-on speakers included — it is audio-driven, not camera-driven). This
    // is the ONLY writer of [activeSpeakers]; the 2s poll below backstops
    // mute/camera state only.
    _activeSpeakersSub = roomManager.activeSpeakersStream.listen((speakers) {
      if (_disposed) return;
      final speaking = speakers.map((p) => p.identity.toString()).toSet();
      if (!setEquals(activeSpeakers.value, speaking)) {
        activeSpeakers.value = speaking;
      }
    });

    utdLog(() => '👤 [VISITORS] initial participants: ${participants.length}');
    _emitParticipants();

    // Remote mute/unmute lands here the moment it happens; the poll below is
    // only the backstop for an event that never arrived.
    _remoteTrackStateSub?.cancel();
    _remoteTrackStateSub = roomManager.remoteTrackStateStream.listen((_) {
      refreshMuteAndCameraSets();
    });

    // Start the mute/camera backstop poll (activeSpeakers is event-driven).
    _startSpeakingPoll();

    // Observe app lifecycle so a backgrounded viewer stops receiving/decoding
    // remote video (the screen is dark anyway). PiP-safe: see [_onLifecycleChanged].
    _appKillLeft = false;
    _registerLifecycleWatcher();

    // Begin mirroring PK `_pk_*` data messages, then read any in-progress battle
    // so a late-joining audience renders it and a host rejoining mid-battle
    // resumes its cross-room dual-publish. Off the join critical path.
    pkController?.start();
    unawaited(pkController?.refreshFromRoomState() ?? Future<void>.value());
  }

  /// Recomputes who is muted and whose camera is on, from the participants
  /// themselves.
  ///
  /// Called on every remote mute/unmute event AND from the 2-second poll. The
  /// poll used to be the only caller, which made a remote camera going on or
  /// off take up to two seconds to appear — long enough that an integrator
  /// testing on two devices reported it as not appearing at all. The poll stays
  /// as the backstop for a missed event; the event is what makes it feel
  /// instant.
  @visibleForTesting
  void refreshMuteAndCameraSets() {
    if (_disposed) return;
    final local = roomManager.localParticipant;
    final all = <Participant>[if (local != null) local, ...roomManager.remoteParticipants];
    final muted = <String>{};
    final cameraOn = <String>{};
    for (final p in all) {
      if (!p.isMicrophoneEnabled()) muted.add(p.identity.toString());
      if (p.isCameraEnabled()) cameraOn.add(p.identity.toString());
    }
    if (!setEquals(mutedParticipants.value, muted)) {
      mutedParticipants.value = muted;
    }
    if (!setEquals(cameraOnParticipants.value, cameraOn)) {
      cameraOnParticipants.value = cameraOn;
    }
  }

  /// Backstop poll for mute/camera state, every 2s. [activeSpeakers] is
  /// event-driven (see the activeSpeakersStream subscription in [connect])
  /// and deliberately NOT written here — polling it alongside the stream
  /// double-sourced the same notifier and kept the CPU awake 3.3x/second
  /// for state that TrackMuted/Unmuted events already deliver instantly.
  /// The backstop of the poll: the buttons follow what is really published. NOT on the pre-live screen: nothing is published there, the
  /// notifiers hold what Go Live will publish (a host who has not started would otherwise see his microphone and camera "off" again every tick).
  /// The camera is also left alone while the preview track exists (it reads as camera-off to the participant).
  @visibleForTesting
  void syncLocalMediaState({required bool micOn, required bool cameraOn}) {
    if (mediaController.isPreLive.value) return;
    if (mediaController.isMicEnabled.value != micOn) {
      mediaController.isMicEnabled.value = micOn;
    }
    if (!mediaController.isPreviewing.value && mediaController.isCameraEnabled.value != cameraOn) {
      mediaController.isCameraEnabled.value = cameraOn;
    }
  }

  void _startSpeakingPoll() {
    _speakingPollTimer?.cancel();
    _speakingPollTimer = Timer.periodic(
      const Duration(seconds: 2),
      (_) {
        // Guard: bail if the controller was disposed or the room disconnected
        if (_disposed) return;

        final local = roomManager.localParticipant;

        try {
          refreshMuteAndCameraSets();

          // Backstop: keep the controls-bar mic icon (mediaController.isMicEnabled)
          // in sync with the local mic's real state in case a TrackMuted/Unmuted
          // event was missed (e.g. a host mute that landed during reconnect).
          // The event-driven sync in UTDMediaController handles the common case
          // instantly; this just guarantees eventual consistency.
          if (local != null) {
            syncLocalMediaState(micOn: local.isMicrophoneEnabled(), cameraOn: local.isCameraEnabled());
          }
        } catch (e) {
          // Suppress "Participant disposed" errors that occur when participants
          // are cleaned up by the media engine while a poll tick fires. This is a harmless
          // race condition — the timer is cancelled on the next dispose() call.
          if (e.toString().contains('Participant disposed')) {
            utdLog(() => 
                '[UTDRoomController] Suppressed disposed participant access in poll: $e');
          } else {
            rethrow;
          }
        }
      },
    );
  }

  // --- App lifecycle (pause remote video while backgrounded) ----------------

  /// When true (default), a viewer that backgrounds the app stops receiving/
  /// decoding remote video (the screen is dark anyway — decoding it is pure
  /// battery/network waste). Audio is never touched: it keeps playing in the
  /// background by design. Publishing (host/guest camera) is also unaffected.
  /// Set from [UTDLiveRoomConfig.pauseVideoInBackground].
  bool pauseVideoInBackground = true;

  /// When true (NOT the default: it is false until the app turns it on), a real app close ([AppLifecycleState.detached]: Android removes the task, the activity is destroyed)
  /// leaves the room at once instead of waiting for the media server to notice the dead connection (about 20 s): the person's
  /// stage tile and seat go away on every screen. Backgrounding, a phone call, a locked screen, PiP and a weak network are
  /// NOT a close and never trigger it.
  bool leaveSeatOnAppKill = false;

  /// Test seams: they replace what is DONE (the leave frame, the seat release), never the conditions that decide whether it is done.
  @visibleForTesting
  Future<void> Function()? debugAppKillDisconnect;
  @visibleForTesting
  Future<void> Function()? debugAppKillLeaveSeat;

  _UTDAppLifecycleWatcher? _lifecycleWatcher;

  /// True while remote video is disabled because the app is backgrounded.
  bool _videoPausedForBackground = false;

  void _registerLifecycleWatcher() {
    if (_lifecycleWatcher != null) return;
    final watcher = _UTDAppLifecycleWatcher(handleAppLifecycleState);
    _lifecycleWatcher = watcher;
    WidgetsBinding.instance.addObserver(watcher);
  }

  void _unregisterLifecycleWatcher() {
    final watcher = _lifecycleWatcher;
    if (watcher == null) return;
    _lifecycleWatcher = null;
    WidgetsBinding.instance.removeObserver(watcher);
  }

  /// `paused` → disable every remote video track publication, UNLESS the app
  /// is in OS Picture-in-Picture (entering PiP passes through inactive/paused,
  /// and a PiP window keeps showing video — a naive pause would black it out).
  /// `resumed` → re-enable. Audio tracks are never touched.
  @visibleForTesting
  void handleAppLifecycleState(AppLifecycleState state) {
    if (_disposed) return;
    switch (state) {
      case AppLifecycleState.paused:
        if (!pip.isInPip.value) _setRemoteVideoPaused(true);
      case AppLifecycleState.resumed:
        _setRemoteVideoPaused(false);
      case AppLifecycleState.detached:
        _leaveForAppKill();
      default:
        break;
    }
  }

  /// When true (NOT the default: it is false until the app turns it on), the media client's foreground service runs while THIS user publishes (the host, or a guest on the stage)
  /// and stops when he comes off the stage or the connection ends. Android 14+ needs it for the microphone and the camera to keep
  /// working in the background, and it is what lets the kit take the user out of the room at once when the app's task is removed
  /// (while it runs it holds the engine's leave request armed with the newest bearer). A viewer has no service and no notification.
  /// Leave it false if your app runs its own foreground service. Set from [UTDLiveRoomConfig.foregroundWhilePublishing].
  bool foregroundWhilePublishing = false;

  /// Test seams of the service: start (microphone type), stop, arm and disarm the leave request.
  @visibleForTesting
  Future<bool> Function()? fgStart;
  @visibleForTesting
  Future<void> Function() fgStop = UtdmForegroundService.stop;
  @visibleForTesting
  Future<bool> Function(String url, String bearer) fgArm = (url, bearer) => UtdmForegroundService.armLeave(url: url, bearer: bearer);
  @visibleForTesting
  Future<void> Function() fgDisarm = UtdmForegroundService.disarmLeave;

  /// The notification of the service (the system requires one). Set from [UTDLiveRoomConfig.foregroundTitle] / [foregroundText].
  String foregroundTitle = 'Live';
  String foregroundText = 'You are live';

  Future<bool> _defaultFgStart() => UtdmForegroundService.start(UtdmForegroundServiceConfig(title: foregroundTitle, text: foregroundText));

  bool _fgRunning = false;
  VoidCallback? _fgListener;

  void _watchForeground() {
    _unwatchForeground();
    final listener = _evaluateForeground;
    _fgListener = listener;
    roomManager.connectionState.addListener(listener);
    mediaController.canPublish.addListener(listener);
    _evaluateForeground();
  }

  void _unwatchForeground() {
    final listener = _fgListener;
    if (listener == null) return;
    _fgListener = null;
    roomManager.connectionState.removeListener(listener);
    mediaController.canPublish.removeListener(listener);
  }

  /// The service runs exactly while the user is connected and may publish.
  void _evaluateForeground() {
    if (_disposed) return;
    // A drop and its recovery (`reconnecting`) keep the service: starting it again from the background is refused on Android 14+.
    final state = roomManager.connectionState.value;
    final inRoom = state == UTDConnectionState.connected || state == UTDConnectionState.reconnecting;
    final want = foregroundWhilePublishing && inRoom && mediaController.canPublish.value;
    if (want == _fgRunning) return;
    _fgRunning = want;
    unawaited(want ? _fgBegin() : _fgEnd());
  }

  Future<void> _fgBegin() async {
    try {
      final started = await (fgStart ?? _defaultFgStart)();
      if (!started) {
        // refused (Android 14+ from the background, or no microphone permission): the next change of state tries again
        _fgRunning = false;
        return;
      }
      if (_fgRunning) _armForegroundLeave();
    } catch (_) {
      // a build without the service: the server's own timeout applies, as before
      _fgRunning = false;
    }
  }

  Future<void> _fgEnd() async {
    try {
      await fgDisarm();
      await fgStop();
    } catch (_) {}
  }

  /// Arms the service with `POST {engine}/api/v1/rooms/{room}/leave` and the newest bearer (called when the service starts and on
  /// every renewal of the bearer).
  void _armForegroundLeave() {
    final room = engineRoomName;
    final bearer = _lastUserToken;
    final base = _engineClient?.baseUrl;
    if (room == null || room.isEmpty || bearer == null || bearer.isEmpty || base == null || base.isEmpty) return;
    final url = '${base.replaceAll(RegExp(r'/+$'), '')}/api/v1/rooms/${Uri.encodeComponent(room)}/leave';
    unawaited(Future<bool>.sync(() => fgArm(url, bearer)).catchError((_) => false));
  }

  /// The user leaves on purpose or the controller goes away: the service and its request go with him.
  void _stopForeground() {
    _unwatchForeground();
    if (!_fgRunning) return;
    _fgRunning = false;
    unawaited(_fgEnd());
  }

  @visibleForTesting
  void debugApplyUserToken(String userToken) => _applyUserToken(userToken);

  /// Test seam: the listeners that connect() installs (a stub until the fix).
  @visibleForTesting
  void watchForegroundForTest() => _watchForeground();

  bool _appKillLeft = false;

  /// The app is really closing. Start BOTH exits in this same turn, neither waiting for the other: the leave frame (the media
  /// server then reports the departure at once instead of after its ~20 s timeout) and the seat release (the engine empties the
  /// stage tile without its restart hold). The host is not taken through [leave]: that would end the live for everyone; the host
  /// only disconnects and the engine's host-left window decides, as for any host that drops.
  void _leaveForAppKill() {
    if (!leaveSeatOnAppKill || _appKillLeft || !isConnected) return;
    _appKillLeft = true;
    if (!isLocalHost && _isLocalOnStage) {
      final release = debugAppKillLeaveSeat ?? () => seatController.leaveSeat(localIdentity ?? '');
      unawaited(Future<void>.sync(release).timeout(const Duration(seconds: 2)).catchError((_) {}));
    }
    unawaited(Future<void>.sync(debugAppKillDisconnect ?? roomManager.disconnect).catchError((_) {}));
  }

  /// OS PiP entry can be reported AFTER the paused transition that accompanies
  /// it (the event channel races the lifecycle callback) — the instant PiP is
  /// confirmed, restore video so the PiP window is never black. Wired in the
  /// constructor, removed in [dispose].
  void _onPipChangedForBackgroundVideo() {
    if (_disposed) return;
    if (pip.isInPip.value) _setRemoteVideoPaused(false);
  }

  void _setRemoteVideoPaused(bool paused) {
    if (paused && !pauseVideoInBackground) return;
    if (_videoPausedForBackground == paused) return;
    _videoPausedForBackground = paused;
    // Also gate tracks that get SUBSCRIBED while backgrounded (a guest going
    // live mid-background) — see UTDRoomManager._onTrackSubscribed.
    roomManager.remoteVideoPaused = paused;
    for (final participant in roomManager.remoteParticipants) {
      for (final pub in participant.videoTrackPublications) {
        try {
          unawaited(paused ? pub.disable() : pub.enable());
        } catch (_) {
          // Best-effort: a publication torn down mid-iteration must not abort
          // the rest.
        }
      }
    }
    utdLog(() => 
        '[UTDRoomController] remote video ${paused ? 'paused' : 'resumed'} '
        '(app ${paused ? 'backgrounded' : 'foregrounded/PiP'})');
  }

  Future<void> _cleanupPreviousRoom() async {
    final previous = _activeController;
    if (previous == null || previous == this) return;

    utdLog(() => 
        '[UTDRoomController] Cleaning up previous room before connecting');
    try {
      if (previous.minimize.isMinimizing) {
        previous.minimize.dismiss();
      }
      await previous.pip.disarm();
      if (previous.isConnected) {
        await previous.leave();
      }
    } catch (e) {
      utdLog(() => '[UTDRoomController] Previous room cleanup error: $e');
    }
    _activeController = null;
  }

  Future<void> leave() async {
    _removalFallback?.cancel();
    _removalFallback = null;
    // The app is ending this session on purpose: recovery stops here, and an
    // attempt already waiting on its backoff drops out at its next check.
    _rejoinStopped = true;
    _qualityReporter?.stop();
    _qualityReporter = null;
    // A guest steps OFF the stage before the media connection drops. The engine
    // also cleans up on participant_left, but that arrives after the SFU's
    // reconnect grace — for the seconds in between every other client kept
    // rendering the departed guest's tile. Leaving explicitly makes the removal
    // immediate; the webhook stays the fallback for crashes and network loss.
    // Best-effort and never blocks the exit.
    if (!isLocalHost && isConnected && _isLocalOnStage) {
      try {
        await seatController.leaveSeat(localIdentity ?? '');
      } catch (_) {}
    }
    // Host leaving ends the live for everyone: broadcast `_live_ended` before
    // disconnecting so remaining clients react instantly. Best-effort — the
    // host-disconnect detection on each client is the guaranteed fallback.
    if (isLocalHost && isConnected) {
      // Clear the stage first: a guest still on it keeps publish, and their
      // stored role would put them straight back on stage when the host opens
      // the next live — the reported "old guest tiles are still there".
      await _clearStage();
      try {
        await sendRoomMessage({'type': '_live_ended'});
      } catch (_) {}
    }
    if (_activeController == this) _activeController = null;
    _unregisterLifecycleWatcher();
    _stopForeground();
    // Reset the background-video gate so a reused controller (room switch on
    // one instance) never starts the next session with video disabled.
    _videoPausedForBackground = false;
    roomManager.remoteVideoPaused = false;
    // Authoritative teardown: make sure the minimize overlay state machine is
    // reset to idle. Some app exit paths (e.g. exitRoom while minimized) call
    // leave() without first going through minimize.close()/dismiss(), which
    // would otherwise leave the singleton machine stuck in `minimizing` and
    // every app-wide isMinimizing guard believing a room is still open.
    if (minimize.isMinimizing) minimize.dismiss();
    // Stop OS PiP auto-enter — once out of the room, backgrounding must not
    // trigger a system PiP window (enforces the "in-room only" requirement).
    await pip.disarm();
    _registry.clear();
    _speakingPollTimer?.cancel();
    _speakingPollTimer = null;
    _remoteTrackStateSub?.cancel();
    _remoteTrackStateSub = null;
    _participantJoinedSub?.cancel();
    _participantJoinedSub = null;
    _participantLeftSub?.cancel();
    _participantLeftSub = null;
    _participantAttributesChangedSub?.cancel();
    _participantAttributesChangedSub = null;
    _participantMetadataChangedSub?.cancel();
    _participantMetadataChangedSub = null;
    _activeSpeakersSub?.cancel();
    _activeSpeakersSub = null;
    mediaController.canPublish.removeListener(_onCanPublishChanged);
    // Tear down PK mirroring + the cross-room dual-publish (safe for the shared
    // home camera — the cross tracks are detached). The engine ends the battle
    // server-side on the host's participant-left webhook.
    await pkController?.stop();
    seatController.stopListening();
    chatController.stopListening();
    mediaController.stopListening();
    await roomManager.disconnect();
  }

  Future<void> sendChatMessage(String text) async {
    await chatController.sendMessage(text);
  }

  /// True while the server has banned the LOCAL user from writing (room metadata
  /// `_chat_bans`). Drives the composer; `canIComment` already includes it.
  /// Server-owned, so it is never set optimistically.
  final ValueNotifier<bool> chatBanned = ValueNotifier(false);

  final UTDChatBanList _chatBans = UTDChatBanList();

  /// Whether [identity] is banned from writing, per the room metadata the server alone writes.
  /// Their chat is dropped on receipt, keyed on the transport's sender identity, so a tampered
  /// client that keeps publishing (or forges the id inside the message) is still silent.
  bool isParticipantChatBanned(String identity) => _chatBans.isBanned(identity);

  void _syncLocalChatBan() {
    final local = roomManager.localIdentity;
    chatBanned.value = local != null && _chatBans.isBanned(local);
  }

  /// Connects the chat gates to what feeds them: the writing-ban list, read from the room metadata on
  /// join and on every change, and the send / receive gates of the chat controller. One place, called
  /// when the controller is built, so a test can walk the whole path (room metadata -> seats -> this
  /// controller -> chat) without a live SFU.
  @visibleForTesting
  void wireChatGates() {
    chatController.canSendChat = () => !chatBanned.value;
    seatController.onChatBanMetadata = (ids) {
      _chatBans.apply(ids);
      _syncLocalChatBan();
    };
    // The writing ban: judged on the identity the room proved. A message with none (from the app's own
    // backend) is not subject to the ban list.
    chatController.banGate = (identity) => !_chatBans.isBanned(identity);
  }
  Future<void> sendRoomMessage(Map<String, dynamic> data) async {
    await roomManager.sendData(data);
  }

  Future<void> sendTargetedMessage(
    Map<String, dynamic> data,
    List<String> identities,
  ) async {
    await roomManager.sendData(data, destinationIdentities: identities);
  }

  Stream<Map<String, dynamic>> get dataStream => roomManager.dataStream;

  /// Cached identity→role map for the default seat grid's badges. Recomputed
  /// only when participants/roles actually change (the single [_emitParticipants]
  /// funnel), NOT on every 300ms speaking-poll grid rebuild — so the per-seat
  /// badge lookup costs nothing per tick instead of re-`jsonDecode`ing every
  /// participant's metadata. Mirrors the [participantRoles] getter's result.
  final ValueNotifier<Map<String, String>> participantRolesNotifier =
      ValueNotifier<Map<String, String>>(const <String, String>{});

  void refreshParticipants() {
    if (_disposed || _participantsController.isClosed) return;
    _emitParticipants();
  }

  /// Single funnel for participant-list + role-badge updates. Called from every
  /// participant event (join/leave/attributes/metadata), role changes, and the
  /// initial seed — so [participantRolesNotifier] stays in sync without the seat
  /// grid recomputing roles on each speaking-poll tick.
  /// Pending coalesced emit — see [_scheduleEmit].
  bool _emitScheduled = false;

  /// Asks for ONE notification after the current burst of events settles. A live
  /// stream fills in bursts; notifying per arrival rebuilt the viewer list dozens
  /// of times for a single visible change.
  void _scheduleEmit() {
    if (_disposed || _emitScheduled) return;
    _emitScheduled = true;
    scheduleMicrotask(() {
      _emitScheduled = false;
      _emitParticipants();
    });
  }

  void _emitParticipants() {
    if (_disposed || _participantsController.isClosed) return;
    participantRolesNotifier.value = participantRoles;
    _participantsController.add(participants);
  }

  /// The room's participants — the people who came to watch THIS room.
  ///
  /// The PK opponent is not one of them and is filtered out. During a battle
  /// each host holds a token for the other's room and publishes there, so the
  /// challenger arrives as an ordinary remote participant with a publishing
  /// role: they appeared in the member list, in the head count, and as one of
  /// the host's own guests. My audience is who came to watch me; the other host
  /// is the other side of a challenge, and the two are not the same thing.
  ///
  /// Filtered against the BATTLE, not against anything the remote device
  /// claims: the opponent is the battle's other host, and every joiner can
  /// write its own metadata, so a client could otherwise mark itself an
  /// opponent and disappear from the room's lists.
  List<UTDParticipant> get participants {
    final opponent = pkOpponentIdentity;
    final all = _registry.participants;
    if (opponent == null) return all;
    return List<UTDParticipant>.unmodifiable(
        all.where((p) => p.id != opponent));
  }

  /// The identity of the host challenging this room right now, or null when no
  /// battle is running. They are physically in this room — publishing into it —
  /// but they are not a member of it.
  String? get pkOpponentIdentity {
    final b = pkController?.battle.value;
    if (b == null || b.status != UTDPkStatus.active) return null;
    // The opponent is whichever of the two hosts is not this room's own host.
    // Decided from the battle's rooms rather than from the local identity: an
    // AUDIENCE member is neither host, and must still see the challenger
    // filtered out of the list of people in the room they are watching.
    final home = _joinedRoomName ?? roomManager.currentRoomName;
    if (b.roomA == home) return b.hostB;
    if (b.roomB == home) return b.hostA;
    return null;
  }

  /// Overlay of identity→role applied from `_role_change` messages and from
  /// the initial list-by-role seed. Takes precedence over `participant.metadata`
  /// because (a) `_role_change` is server-sent (the event `participant` is null)
  /// and may arrive before metadata propagates, and (b) it lets callers reflect
  /// roles for users who are not currently connected. Cleared on (re)connect.
  /// The room's participant index. Every participant event updates ONE entry;
  /// nothing rebuilds the room. Replaces the old `_roleCache`, whose role overlay
  /// now lives inside it — so a departed viewer's role cannot outlive them.
  final UTDParticipantRegistry _registry = UTDParticipantRegistry();

  /// Snapshots what the kit needs from an RTC participant — the only place the
  /// room logic reads the SDK's participant type.
  static UTDParticipantFacts _factsOf(Participant p) => UTDParticipantFacts(
        identity: p.identity.toString(),
        name: p.name,
        metadata: p.metadata,
        attributes: Map<String, String>.from(p.attributes),
        isMicEnabled: p.isMicrophoneEnabled(),
        isSpeaking: p.isSpeaking,
      );

  /// Seeds the index from the live room — on (re)connect only, never per event.
  void _seedRegistry() {
    debugSeedCalls++;
    _roleSeeder.stop(); // (the seeder listens to the claims of the registry from its creation)
    // the one reserved message a participant may send: the live host's `_live_ended` (the server's other `_` messages are accepted from the server only)
    roomManager.reservedFrameAllow = (type, sender, data) => type == '_live_ended' && hostIdentity != null && sender == hostIdentity;
    _registry.clear();
    final local = roomManager.localParticipant;
    if (local != null) _registry.upsert(_factsOf(local));
    for (final p in roomManager.remoteParticipants) {
      try {
        _registry.upsert(_factsOf(p));
      } catch (_) {
        // Disposed mid-iteration by the SDK — gone from the room anyway.
      }
    }
  }

  /// Gets the participant's role, as the engine told it (the `_role_change` messages and the by-role lists), and `audience`, the default, for
  /// somebody in the room it said nothing about. `null` while a participant claims host or admin and the engine has not answered yet (unknown,
  /// not `audience`), and for somebody who is not in the room. Never from the participant's own metadata (he can write it).
  String? getParticipantRole(String identity) {
    final told = _registry.roles[identity];
    if (told != null) return told;
    if (_registry.hasPendingClaim(identity)) return null;
    return _registry.byIdentity(identity) != null ? 'audience' : null;
  }

  /// Asks the engine who is host and who is admin when a participant's metadata claims it, in a bounded way (see [UTDRoleSeeder]).
  late final UTDRoleSeeder _roleSeeder = UTDRoleSeeder(registry: _registry, isDisposed: () => _disposed, onChanged: _scheduleEmit, localIdentity: () => roomManager.localIdentity)..fetch = _fetchListedRoles;

  /// Who holds each of [roles] (host, admin), from the engine's by-role lists (a participant's metadata is not believed). Null when the engine
  /// could not be asked (no role is believed then).
  Future<Map<String, String>?> _fetchListedRoles(Set<String> roles) async {
    final out = <String, String>{};
    for (final role in roles) {
      for (var page = 1; page <= 3; page++) {
        final r = await listByRole(role, page: page, perPage: 100);
        if (r == null) return null;
        for (final u in r.data) {
          if (u.identity.isNotEmpty) out[u.identity] = role;
        }
        if (page >= r.totalPages) break;
      }
    }
    return out;
  }

  /// Gets the local participant's role.
  String? get localRole {
    final identity = roomManager.localParticipant?.identity;
    if (identity == null) return null;
    return getParticipantRole(identity);
  }

  /// The local participant's identity, or `null` before connect. Convenience for
  /// the built-in default UI (seat sheet, controls bar, member list), which
  /// references the local identity repeatedly.
  String? get localIdentity => roomManager.localIdentity;

  /// The seat index the local user currently occupies, or `-1` if not seated.
  int get localSeatIndex =>
      seatController.getSeatIndexByUserId(localIdentity ?? '');

  /// Whether the local participant is a host or admin.
  bool get isHostOrAdmin {
    final role = localRole;
    return role == 'host' || role == 'admin';
  }

  /// Number of occupied guest tiles (occupied seats other than the host, seat 0).
  int get occupiedGuestTileCount => seatController.seats.value
      .where((s) => s.isOccupied && s.index != 0)
      .length;

  /// Whether a guest tile is free to invite/approve someone onto. The live room
  /// caps guests at (seat_count − 1); this is the CLIENT gate. The engine
  /// enforces the same cap server-side, which wins under concurrent approvals.
  bool get hasFreeGuestTile =>
      seatController.seats.value.any((s) => !s.isOccupied && s.index != 0);

  /// Resolves the current camera [VideoTrack] for [identity]: the local
  /// participant's own publication (or the unpublished preview before Go Live),
  /// or the subscribed remote camera track. Shared by the stage, mini-overlay
  /// and PiP. Returns null when there is no camera track.
  VideoTrack? cameraTrackFor(String identity) {
    if (identity == localIdentity) {
      final lp = roomManager.localParticipant;
      final t = lp?.getTrackPublicationBySource(TrackSource.camera)?.track;
      if (t is LocalVideoTrack) return t;
      return mediaController.previewTrack;
    }
    return roomManager.getRemoteVideoTrack(identity);
  }

  /// Whether [identity]'s camera is currently on (local: enabled or previewing;
  /// remote: present in the camera-on poll).
  bool cameraOnFor(String identity) {
    if (identity == localIdentity) {
      // On the pre-live screen the camera button decides: a preview muted there shows the avatar, not a black frame.
      if (mediaController.isPreLive.value) return mediaController.isCameraEnabled.value;
      return mediaController.isCameraEnabled.value ||
          mediaController.isPreviewing.value;
    }
    return cameraOnParticipants.value.contains(identity);
  }

  /// The [Participant] for [identity] (local or remote), or null if not present.
  Participant? participantFor(String identity) {
    final lp = roomManager.localParticipant;
    if (lp?.identity == identity) return lp;
    return roomManager.remoteParticipants
        .where((p) => p.identity == identity)
        .firstOrNull;
  }

  /// The avatar URL published by [identity] (via `userInRoomAttributes['avatar']`),
  /// or null. Used by the camera-off composition in the stage, mini-overlay and
  /// PiP to show the participant's image.
  String? avatarUrlFor(String identity) {
    final url = participantFor(identity)?.attributes['avatar'];
    return (url != null && url.isNotEmpty) ? url : null;
  }

  /// The display name for [identity]: published `name` attribute, the
  /// participant's name, or the identity as a last resort.
  String displayNameFor(String identity) {
    final p = participantFor(identity);
    final name = (p?.name.isNotEmpty == true ? p!.name : null) ??
        p?.attributes['name'];
    return (name != null && name.isNotEmpty) ? name : identity;
  }

  /// Returns a map of all participant identities to their roles.
  /// Used by the seat grid to display role badges.
  /// identity → role. Metadata is decoded once, when it changes — not on every
  /// read, and not for the whole room on every participant event.
  Map<String, String> get participantRoles => _registry.roles;

  /// Asks your [tokenProvider] for the token of a room, with what the kit needs (the user, the role it asks for), and applies the answer
  /// (the per-user bearer on every in-room client and the renewal schedule). This is NOT a mint: the kit holds no key; your server mints.
  /// The arguments are kept, so a renewal or a redial asks the provider again with the same ones.
  Future<UTDTokenResponse> requestToken({
    required String identity,
    required String roomName,
    required String roomOwnerId,
    String type = 'live_stream',
    String? name,
    String role = 'audience',
    String? deviceModel,
    String? os,
    String? osVersion,
    String? appVersion,
    String? deviceId,
    Map<String, dynamic>? metadata,
    bool rejoin = false,
  }) async {
    // Resolve the stable per-install device id when the host app didn't pass one, so single-active-session enforcement works without any
    // caller change.
    final resolvedDeviceId = deviceId ?? await UTDDeviceId.resolve();
    final device = <String, dynamic>{
      'device_id': resolvedDeviceId,
      if (deviceModel != null) 'device_model': deviceModel,
      if ((os ?? _platformName()) != null) 'os': os ?? _platformName(),
      if (osVersion != null) 'os_version': osVersion,
      if (appVersion != null) 'app_version': appVersion,
    };

    // Remembered so the kit can ask again on its own - an expired user token or a session it has to re-establish.
    final request = UTDTokenRequest(
      identity: identity,
      roomName: roomName,
      roomOwnerId: roomOwnerId,
      type: type,
      name: name,
      role: role,
      deviceId: resolvedDeviceId,
      metadata: metadata,
      device: device,
      rejoin: rejoin,
    );
    _lastTokenRequest = request.copyWith(rejoin: false);

    final UTDTokenResponse res;
    try {
      res = await tokenProvider(request);
      if (res.token.isEmpty || res.url.isEmpty) {
        throw UTDTokenException('Malformed token response from your token provider');
      }
    } catch (e) {
      // A refusal the engine called final must stop the loops before it reaches the caller - otherwise the caller's own error handling is
      // free to ask again, which is how a suspended project was knocked on 5,489 times.
      _noteTerminalRefusal(e);
      rethrow;
    }
    // The in-room clients carry no secret: authenticate them with the per-user bearer your server's token carries.
    _applyUserToken(res.userToken);
    // The server's kill switches of EVERY answer are kept on the device: the audio engine of this kit is built when the controller is created,
    // before any token, so they take effect the next time the app is opened.
    UTDAudioMode.applyServerDisabledTrials(res.audioProfile);
    // Arm the ahead-of-time renewal for THIS token (the bearer's lifetime is the engine's).
    _tokenRefresher?.scheduleProactiveRefresh(res.userTokenExpiresIn);
    return res;
  }

  /// Starts the periodic quality snapshot for this session.
  ///
  /// The engine sees signaling, not media: packet loss, jitter and RTT exist
  /// only on the client. This kit reported none of them at all, so a live
  /// stream was the one product surface with an empty quality dashboard - and
  /// "the stream is bad" arrived with no numbers attached. Latency is included
  /// for viewers too, read from the transport rather than from sender stats.
  ///
  /// Restarted per (re)connect so the counters baseline against the new
  /// session, and skipped entirely without a per-user bearer: the route would
  /// reject every request, and a request every ten seconds with a
  /// guaranteed-zero result is paid for out of a user's battery and data.
  void _startQualityReporting(String? roomName) {
    _qualityReporter?.stop();
    _qualityReporter = null;

    final api = _qualityApi;
    if (api == null) return;

    if (_engineClient?.hasUserToken != true) {
      if (!_warnedQualityNoToken) {
        _warnedQualityNoToken = true;
        utdLog(() => '⚠️ [UTDRoomController] quality telemetry is OFF: no user '
            'token on the API client. If your app mints tokens on its own '
            'backend, call controller.adoptTokenResponse(res) after initApi() '
            'and before connect().');
      }
      return;
    }

    final room = roomName ?? roomManager.room?.name;
    final identity = roomManager.localParticipant?.identity;
    if (room == null || identity == null) return;

    _qualityReporter = UTDQualityReporter(
      api: api,
      roomName: room,
      identity: identity,
      localParticipant: () => roomManager.localParticipant,
      remoteParticipants: () => roomManager.remoteParticipants,
      isConnected: () => isConnected,
      // Latency for EVERY report, viewers included - sender stats only exist
      // while publishing.
      transportRttMs: roomManager.transportRttMs,
    )..start();
  }

  /// The platform this client runs on, as the engine's `os` vocabulary expects it.
  ///
  /// The engine resolves the per-platform **Video Effects entitlement** from this field and fails
  /// closed without it. This kit never sent it — the parameter existed but nothing filled it — so
  /// every live-stream token carried no platform and the signed `videoEffects` claim came back
  /// false for every customer, however they had paid. Sending it is what makes a single-platform
  /// licence (Android-only / iOS-only) resolvable at all.
  ///
  /// `dart:io` alone answers the only question the entitlement asks, so this costs no new
  /// dependency. Anything the engine does not license resolves to passthrough on its side.
  static String? _platformName() {
    if (kIsWeb) return 'web';
    try {
      if (Platform.isAndroid) return 'android';
      if (Platform.isIOS) return 'ios';
      if (Platform.isMacOS) return 'macos';
      if (Platform.isWindows) return 'windows';
      if (Platform.isLinux) return 'linux';
    } catch (_) {
      // Platform throws on targets where dart:io is unavailable — never block token issuance.
    }

    return null;
  }

  /// Adopts a token response that came from your server.
  ///
  /// Applies the per-user bearer to all in-room API clients so
  /// stage/ban/role/participant calls authenticate as the verified user —
  /// exactly what [requestToken] does as a side effect. Call after [initApi]
  /// and before [connect]; idempotent, so re-adopting the same response is
  /// harmless. Responses whose `user_token` is empty (legacy engines) leave
  /// the current bearer untouched.
  void adoptTokenResponse(UTDTokenResponse res) {
    _applyUserToken(res.userToken);
    UTDAudioMode.applyServerDisabledTrials(res.audioProfile);
    // Renew before the engine starts refusing, not after: at 80% of the
    // token's life. Engines that send no lifetime schedule nothing, and the
    // expiry-refusal path still covers them.
    _tokenRefresher?.scheduleProactiveRefresh(res.userTokenExpiresIn);
  }

  /// Produces a fresh bearer for a call the engine refused as expired.
  /// Returns null when the kit has no way to mint (no token was asked for yet) - the refusal then surfaces as it did before.
  Future<String?> _renewUserToken() async {
    final response = await _tokenRefresher?.refreshNow();
    final token = response?.userToken;
    return (token == null || token.isEmpty) ? null : token;
  }

  /// Whether a failed renewal is worth another attempt.
  ///
  /// A ban and a project without live streaming are the engine's final answer —
  /// waiting changes nothing, and re-asking is a request per user per backoff
  /// tick for a refusal we already have. A [StateError] is the kit saying it has
  /// no mint source at all. Everything else (timeout, 5xx, and 429 especially —
  /// backing off IS the answer to a rate limit) gets the backoff chain.
  bool _isRenewalWorthRetrying(Object error) {
    _noteTerminalRefusal(error);
    return !utdIsTerminalRefusal(error);
  }

  /// A refusal the engine called FINAL stops every loop this kit owns.
  ///
  /// A suspended project answers every token request with the same refusal, so
  /// the redial schedule — 30 seconds at its ceiling — became 120 knocks an
  /// hour per device for an answer already in hand: one suspended project was
  /// measured producing 5,489 of them. The dialer is stopped at the room
  /// manager, so an app that calls `connect()` in its own loop is stopped too.
  ///
  /// A [StateError] is NOT one of these: it means the kit has no way to mint a
  /// token right now, which the app can still fix by handing one over.
  void _noteTerminalRefusal(Object error) {
    if (_disposed) return;
    if (error is! UTDEngineRefusal || !error.isTerminal) return;
    _rejoinStopped = true;
    roomManager.stopDialing(error);
    utdLog(() => '[UTDRoomController] the engine gave a final answer '
        '(code: ${error.code ?? 'none'}) - no more dialing until the app '
        'starts a new join: ${error.message}');
    if (_dialingStopNotified) return;
    _dialingStopNotified = true;
    onDialingStopped?.call(error);
  }

  bool _dialingStopNotified = false;

  /// Called ONCE when the engine gives a refusal that no retry can change: a
  /// suspended project or client, a ban, or a product type the project never
  /// enabled. The kit has already stopped dialing when this fires.
  ///
  /// Without it the app is left with a spinner over a room that is never
  /// coming, which is what kept host apps re-asking — 5,489 token requests
  /// from one suspended project.
  ///
  /// Read [UTDEngineRefusal.isSuspension] before showing anything: a
  /// suspension is about the CUSTOMER'S account, and the refusal's own message
  /// is written for the developer ("settle the invoice and service resumes").
  /// Showing it to an end user turns a billing state into what looks like a
  /// personal ban.
  void Function(UTDEngineRefusal refusal)? onDialingStopped;

  /// Mints a brand-new token for the room this controller is in.
  ///
  /// Always goes to the engine - never replays a stored token or a stored URL.
  /// That matters on a re-establish: the engine assigns the media node per
  /// room, and a client that dialed its remembered node was observed landing
  /// on a DIFFERENT node than the one hosting its room. The `url` in this
  /// response is where the room actually is right now.
  /// Test seam: stores the arguments a later renewal or redial replays, as a first [requestToken] would.
  @visibleForTesting
  void debugSeedTokenRequest(UTDTokenRequest request) => _lastTokenRequest = request;

  /// [rejoin] marks the token of a REDIAL after a drop (`request.rejoin`, and the `X-UTD-Reason: rejoin` header of the engine call): a
  /// provider that caches tokens must mint a fresh one for it. A renewal of the user token is not marked.
  Future<UTDTokenResponse> _mintFreshToken({bool rejoin = false}) {
    final last = _lastTokenRequest;
    if (last == null) {
      throw StateError('No token can be requested yet: the kit asks your tokenProvider for the first token when a room is joined.');
    }
    return requestToken(
      identity: last.identity,
      roomName: last.roomName,
      roomOwnerId: last.roomOwnerId,
      type: last.type,
      name: last.name,
      role: last.role,
      deviceId: last.deviceId,
      metadata: last.metadata,
      rejoin: rejoin,
    );
  }

  /// Re-establishes the session after it dropped, and reports whether the user
  /// is back in the room.
  ///
  /// This is the loop that used to live in the host app, and it is why one user
  /// produced 100 session attempts in 45 seconds against a TURN quota of
  /// twelve. Three things make it safe here:
  ///
  /// - **Resume first.** A session that is merely reconnecting is given
  ///   [UTDConstants.sessionResumeTimeout] to come back on its own, keeping its
  ///   PeerConnection and its TURN allocation. Nothing is dialed, and no other
  ///   device session is evicted.
  /// - **A fresh token every attempt.** The engine places a room on a media
  ///   node and can move it; a client that redials its remembered node was
  ///   observed connecting to the wrong one. Each attempt asks
  ///   `POST /api/v1/token` where the room is now and uses the `url` it
  ///   returns.
  /// - **Backoff, not hammering.** Consecutive dials of the same room wait 1s,
  ///   2s, 4s ... capped at 30s (enforced in the room manager, so an app that
  ///   calls [connect] directly is paced too).
  Future<bool> rejoin({int? maxAttempts}) {
    // One recovery at a time. A drop fires the state listener while an app may
    // also be calling rejoin() from its own error handling; two loops would
    // mint two tokens and open two sessions, and the engine would evict one of
    // them - the exact failure this release is about.
    final existing = _rejoinInFlight;
    if (existing != null) return existing;

    final completer = Completer<bool>();
    _rejoinInFlight = completer.future;
    _rejoinLoop(maxAttempts ?? autoRejoinMaxAttempts).then(
      (back) {
        _rejoinInFlight = null;
        completer.complete(back);
      },
      onError: (Object e, StackTrace st) {
        _rejoinInFlight = null;
        completer.completeError(e, st);
      },
    );
    return completer.future;
  }

  /// True while a re-establish is running.
  bool get isRejoining => _rejoinInFlight != null;

  /// Test seam: puts the controller in the state a server-side removal leaves
  /// it in (ban, or signed in on another device) - exactly what [_emitBanned]
  /// sets - so the "do not bring a removed user back" rule can be asserted
  /// without a live engine.
  @visibleForTesting
  void debugMarkRemovedByServer() {
    _banHandled = true;
    _rejoinStopped = true;
  }

  void _onConnectionStateChangedForRejoin() {
    if (_disposed || _rejoinStopped || !autoRejoinEnabled) return;
    if (roomManager.connectionState.value != UTDConnectionState.disconnected) {
      return;
    }
    // Removed by the server (ban, or signed in on another device): coming
    // straight back would fight a decision that was made about this user.
    if (_banHandled) return;
    // Nothing to mint with - and nothing was ever joined.
    if (_lastTokenRequest == null) return;
    if (_rejoinInFlight != null) return;

    utdLog(() => '[UTDRoomController] session dropped - re-establishing '
        '(up to $autoRejoinMaxAttempts attempts)');
    unawaited(_autoRejoin());
  }

  Future<void> _autoRejoin() async {
    final back = await rejoin(maxAttempts: autoRejoinMaxAttempts);
    if (back || _disposed || _rejoinStopped || !autoRejoinEnabled) return;
    utdLog(() => '[UTDRoomController] could not get back into the room after '
        '$autoRejoinMaxAttempts attempts - handing over to the app');
    onRejoinFailed?.call();
  }

  Future<bool> _rejoinLoop(int maxAttempts) async {
    if (_disposed || _rejoinStopped) return false;

    final join = _lastJoin;
    final roomName = join?.roomName ?? _joinedRoomName;

    if (roomName != null &&
        utdCanResumeSession(
          currentRoomName: _joinedRoomName ?? roomManager.currentRoomName,
          targetRoomName: roomName,
          state: roomManager.connectionState.value,
        )) {
      final resumed = await utdAwaitResumed(
        roomManager.connectionState,
        timeout: UTDConstants.sessionResumeTimeout,
      );
      if (resumed) {
        utdLog(() => '[UTDRoomController] rejoin: the session resumed');
        return true;
      }
    }

    // A precondition, not a failure to retry: with no token source the kit
    // would be dialing an address it cannot get.
    if (_lastTokenRequest == null) {
      utdLog(() => '[UTDRoomController] rejoin: nothing to rejoin with: no token was asked for yet.');
      return false;
    }

    for (var attempt = 0; attempt < maxAttempts; attempt++) {
      if (_stopRecovery) return false;

      // Back off before every attempt but the first. The room manager's pacer
      // counts this wait (it schedules a dial "not before", rather than
      // sleeping blindly), so the schedule is applied once - here, where it
      // can be seen - and not twice.
      if (attempt > 0) {
        await Future.delayed(rejoinPolicy.delayFor(attempt - 1));
        if (_stopRecovery) return false;
      }

      final UTDTokenResponse res;
      try {
        res = await _mintFreshToken(rejoin: true);
      } catch (e) {
        // Final means final: a suspended project, a ban, a product type the
        // project never enabled. Spending the remaining attempts (and the
        // waits between them) on an answer already in hand is what this
        // release removes.
        if (utdIsTerminalRefusal(e)) {
          _noteTerminalRefusal(e);
          utdLog(() => '[UTDRoomController] rejoin: the engine gave a final '
              'answer on attempt ${attempt + 1}/$maxAttempts - stopping: $e');
          return false;
        }
        utdLog(() => '[UTDRoomController] rejoin: token mint failed on attempt '
            '${attempt + 1}/$maxAttempts: $e');
        continue;
      }
      if (_stopRecovery) return false;

      try {
        final dialer = debugRejoinDialer;
        if (dialer != null) {
          await dialer(res.url, res.token, roomName);
          return !_stopRecovery;
        }
        await connect(
          url: res.url,
          token: res.token,
          enableMicOnJoin: false,
          useSpeaker: join?.useSpeaker ?? true,
          userAttributes: join?.userAttributes ?? const {},
          roomName: roomName,
          hostIdentity: hostIdentity,
        );
        if (_stopRecovery) return false;
        return isConnected;
      } catch (e) {
        utdLog(() => '[UTDRoomController] rejoin attempt ${attempt + 1}/'
            '$maxAttempts failed: $e');
      }
    }
    return false;
  }

  /// Recovery must not continue: the app left, the user was removed, the
  /// controller was disposed, or automatic recovery was turned off while an
  /// attempt was waiting.
  bool get _stopRecovery => _disposed || _rejoinStopped || !autoRejoinEnabled;

  // ---------------------------------------------------------------------------
  // Stage helpers (request to publish, invite, approve, remove)
  // ---------------------------------------------------------------------------

  /// The room ID used for in-room API calls.
  /// Prefers [seatController.roomId] (set via connect roomName param),
  /// falls back to the media engine room name.
  String? get _speakerRoomId => seatController.roomId ?? roomManager.room?.name;

  /// The local viewer asks to go on stage (audience → request).
  Future<Map<String, dynamic>?> requestToSpeak() async {
    return (await seatController.requestStage()) ? const {} : null;
  }

  /// Cancel the local user's outstanding stage request (local-only — the
  /// request is a transient host-side signal with no server queue).
  Future<bool> cancelSpeakerRequest() async {
    seatController.cancelLocalRequest();
    return true;
  }

  /// Host/admin approves a request by adding the user to the stage.
  Future<Map<String, dynamic>?> approveSpeakerRequest(String identity) async {
    if (!hasFreeGuestTile) {
      utdLog(() => '[UTDRoomController] approve blocked — guest tiles full');
      return null;
    }
    return (await seatController.addToStage(identity)) ? const {} : null;
  }

  /// Host/admin rejects a request (drops it from the local queue — there is no
  /// server-side reject for the transient stage request).
  Future<bool> rejectSpeakerRequest(String identity) async {
    seatController.removeRequest(identity);
    return true;
  }

  /// Host/admin invites [targetIdentity] to go live.
  ///
  /// This ASKS. The target stays audience and gets an invitation they can
  /// accept or refuse; only an accept grants publish and turns their media on.
  /// Before 2.2.0 this promoted immediately — the viewer's camera and mic came
  /// on with no dialog and no way to say no.
  ///
  /// [expiresIn] overrides [invitationTimeout] for this one invite. The engine
  /// clamps the window to 10s..10min, refuses a late accept, and notifies both
  /// sides when it closes.
  ///
  /// Returns the engine response (`invitation_id`, `expires_at`), or null if
  /// the invite could not be sent.
  Future<Map<String, dynamic>?> inviteToSpeak(
    String targetIdentity, {
    Duration? expiresIn,
  }) async {
    if (!hasFreeGuestTile) {
      utdLog(() => '[UTDRoomController] invite blocked — guest tiles full');
      return null;
    }
    return seatController.inviteToStage(
      targetIdentity,
      expiresIn: expiresIn ?? invitationTimeout,
    );
  }

  /// How long an invitation this room sends stays acceptable. Set once (the
  /// widget applies `UTDLiveRoomConfig.invitationTimeout`); `null` = no expiry.
  Duration? invitationTimeout;

  /// Host/admin promotes [targetIdentity] straight onto the stage, with no
  /// invitation. Kept for flows where the user already asked — approving a
  /// raise-hand — where a second confirmation would be nonsense.
  Future<bool> addToStage(String targetIdentity) =>
      seatController.addToStage(targetIdentity);

  /// Ask the app to show invitation UI and return the user's answer. When
  /// unset, the kit shows [_showDefaultStageInvitationDialog].
  ///
  /// The map carries `invitation_id`, `inviter_identity` and, when the host set
  /// a window, `expires_in` / `expires_at`.
  Future<bool> Function(Map<String, dynamic> data)? onInvitationUI;

  /// Fired when an accepted invitation could not put the user on stage — the
  /// window closed ([UTDStageInvitationFailure.expired]) or the engine refused
  /// ([UTDStageInvitationFailure.unavailable]). The default widget shows a
  /// snack; set this to render your own.
  void Function(UTDStageInvitationFailure reason)? onInvitationFailed;

  /// Handles a targeted `_stage_invitation`: ask, then answer.
  ///
  /// The publish grant that follows an accept is what makes the kit enable the
  /// guest's media (`_onCanPublishChanged`), so nothing is enabled here — a
  /// decline or an expiry simply leaves the user as they were.
  Future<void> handleIncomingStageInvitation(Map<String, dynamic> data) async {
    final invitationId = (data['invitation_id'] as num?)?.toInt();
    if (invitationId == null) return;

    final accepted = onInvitationUI != null
        ? await onInvitationUI!.call(data)
        : await _showDefaultStageInvitationDialog(data);

    if (!accepted) {
      await seatController.declineStageInvitation(invitationId);
      return;
    }

    try {
      await seatController.acceptStageInvitation(invitationId);
    } on DioException catch (e) {
      final reason = mapStageInvitationFailure(e.response?.statusCode);
      utdLog(() => '[UTDRoomController] stage invitation accept '
          '${e.response?.statusCode}: $reason');
      onInvitationFailed?.call(reason);
    } catch (e) {
      utdLog(() => '[UTDRoomController] stage invitation accept error: $e');
      onInvitationFailed?.call(UTDStageInvitationFailure.unknown);
    }
  }

  /// Why an accepted stage invitation did not put the user on stage.
  static UTDStageInvitationFailure mapStageInvitationFailure(int? statusCode) {
    switch (statusCode) {
      case 410:
        // The host-chosen window closed before the answer landed.
        return UTDStageInvitationFailure.expired;
      case 404:
        // Already resolved elsewhere, superseded, or the room moved on.
        return UTDStageInvitationFailure.expired;
      case 409:
        // Already on stage, or the engine refused the promotion.
        return UTDStageInvitationFailure.unavailable;
      default:
        return UTDStageInvitationFailure.unknown;
    }
  }

  Future<bool> _showDefaultStageInvitationDialog(
      Map<String, dynamic> data) async {
    final ctx = navigatorKey?.currentState?.context;
    if (ctx == null) return false;

    final inviter = data['inviter_identity'] as String? ?? '';
    final completer = Completer<bool>();

    // Close the dialog when the engine's window closes: an expired invitation
    // cannot be accepted, so leaving the button up only invites a failing tap.
    Timer? expiryTimer;
    final expiresAt = DateTime.tryParse(data['expires_at'] as String? ?? '');

    showDialog(
      context: ctx,
      barrierDismissible: false,
      builder: (dialogCtx) {
        if (expiresAt != null) {
          final remaining = expiresAt.difference(DateTime.now().toUtc());
          if (remaining > Duration.zero) {
            expiryTimer = Timer(remaining, () {
              if (completer.isCompleted) return;
              if (Navigator.of(dialogCtx).canPop()) {
                Navigator.of(dialogCtx).pop();
              }
              if (!completer.isCompleted) completer.complete(false);
            });
          }
        }
        return AlertDialog(
          shape:
              RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
          title: const Row(
            children: [
              Icon(Icons.videocam, color: Colors.blue, size: 24),
              SizedBox(width: 8),
              Text('Go Live Invitation',
                  style:
                      TextStyle(fontSize: 18, fontWeight: FontWeight.bold)),
            ],
          ),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Text('$inviter invited you to go live',
                  textAlign: TextAlign.center,
                  style: const TextStyle(fontSize: 15)),
              const SizedBox(height: 8),
              Text('دعاك $inviter للظهور في البث',
                  textAlign: TextAlign.center,
                  style:
                      const TextStyle(fontSize: 14, color: Colors.grey)),
            ],
          ),
          actions: [
            TextButton(
              onPressed: () {
                Navigator.of(dialogCtx).pop();
                if (!completer.isCompleted) completer.complete(false);
              },
              child: const Text('Decline',
                  style: TextStyle(color: Colors.red)),
            ),
            ElevatedButton(
              onPressed: () {
                Navigator.of(dialogCtx).pop();
                if (!completer.isCompleted) completer.complete(true);
              },
              style: ElevatedButton.styleFrom(
                backgroundColor: Colors.blue,
                foregroundColor: Colors.white,
              ),
              child: const Text('Accept'),
            ),
          ],
        );
      },
    ).then((_) {
      expiryTimer?.cancel();
      if (!completer.isCompleted) completer.complete(false);
    });

    return completer.future;
  }

  // ---------------------------------------------------------------------------
  // Host media control (server-authoritative force-mute of a guest)
  // ---------------------------------------------------------------------------

  /// Host/admin: force [targetIdentity]'s camera on/off. Goes through the engine
  /// (server-side track mute) so it can't be ignored and survives reconnect.
  /// Host/admin: remove [targetIdentity] from the broadcast entirely
  /// (engine-side disconnect via media engine server API).
  Future<bool> kickParticipant(String targetIdentity) async {
    final roomId = _speakerRoomId;
    if (_participantApi == null || roomId == null) return false;
    try {
      await _participantApi!.kick(
        roomId: roomId,
        targetIdentity: targetIdentity,
      );
      return true;
    } catch (e) {
      utdLog(() => '[UTDRoomController] kickParticipant error: $e');
      return false;
    }
  }

  Future<bool> setRemoteCameraEnabled(String targetIdentity, bool enabled) async {
    final roomId = _speakerRoomId;
    final actor = roomManager.localParticipant?.identity;
    if (_participantApi == null || roomId == null || actor == null) return false;
    try {
      await _participantApi!.setCamera(
        roomId: roomId,
        targetIdentity: targetIdentity,
        identity: actor,
        enabled: enabled,
      );
      return true;
    } catch (e) {
      utdLog(() => '[UTDRoomController] setRemoteCameraEnabled error: $e');
      return false;
    }
  }

  /// Host/admin: force [targetIdentity]'s microphone on/off (server-side).
  Future<bool> setRemoteMicEnabled(String targetIdentity, bool enabled) async {
    final roomId = _speakerRoomId;
    final actor = roomManager.localParticipant?.identity;
    if (_participantApi == null || roomId == null || actor == null) return false;
    try {
      await _participantApi!.setMic(
        roomId: roomId,
        targetIdentity: targetIdentity,
        identity: actor,
        enabled: enabled,
      );
      return true;
    } catch (e) {
      utdLog(() => '[UTDRoomController] setRemoteMicEnabled error: $e');
      return false;
    }
  }

  // ---------------------------------------------------------------------------
  // Ban helpers (convenience wrappers around banApi)
  // ---------------------------------------------------------------------------

  /// Ban a user. Room-scoped by default; pass [global] `true` for a project-wide
  /// ban. [durationSeconds] null => permanent. Returns `true` on success.
  Future<bool> banUser(
    String identity, {
    String? reason,
    int? durationSeconds,
    bool global = false,
  }) async {
    if (_banApi == null) return false;
    final roomName = global ? null : _speakerRoomId;
    if (!global && roomName == null) return false;
    try {
      await _banApi!.banUser(
        identity: identity,
        roomName: roomName,
        reason: reason,
        durationSeconds: durationSeconds,
      );
      return true;
    } catch (e) {
      utdLog(() => '[UTDRoomController] banUser error: $e');
      return false;
    }
  }

  /// Remove a ban. Pass [global] `true` to lift a project-wide ban (sends no
  /// `room_name`). For a room-scoped ban, pass the ban's own [roomName] (the
  /// bans list is account-wide, so it may belong to a different room than the
  /// current one); when omitted it defaults to the current room. Returns `true`
  /// on success.
  Future<bool> unbanUser(
    String identity, {
    bool global = false,
    String? roomName,
  }) async {
    if (_banApi == null) return false;
    final effectiveRoom = global ? null : (roomName ?? _speakerRoomId);
    try {
      await _banApi!.unbanUser(identity: identity, roomName: effectiveRoom);
      return true;
    } catch (e) {
      utdLog(() => '[UTDRoomController] unbanUser error: $e');
      return false;
    }
  }

  /// List the project's active bans (paginated). Returns `null` on error.
  Future<UTDBanListPage?> listBans({int page = 1, int perPage = 20}) async {
    if (_banApi == null) return null;
    try {
      return await _banApi!.listBans(page: page, perPage: perPage);
    } catch (e) {
      utdLog(() => '[UTDRoomController] listBans error: $e');
      return null;
    }
  }

  // ---------------------------------------------------------------------------
  // Role helpers (convenience wrappers around roleApi)
  // ---------------------------------------------------------------------------

  /// Changes [targetIdentity]'s [role]. Owner-only (the server enforces this and
  /// returns `403` for anyone else — gate the UI to the owner too).
  ///
  /// The actor is the local participant and the room is the current room.
  /// Returns the result on success; **throws** on REST error so the caller can
  /// map `403/404/409/422` to a user-facing message.
  Future<UTDRoleChangeResult> changeRole({
    required String targetIdentity,
    required String role,
  }) async {
    if (_roleApi == null) {
      throw StateError('initApi() must be called before changeRole()');
    }
    final roomName = _speakerRoomId;
    final actor = roomManager.localParticipant?.identity;
    if (roomName == null || actor == null) {
      throw StateError('Room/actor not ready for changeRole()');
    }
    final result = await _roleApi!.changeRole(
      roomName: roomName,
      targetIdentity: targetIdentity,
      actorIdentity: actor,
      role: role,
    );
    // Optimistic — the broadcast `_role_change` confirms shortly after.
    if (result.identity.isNotEmpty) {
      _registry.applyRoleOverlay(result.identity, result.role);
    }
    return result;
  }

  /// Lists participants holding [role] (paginated). Returns `null` on error.
  Future<UTDRoleListPage?> listByRole(
    String role, {
    int page = 1,
    int perPage = 20,
  }) async {
    if (_roleApi == null) return null;
    final roomName = _speakerRoomId;
    if (roomName == null) return null;
    try {
      return await _roleApi!.listByRole(
        roomName: roomName,
        role: role,
        page: page,
        perPage: perPage,
      );
    } catch (e) {
      utdLog(() => '[UTDRoomController] listByRole error: $e');
      return null;
    }
  }

  // ---------------------------------------------------------------------------
  // Invitation handling — full flow managed by the package
  // ---------------------------------------------------------------------------

  /// Fired exactly once when the LOCAL user is banned, from any source:
  /// - a `_banned` data message (richest: reason + expiry),
  /// - `DisconnectReason.participantRemoved` (fallback, reason unknown),
  /// - a token `403 User is banned` on (re)join.
  ///
  /// The [UTDLiveRoom] widget wires this internally to show the banned dialog
  /// and leave the room. De-duplicated via [_emitBanned].
  void Function(UTDBanNotice notice)? onBanned;

  /// Guards against firing [onBanned] more than once (e.g. the `_banned`
  /// message and the participant-removed disconnect that follows it).
  bool _banHandled = false;

  /// True once the engine removed this user because the service is suspended: the host leaving in the same moment must not also
  /// tell him "the live ended".
  bool _serviceSuspended = false;

  /// Routes the engine's ban, removal and takeover data messages to the single exit funnel ([_emitBanned]).
  void _wireSeatSignals() {
    // Route ban signals (data message + server removal) to the single funnel.
    seatController.onBanned =
        (data) => _emitBanned(UTDBanNotice.fromData(data));
    // The removal says nothing about WHY; the reason (`_removed`, `_banned`) travels in a data message on another path and can land a
    // moment after it. Wait a short grace for it before the "removed, reason unknown" fallback (the funnel keeps the first notice).
    roomManager.onParticipantRemoved = _scheduleRemovalFallback;
    // `_removed`: the host removed this user (a kick). Same funnel.
    // With `reason: service_suspended` the whole project was stopped: the notice says so ([UTDBanNotice.isServiceSuspended]).
    seatController.onRemoved = (data) => _emitBanned(UTDBanNotice.fromRemovedMessage(data));

    // Single-active-session takeover: a `_kicked` (`signed_in_elsewhere`) data
    // message rides the SAME exit funnel (de-duped via _banHandled), so the
    // participantRemoved that follows it won't double-fire as a ban. Arriving
    // first (reliable data, sent before removeParticipant) it shows the correct
    // "signed in on another device" message instead of a generic removal.
    seatController.onKicked =
        (data) => _emitBanned(UTDBanNotice.fromKicked(data['reason'] as String?));
  }

  /// Test seam: the same wiring [connect] does, without a connection.
  @visibleForTesting
  void debugWireSeatSignals() => _wireSeatSignals();

  /// Test seam: the funnel every removal goes through.
  @visibleForTesting
  void debugEmitBanned(UTDBanNotice notice) => _emitBanned(notice);

  /// Test seam: the funnel of "the live ended".
  @visibleForTesting
  void debugEmitLiveEnded() => _emitLiveEnded();

  void _emitBanned(UTDBanNotice notice) {
    // Removed by the server (ban, or signed in on another device). Coming back
    // would fight a decision made about this user, so recovery stops.
    _rejoinStopped = true;
    if (notice.isServiceSuspended) _serviceSuspended = true;
    if (_banHandled) return;
    _banHandled = true;
    onBanned?.call(notice);
  }

  /// Fired exactly once on a NON-host client when the host leaves the room (the
  /// live is over), from either source:
  /// - the host's `_live_ended` data broadcast (instant), or
  /// - the host's [ParticipantDisconnectedEvent] (guaranteed fallback).
  ///
  /// The [UTDLiveRoom] widget wires this internally to show the "live ended"
  /// dialog and leave the room. De-duplicated via [_emitLiveEnded].
  void Function()? onLiveEnded;

  /// Guards against firing [onLiveEnded] more than once (the broadcast and the
  /// host-disconnect event that follows it).
  bool _liveEndedHandled = false;

  /// How long viewers wait for a disconnected host to come back before the
  /// live is declared over. Matches the reconnection handler's force-exit
  /// window so a host-side network recovery fits inside it.
  static const Duration hostDisconnectGrace = Duration(seconds: 60);

  /// Pending "host disconnected" grace countdown; cancelled when the host
  /// rejoins, when the live ends explicitly, or on dispose.
  Timer? _hostDisconnectGraceTimer;

  void _emitLiveEnded() {
    // The host never ends its own live via this funnel — leaving is the normal
    // exit flow for the host.
    if (isLocalHost || _liveEndedHandled || _serviceSuspended) return;
    _liveEndedHandled = true;
    _hostDisconnectGraceTimer?.cancel();
    _hostDisconnectGraceTimer = null;
    onLiveEnded?.call();
  }

  /// Surfaces a token `403 User is banned` as a ban notice. Called by the
  /// widget when [requestToken] throws [UTDBannedException].
  void notifyBannedFromToken() {
    _emitBanned(const UTDBanNotice.fromTokenForbidden());
  }

  /// Navigator key for showing default dialogs (ban / live-ended) when the
  /// widget is not mounted (e.g. minimized). Set by the app if using them.
  GlobalKey<NavigatorState>? navigatorKey;

  /// Fired when the local user's publish permission flips. On the stage a guest
  /// is promoted by the host (no accept/decline handshake): the engine grants
  /// publish → [UTDMediaController.canPublish] becomes true → go live (mic +
  /// camera both on). Demotion is handled by [_onSeatsChangedLocalDemotion].
  /// The host runs its own go-live flow, so it is excluded here.
  void _onCanPublishChanged() {
    if (_disposed || isLocalHost) return;
    if (mediaController.canPublish.value) {
      seatController.localStageRequested.value = false;
      _enableGuestMedia();
    }
  }

  /// Removes every guest from the stage. Used when the host ends the broadcast
  /// so the next one starts empty. Removals run concurrently and never block
  /// the exit — the engine's participant-left cleanup is the backstop.
  Future<void> _clearStage() async {
    final guests = seatController.seats.value
        .map((s) => s.occupantUserId)
        .whereType<String>()
        .where((id) => id != hostIdentity)
        .toList();
    if (guests.isEmpty) return;
    try {
      await Future.wait(guests.map(seatController.removeFromStage));
    } catch (_) {}
  }

  /// Whether the local user currently holds a stage tile. Publish permission is
  /// the authoritative signal (the engine grants it exactly to stage members).
  bool get _isLocalOnStage => mediaController.canPublish.value;

  /// Enables the guest's mic + camera — the locked "camera + mic both on"
  /// default for a co-publisher going live. The media controller swallows errors.
  Future<void> _enableGuestMedia() async {
    await mediaController.setMicrophoneEnabled(true);
    await mediaController.setCameraEnabled(true);
    // Publishing re-applied the engine's audio config — re-assert media-mode
    // routing so the new co-publisher stays on the media profile.
    await mediaController.applyBluetoothAudioRouting();
  }

  /// How long a removal with no reason waits for the data message that names it (`_removed`, `_banned`) before it is shown as the
  /// "removed, reason unknown" fallback. Short on purpose: the user is already out of the room.
  Duration removalReasonGrace = const Duration(milliseconds: 1500);

  void _scheduleRemovalFallback() {
    _removalFallback?.cancel();
    _removalFallback = Timer(removalReasonGrace, () {
      _removalFallback = null;
      if (!_disposed) _emitBanned(const UTDBanNotice.fromDisconnect());
    });
  }

  /// Test seam: the removal with no reason, as the media connection reports it.
  @visibleForTesting
  void debugRemovedByServerWithoutReason() => _scheduleRemovalFallback();

  /// Test seams: how many times the index was seeded, and whether the role seeder listens to the claims of the index (both must hold after a connect).
  @visibleForTesting
  int debugSeedCalls = 0;

  @visibleForTesting
  bool get debugRoleSeederListening => _registry.onRoleClaim != null;

  /// The pending "removed, reason unknown" fallback; [leave] and [dispose] cancel it (a user who has left must never be told he was banned).
  Timer? _removalFallback;

  bool _disposed = false;

  void dispose() {
    if (_disposed) return;
    _disposed = true;
    _removalFallback?.cancel();
    _removalFallback = null;
    _rejoinStopped = true;
    if (_autoRejoinListener != null) {
      roomManager.connectionState.removeListener(_autoRejoinListener!);
      _autoRejoinListener = null;
    }
    _roleSeeder.stop();
    _qualityReporter?.stop();
    _qualityReporter = null;
    _tokenRefresher?.dispose();
    _tokenRefresher = null;
    _unregisterLifecycleWatcher();
    _stopForeground();
    pip.isInPip.removeListener(_onPipChangedForBackgroundVideo);
    if (_activeController == this) _activeController = null;
    utdLog(() => 
        '🚪 [EXIT] UTDRoomController.dispose() — releasing all resources...');

    _speakingPollTimer?.cancel();
    _speakingPollTimer = null;
    _hostDisconnectGraceTimer?.cancel();
    _hostDisconnectGraceTimer = null;
    mediaController.canPublish.removeListener(_onCanPublishChanged);
    _participantJoinedSub?.cancel();
    _participantLeftSub?.cancel();
    _participantAttributesChangedSub?.cancel();
    _participantMetadataChangedSub?.cancel();
    _activeSpeakersSub?.cancel();
    _participantsController.close();
    _roleChangeController.close();
    onRoleChanged = null;
    _registry.clear();
    pip.dispose();
    activeSpeakers.dispose();
    mutedParticipants.dispose();
    cameraOnParticipants.dispose();
    participantRolesNotifier.dispose();
    seatController.seats.removeListener(_onSeatsChangedLocalDemotion);
    seatController.dispose();
    mediaController.dispose();
    chatController.dispose();
    chatBanned.dispose();
    pkController?.dispose();
    pkController = null;
    _pkApi = null;
    roomManager.dispose();
    _engineClient?.dispose();
    _engineClient = null;
    _stageApi = null;
    _banApi = null;
    _participantApi = null;
    onBanned = null;
    onLiveEnded = null;
    utdLog(() => 
        '🚪 [EXIT] UTDRoomController.dispose() — done, all resources released');
  }
}

/// Minimal [WidgetsBindingObserver] that forwards every lifecycle transition
/// to the controller. Owned by [UTDRoomController] (not the room widget) so
/// background video pausing keeps working while the room is minimized — the
/// widget is disposed in that state, the controller lives on.
class _UTDAppLifecycleWatcher with WidgetsBindingObserver {
  _UTDAppLifecycleWatcher(this.onStateChanged);

  final void Function(AppLifecycleState state) onStateChanged;

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    onStateChanged(state);
  }
}

/// Why an accepted stage invitation did not put the user on stage.
enum UTDStageInvitationFailure {
  /// The host-chosen window closed, or the invitation was already resolved.
  expired,

  /// The engine refused the promotion (already on stage, stage unavailable).
  unavailable,

  /// Anything else (network, room torn down mid-accept).
  unknown,
}

/// The join options of the last [UTDRoomController.connect], so a
/// re-established session lands in the same room with the same setup.
class _UTDJoinRequest {
  const _UTDJoinRequest({
    required this.roomName,
    required this.enableMicOnJoin,
    required this.useSpeaker,
    required this.userAttributes,
  });

  final String? roomName;
  final bool enableMicOnJoin;
  final bool useSpeaker;
  final Map<String, String> userAttributes;
}

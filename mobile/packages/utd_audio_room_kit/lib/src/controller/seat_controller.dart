import 'dart:async';
import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/widgets.dart' show AppLifecycleState, WidgetsBinding;
import 'package:permission_handler/permission_handler.dart';
import 'package:utd_stream_sdk/utd_stream_sdk.dart' as sdk;

import '../api/seat_api.dart';
import '../core/constants.dart';
import '../core/error_catalog.dart' show UTDErrorCode;
import '../core/permission_prompt.dart';
import '../core/identity_keys.dart';
import '../core/room_manager.dart';
import '../core/seat_failure.dart' show utdMayPromptForPermission;
import '../models/seat_model.dart';
import 'seat_error.dart';
import 'sdk_connection_view.dart';
import '../core/log.dart';

/// Manages seat state for the audio room.
///
/// **Architecture (per UIKit Developer Guide):**
/// - All seat mutations go through the REST API (UTD Stream Engine).
/// - The backend pushes `_seat_update` data messages after every change.
/// - This controller updates local state ONLY from `_seat_update` or
///   room metadata `_seats` — never from local optimistic updates.
///
/// Two sources of truth:
/// 1. **Room metadata (`_seats`)** — read on join & reconnect.
/// 2. **Data messages (`_seat_update`)** — real-time updates while connected.
class UTDSeatController {
  static const _tag = '[UTDSeatController]';

  /// Cosmetic attribute keys that the seat avatar renders. Unlike other seat
  /// fields, these are NOT server-moderated — the backend only ever *reads*
  /// them — so a participant's own latest live-published value is authoritative
  /// over the (possibly stale) `_seats` snapshot. This is what lets an avatar /
  /// frame change made mid-session repaint an already-occupied seat, and what
  /// lets a late joiner see the occupant's current cosmetics. See
  /// [_withLiveAttributes].
  ///
  /// NOT a hardcoded constant: it is seeded at runtime from the exact keys the
  /// app publishes as the local participant's attributes (the
  /// `userInRoomAttributes` map at connect, plus any later
  /// [UTDRoomController.updateSelfAttributes]) via [registerCosmeticKeys]. The
  /// app publishes ONLY cosmetics as participant attributes, so this can never
  /// drift from the app's cosmetic key set. Empty until the app registers its
  /// keys — in which case [_withLiveAttributes] falls back to blank-fill-only,
  /// the original safe behavior.
  final Set<String> _liveCosmeticKeys = <String>{};

  /// Register the keys the app publishes as the local participant's cosmetic
  /// attributes so [_withLiveAttributes] treats them as live-authoritative.
  /// Called by [UTDRoomController] with `userInRoomAttributes.keys` at connect
  /// and with the delta on every `updateSelfAttributes`. Union (never resets),
  /// so the set only ever grows to cover every cosmetic the app has published.
  void registerCosmeticKeys(Iterable<String> keys) {
    _liveCosmeticKeys.addAll(keys.where((k) => k.isNotEmpty));
  }

  final UTDRoomManager _roomManager;
  StreamSubscription<Map<String, dynamic>>? _dataSub;

  /// The UTD Seat API client — set via [setSeatApi].
  UTDSeatApi? _seatApi;

  /// The RTC room name — needed for API calls.
  String? _roomId;

  /// Exposes the room ID for use by UTDRoomController speaker helpers.
  String? get roomId => _roomId;

  /// Subscription to room metadata changes (live _seats sync).
  StreamSubscription<String>? _metadataSub;

  /// Subscription to live participant-attribute changes (blank-seat repair).
  StreamSubscription<dynamic>? _attrsSub;

  /// Per-identity cosmetic overrides applied WITHOUT waiting for an RTC echo.
  /// Keyed by participant identity → the cosmetic keys that participant
  /// published mid-session (avatar/frame/name/…). Overlaid on the live
  /// participant map in [_liveParticipantInfo] for BOTH:
  ///   - the LOCAL user — Utdm's setAttributes does not update
  ///     `localParticipant.attributes` until/unless the SFU echoes the change
  ///     back, which it does not reliably do; and
  ///   - REMOTE users — the change arrives over the reliable `_cosmetic_update`
  ///     data message (the participant-attribute fan-out to present peers is NOT
  ///     relied upon — it is as unreliable as the sender echo).
  /// So a subsequent `_seats` reapply cannot revert the seat to the stale
  /// published values. Empty values ARE stored, so clearing an attribute
  /// (setting it to '') authoritatively blanks a stale non-empty seat value. Cleared for a
  /// participant when they leave, and entirely on teardown. See
  /// [applyCosmeticOverride].
  final Map<String, Map<String, String>> _cosmeticOverrides =
      <String, Map<String, String>>{};


  UTDSeatController(this._roomManager) {
    // The seat grid, its order guard and the re-read after a reconnect are the SDK's [sdk.UTDRoomState]; the kit keeps what is
    // its own on top: the occupant enrichment, the callbacks, the actions.
    _state = sdk.UTDRoomState(
      room: _roomManager.session,
      handler: () => null,
      fetchSeats: () async {
        final api = _seatApi;
        final id = _roomId;
        if (api == null || id == null) return const sdk.UTDSeatGrid.empty();
        try {
          return sdk.UTDSeatGrid.fromJson(await api.getSeats(roomId: id));
        } on DioException catch (e) {
          throw sdk.utdStreamExceptionFromDio(e);
        }
      },
      wireSyncHooks: false,
      handleRemovals: false,
      seedOnConnect: false,
    );
    _state.seats.addListener(_onGrid);
  }

  late final sdk.UTDRoomState _state;

  /// How long [takeSeat] / [moveSeat] wait for a connecting or reconnecting
  /// session before returning `false` with [UTDSeatErrorCode.connecting].
  /// Defaults to [UTDConstants.seatConnectWait] (8 s).
  Duration connectWait = UTDConstants.seatConnectWait;

  /// Why the last [takeSeat] / [moveSeat] returned `false` because of the
  /// connection (not because the engine refused): `null` when it was not
  /// that, or when the last call succeeded. Cleared at the start of every
  /// take / move. Additive — the methods still return `Future<bool>`.
  ValueNotifier<UTDSeatError?> get lastSeatError => _actions.error;

  /// Delays between the repeats of a seat request that got no answer or a
  /// transient 5xx. The request is sent again with the SAME `Idempotency-Key`,
  /// so the engine can recognise it. Empty = no repeat. Defaults to
  /// [UTDConstants.seatRetryDelays].
  List<Duration> retryDelays = UTDConstants.seatRetryDelays;

  /// The longest a take / move may spend repeating itself, counted from its
  /// first send. A person is waiting on this call.
  Duration retryBudget = UTDConstants.seatRetryBudget;

  /// After a take succeeded: how long to wait for the media server to say the
  /// local user may publish before asking the engine to write it again.
  Duration publishGrace = UTDConstants.seatPublishGrace;

  /// How long to wait for the permission after each "re-assert" request.
  Duration reassertWait = UTDConstants.seatReassertWait;

  /// How many times the engine is asked to re-assert before the kit reports
  /// [UTDSeatErrorCode.permissionsPending].
  int reassertMaxAttempts = UTDConstants.seatReassertMaxAttempts;

  /// After reporting [UTDSeatErrorCode.permissionsPending]: how long the kit
  /// keeps watching, so the error clears on its own when the permission lands.
  Duration publishLateGrace = UTDConstants.seatPublishLateGrace;

  /// Poll interval of the permission watcher.
  Duration publishPoll = const Duration(milliseconds: 250);

  /// Whether the local user may publish, as the media server last told us.
  /// `null` means "no session to ask" (the check is then skipped). Tests
  /// replace it.
  @visibleForTesting
  bool? Function()? canPublishProbe;

  bool? _canPublishNow() {
    final probe = canPublishProbe;
    if (probe != null) return probe();
    final lp = _roomManager.localParticipant;
    if (lp == null) return null;
    return lp.permissions.canPublish;
  }

  /// The app lifecycle state, `null` when the binding does not know it.
  @visibleForTesting
  AppLifecycleState? Function()? lifecycleProbe;

  AppLifecycleState? _lifecycleNow() {
    final probe = lifecycleProbe;
    if (probe != null) return probe();
    try {
      return WidgetsBinding.instance.lifecycleState;
    } catch (_) {
      return null;
    }
  }

  /// Test seam only: replaces the whole permission step of a take, to see WHEN it runs. Apps use
  /// [requestPermission].
  @visibleForTesting
  Future<void> Function()? permissionRequester;

  /// Called with the code of an error the KIT raises (not the engine): `mic_permission_denied` when the user refused the microphone and the
  /// seat take was not sent. The widget forwards it to `onError`. The reason is also on [lastSeatError].
  void Function(String code)? onKitError;

  /// How the kit asks the user for the microphone (and, on Android, Bluetooth) permission when they take a seat.
  /// `null` (the default): the kit calls `permission_handler` itself, one request at a time. Set it when your app routes
  /// its permission dialogs through one queue, so the kit's requests wait in it instead of colliding with yours (see
  /// [UTDPermissionRequester]). The widget sets it from `UTDAudioRoomConfig.requestPermission`.
  UTDPermissionRequester? requestPermission;

  /// True while a host/admin mute (`_force_mute`) holds on the local user. Such
  /// a seat is granted WITHOUT publish rights on purpose, so a missing publish
  /// permission is then expected, not a failure to report or re-assert.
  @visibleForTesting
  bool localForceMuted = false;

  /// First send timeout of a take / move / leave (see `UTDSeatPolicy.firstSendTimeout`).
  Duration firstSendTimeout = UTDConstants.seatFirstSendTimeout;

  /// The clock the retry budget reads. Tests replace it.
  @visibleForTesting
  DateTime Function()? clock;

  /// The identity the seat actions in flight act for (set by take / move / leave).
  String? _actingUserId;

  /// The seat actions of the SDK (S-07): the reasons, the safe repeats with one `Idempotency-Key`, the connection
  /// gate, "already there is success", and the publish check after a take (re-assert, then `permissions_pending`).
  /// The kit keeps its own HTTP stack and hands it over as a transport.
  late final sdk.UTDSeatActions _actions = sdk.UTDSeatActions(
    transport: _KitSeatTransport(this),
    connection: SdkConnectionView(_roomManager.connectionState),
    syncSeats: _fetchSeatsFromApiOnce,
    isSeated: () {
      final me = _actingUserId;
      return me != null && seats.value.any((s) => s.occupantUserId == me);
    },
    canPublish: _canPublishNow,
    mutedOnPurpose: () {
      final me = _actingUserId;
      return localForceMuted ||
          (me != null && seats.value.any((s) => s.occupantUserId == me && s.isMuted));
    },
    now: () => (clock ?? DateTime.now)(),
  );

  final Map<String, Future<bool>> _inFlight = <String, Future<bool>>{};

  /// A double tap is ONE call: a second take / move of the same thing made while the first is running gets the
  /// same future, so the caller sees one result. (The SDK's actions do the same one level down.)
  Future<bool> _singleFlight(String key, Future<bool> Function() run) {
    final existing = _inFlight[key];
    if (existing != null) return existing;
    final f = run();
    _inFlight[key] = f;
    f.whenComplete(() {
      if (identical(_inFlight[key], f)) _inFlight.remove(key);
    }).ignore();
    return f;
  }

  /// Pushes the (public, replaceable) timing fields into the SDK policy before every action.
  void _syncPolicy() {
    _actions.policy = sdk.UTDSeatPolicy(
      connectWait: connectWait,
      retryDelays: retryDelays,
      retryBudget: retryBudget,
      firstSendTimeout: firstSendTimeout,
      publishGrace: publishGrace,
      reassertWait: reassertWait,
      reassertMaxAttempts: reassertMaxAttempts,
      publishLateGrace: publishLateGrace,
      publishPoll: publishPoll,
    );
  }

  /// A seat action that is one send (lock, kick, mute, ...): the reason is published on [lastSeatError].
  Future<Map<String, dynamic>> _oneSend(Future<Map<String, dynamic>> Function() call) => _actions.run(() async {
        try {
          return await call();
        } on DioException catch (e) {
          throw sdk.utdStreamExceptionFromDio(e);
        }
      });

  /// Configure the seat API and room name for backend calls.
  /// Must be called after `initApi` on [UTDRoomController].
  void setSeatApi(UTDSeatApi seatApi, String roomId) {
    // Revisions are per-room counters, so a different room starts from scratch —
    // otherwise the previous room's higher revision would reject every snapshot
    // of the new one and the grid would never render.
    if (roomId != _roomId) {
      _state.resetRevisions();
      _departed.clear();
      _actions.cancelPublishWatch();
    }
    _seatApi = seatApi;
    _roomId = roomId;
    utdLog(() => '$_tag setSeatApi configured for room: $roomId');
  }

  /// Test seam: the revision guard (the rule is the SDK's [sdk.UTDSeatRevisionGuard]: a different `room_epoch` is a new room, and
  /// the first snapshot after a reconnect is accepted whatever its `rev`; the token snapshot, GET /seats, the `_seats` metadata and
  /// each `_seat_update` do NOT arrive in order, so anything older than what is shown is dropped).
  @visibleForTesting
  // ignore: invalid_use_of_visible_for_testing_member
  sdk.UTDSeatRevisionGuard get debugRevisions => _state.debugRevisions;

  /// Called ONCE when the user held a seat before a connection drop and, after the session came back and the room state was read again
  /// (a light sync under 15 s, a full sync after), the seat is not theirs any more: the engine released it while the connection was down
  /// ([UTDSeatLostReason.released]) or someone else took it ([UTDSeatLostReason.taken]). `seatIndex` is the seat they held. When the
  /// engine still shows them on a seat (the same one, or another) nothing is called and the seat is simply shown again. The microphone is
  /// the app's call: a user without a seat cannot publish.
  void Function(UTDSeatLostReason reason, int seatIndex)? onSeatLost;

  int? _seatBeforeDrop;
  String? _identityBeforeDrop;

  int _seatOf(String identity) => seats.value.indexWhere((s) => s.occupantUserId == identity);

  void _onConnectionForSeatLoss() {
    if (_roomManager.connectionState.value != UTDConnectionState.reconnecting || _seatBeforeDrop != null) return;
    final me = _roomManager.localIdentity;
    if (me == null) return;
    final held = _seatOf(me);
    if (held < 0) return;
    _identityBeforeDrop = me;
    _seatBeforeDrop = held;
  }

  /// The user left the seat on purpose (or was removed from the room): nothing is "lost" when the session comes back.
  void _forgetSeatBeforeDrop() {
    _seatBeforeDrop = null;
    _identityBeforeDrop = null;
  }

  /// Runs after the room state was read again following a drop.
  void _checkSeatAfterReconnect() {
    final held = _seatBeforeDrop;
    final me = _identityBeforeDrop;
    if (held == null || me == null) return;
    _seatBeforeDrop = null;
    _identityBeforeDrop = null;
    if (_disposed) return;
    if (_seatOf(me) >= 0) return; // still on a seat (the same one, or another): shown again, nothing was lost
    final list = seats.value;
    final taken = held < list.length && list[held].occupantUserId != null;
    final reason = taken ? UTDSeatLostReason.taken : UTDSeatLostReason.released;
    utdLog(() => '$_tag seat $held lost after the reconnection: $reason');
    onSeatLost?.call(reason, held);
  }

  /// Reactive seat state list.
  final ValueNotifier<List<SeatState>> seats = ValueNotifier([]);

  /// Current seat mode — "free" or "request".
  final ValueNotifier<String> seatMode = ValueNotifier('free');

  /// Current room mode ID (e.g. "3", "5", "cinema").
  /// Distinct from seatMode ("free"/"request").
  final ValueNotifier<String?> modeId = ValueNotifier(null);

  /// Pending speaker requests (for host/admin UI).
  final ValueNotifier<List<SpeakerRequest>> pendingRequests = ValueNotifier([]);

  final StreamController<List<SeatState>> _occupiedSeatsController =
      StreamController<List<SeatState>>.broadcast();
  VoidCallback? _seatsListener;

  /// Stream of occupied seats — emits whenever the seat state changes.
  Stream<List<SeatState>> get occupiedSeatsStream =>
      _occupiedSeatsController.stream;

  /// Speaker request/invitation event streams for the UIKit to listen to.
  final StreamController<Map<String, dynamic>> _speakerEventController =
      StreamController<Map<String, dynamic>>.broadcast();

  /// Stream of speaker events (_speaker_request, _speaker_request_approved,
  /// _speaker_request_rejected, _speaker_invitation, etc.)
  Stream<Map<String, dynamic>> get speakerEventStream =>
      _speakerEventController.stream;

  /// Callback invoked when a `_speaker_invitation` event is received.
  /// Set this from the app layer to show the invitation dialog.
  /// The callback receives the full event data map.
  void Function(Map<String, dynamic> data)? onSpeakerInvitationReceived;

  /// Callback invoked when a `_speaker_invitation_accepted` event is received.
  void Function(Map<String, dynamic> data)? onSpeakerInvitationAccepted;

  /// Callback invoked when a `_speaker_invitation_declined` event is received.
  void Function(Map<String, dynamic> data)? onSpeakerInvitationDeclined;

  /// Callback invoked when a `_speaker_invitation_expired` event is received —
  /// the invitation's window closed with no answer. Delivered to the invitee
  /// AND the inviter.
  void Function(Map<String, dynamic> data)? onSpeakerInvitationExpired;

  /// Callback invoked when a `_speaker_request` event is received (for host/admin).
  void Function(Map<String, dynamic> data)? onSpeakerRequestReceived;

  /// Callback invoked when a `_speaker_request_approved` event is received.
  void Function(Map<String, dynamic> data)? onSpeakerRequestApproved;

  /// Callback invoked when a `_speaker_request_rejected` event is received.
  void Function(Map<String, dynamic> data)? onSpeakerRequestRejected;

  /// Callback invoked when a `_mode_change` event is received.
  void Function(Map<String, dynamic> data)? onModeChange;

  /// Callback invoked when a `_banned` event targets the local user.
  void Function(Map<String, dynamic> data)? onBanned;

  /// Callback invoked when a `_kicked` (`signed_in_elsewhere`) event targets the
  /// local user — the account started a session on another device (newest-wins).
  void Function(Map<String, dynamic> data)? onKicked;

  /// Callback invoked when a `_removed` event reaches the local user: the host or an admin removed him (`reason: kicked`, or
  /// `banned`). Sent just before the removal, so the reason is known when the disconnect lands.
  void Function(Map<String, dynamic> data)? onRemoved;

  /// Callback invoked when a `_role_change` event is received (for ANY user).
  /// Set by [UTDRoomController]; never filtered by identity here.
  void Function(Map<String, dynamic> data)? onRoleChanged;

  /// Callback invoked on a **live** `_chat_lock` data message (comments locked /
  /// unlocked). Distinct from [onChatLockMetadata] so the controller can announce
  /// only on the live toggle, not on the silent metadata sync.
  void Function(bool locked)? onChatLockEvent;

  /// Callback invoked on a `_force_mute` data message targeting the local user:
  /// `true` = a host/admin muted them (they may not self-unmute), `false` = a
  /// host/admin unmuted them (self-unmute restored). Delivered targeted, so it
  /// only fires on the affected user's device.
  void Function(bool muted)? onForceMuteEvent;

  /// Callback invoked when the room metadata's `chat_locked` is read — on join
  /// (initial state, covers a late joiner) and on every metadata change (a
  /// backstop for a missed `_chat_lock`). Carries no announcement.
  void Function(bool locked)? onChatLockMetadata;

  /// Invoked with the room metadata's `_chat_bans` (identity -> end or null) on join and on
  /// every room-metadata change: who the server has banned from writing.
  void Function(Object? bannedIds)? onChatBanMetadata;

  /// Invoked with the room metadata's `_chat_mutes` (a list of identities) on join and on every room-metadata change.
  void Function(Object? mutedIds)? onChatMuteMetadata;

  /// Invoked with each server frame `{"type":"_chat_mute","identity","muted","actor"}`.
  void Function(Map<String, dynamic> data)? onChatMuteFrame;

  /// Callback invoked when the room has been disconnected long enough (>60s)
  /// that the reconnection handler gives up. Set by [UTDRoomController] so the
  /// app can tear down the dead room and navigate away. Without this the user
  /// is stranded on a frozen room.
  void Function()? onForceExit;

  /// Internal handler for the full invitation flow — set by UTDRoomController.
  /// When set, `_speaker_invitation` events trigger `handleIncomingInvitation`
  /// on the controller, which manages accept/decline + takeSeat + mic.
  Future<void> Function(Map<String, dynamic> data)? _onInvitationHandler;

  /// Sets the invitation handler. Called by UTDRoomController after connect.
  void setInvitationHandler(
      Future<void> Function(Map<String, dynamic> data)? handler) {
    _onInvitationHandler = handler;
  }

  /// Current layout mode seat count.
  int _seatCount = 9;

  /// Monotonic counter bumped on every [_applyBackendSeatState]. Used by the
  /// awaited GET /seats paths to detect that a fresher real-time apply
  /// (`_seat_update` / metadata) landed during the await, so a stale GET result
  /// is not allowed to clobber newer state. (The backend payload carries no
  /// version field, so this is the best available ordering guard.)

  /// Room id the grid was pre-seeded for via [prepareSeats] — lets [initSeats]
  /// keep the pre-connect snapshot instead of resetting to empty seats (which
  /// would flash the grid blank between token receipt and the metadata read).
  String? _preparedRoomId;

  // ---------------------------------------------------------------------------
  // Initialization
  // ---------------------------------------------------------------------------

  /// Pre-connect seat priming (called after a successful token response, in
  /// parallel with the RTC dial): resets the grid for THIS room, then applies
  /// the engine-provided [snapshot] when the token response embedded one, or
  /// falls back to a GET /seats fetch. Marks the room as prepared so the
  /// [initSeats] call at connect time preserves this state instead of
  /// clobbering it back to empty seats.
  Future<void> prepareSeats({
    required int seatCount,
    Map<String, dynamic>? snapshot,
  }) async {
    if (_disposed) return;
    // The reset IS an apply-ordering event: bump the generation so any
    // in-flight generation-guarded apply captured in the PREVIOUS room (e.g.
    // a takeSeat response whose broadcast died with the old RTC session)
    // fails its guard instead of contaminating the new room's grid.
    _state.invalidatePending();
    _seatCount = seatCount;
    // Fresh empty grid for THIS room — never carry a previous room's
    // occupants across a room switch.
    seats.value = List.generate(seatCount, (i) => SeatState(index: i));
    _preparedRoomId = _roomId;

    if (snapshot != null) {
      utdLog(() => '$_tag prepareSeats — applying token-embedded snapshot');
      _applyBackendSeatState(snapshot);
      return;
    }
    if (_seatApi == null || _roomId == null) return;
    final gen = _state.seatGen;
    try {
      final data = await _seatApi!.getSeats(roomId: _roomId!);
      // Skip if a fresher apply (metadata read at connect / _seat_update)
      // landed during the await.
      if (!_disposed && _state.seatGen == gen) {
        _applyBackendSeatState(data);
        utdLog(() => '$_tag prepareSeats — pre-connect GET /seats applied');
      }
    } catch (e) {
      utdLog(() => '$_tag prepareSeats — pre-connect GET /seats failed: $e');
    }
  }

  /// Initialize seats for a given layout mode.
  /// Seats are populated from room metadata (`_seats`) automatically.
  void initSeats(int seatCount) {
    utdLog(() => '$_tag initSeats(seatCount: $seatCount)');
    // A new session starts with nobody banned from writing: this controller may be reused for another
    // room, and the list is read again from THAT room's metadata below (null = the key is not there).
    // Without it room A's list, and the local user's own flag, would follow him into room B.
    onChatBanMetadata?.call(null);
    // When prepareSeats already seeded THIS room's grid (pre-connect snapshot
    // racing the RTC dial), keep it — resetting would blank the seats the
    // user is already looking at; the metadata read below still applies any
    // fresher state. A prepare for a DIFFERENT room (or none) resets as
    // before.
    final prepared = _preparedRoomId != null && _preparedRoomId == _roomId;
    _preparedRoomId = null;
    if (prepared && seats.value.isNotEmpty) {
      _seatCount = seats.value.length;
    } else {
      _seatCount = seatCount;
      seats.value = List.generate(seatCount, (i) => SeatState(index: i));
    }
    _seatsListener = () {
      if (_disposed) return;
      final occupied = seats.value.where((s) => s.isOccupied).toList();
      _occupiedSeatsController.add(occupied);
    };
    seats.addListener(_seatsListener!);
    _listenToBackendMessages();
    _listenToRoomMetadataChanges();
    _listenToLiveAttributeChanges();
    _initReconnectionHandler();

    // Read initial seat state from room metadata
    _readRoomMetadataSeats();

    utdLog(() => 
        '$_tag initSeats complete — ${seats.value.length} seats created');
  }

  // ---------------------------------------------------------------------------
  // Read seat state from Room Metadata (_seats)
  // ---------------------------------------------------------------------------

  /// Reads `_seats` from room metadata and applies it to local state.
  /// Called on join and reconnect.
  void _readRoomMetadataSeats() {
    if (!_roomManager.hasRoom) {
      utdLog(() => '$_tag _readRoomMetadataSeats — room is null, skipping');
      return;
    }

    final metadataStr = _roomManager.roomMetadata;
    if (metadataStr == null || metadataStr.isEmpty) {
      utdLog(() => 
          '$_tag _readRoomMetadataSeats — no room metadata, falling back to GET /seats');
      _fetchSeatsFromApiOnce();
      return;
    }

    try {
      final meta = jsonDecode(metadataStr) as Map<String, dynamic>;
      // Comment-lock initial state — read regardless of whether `_seats` is
      // present (covers a late joiner who connects while comments are locked).
      onChatLockMetadata?.call(meta['chat_locked'] == true);
      onChatBanMetadata?.call(meta['_chat_bans']);
      onChatMuteMetadata?.call(meta['_chat_mutes']);
      final seatsData = meta['_seats'] as Map<String, dynamic>?;
      if (seatsData != null) {
        // Payload logged in debug only: stringifying the full seat map on the
        // UI isolate (debugPrint runs in release too) janks the first paint.
        if (kDebugMode) {
          utdLog(() => 
              '$_tag _readRoomMetadataSeats — found _seats in metadata: $seatsData');
        }
        _applyBackendSeatState(seatsData);
      } else {
        utdLog(() => 
            '$_tag _readRoomMetadataSeats — no _seats in metadata, falling back to GET /seats');
        _fetchSeatsFromApiOnce();
      }
    } catch (e) {
      utdLog(() => '$_tag _readRoomMetadataSeats — parse error: $e');
      _fetchSeatsFromApiOnce();
    }
  }

  /// One-time fallback: fetches seat state from GET /seats API.
  /// Called only when room metadata is null/empty on first join.
  Future<void> _fetchSeatsFromApiOnce() async {
    if (_seatApi == null || _roomId == null) {
      utdLog(() => '$_tag _fetchSeatsFromApiOnce — API not configured, skipping');
      return;
    }

    try {
      utdLog(() => 
          '$_tag _fetchSeatsFromApiOnce — fetching seats via GET /seats');
      final gen = _state.seatGen;
      final data = await _seatApi!.getSeats(roomId: _roomId!);
      // Skip if a real-time _seat_update / metadata apply already landed during
      // the await (it is fresher than this one-time fallback fetch).
      if (_state.seatGen == gen) {
        _applyBackendSeatState(data);
        utdLog(() => '$_tag _fetchSeatsFromApiOnce — applied successfully');
      } else {
        utdLog(() => 
            '$_tag _fetchSeatsFromApiOnce — skipped (newer apply landed)');
      }
    } catch (e) {
      utdLog(() => '$_tag _fetchSeatsFromApiOnce — error: $e');
    }
  }

  /// Re-sync seats from room metadata. Call this on reconnect.
  void resyncFromMetadata() {
    utdLog(() => '$_tag resyncFromMetadata');
    _readRoomMetadataSeats();
  }

  // ---------------------------------------------------------------------------
  // Apply backend seat state (_seat_update or _seats metadata)
  // ---------------------------------------------------------------------------

  /// Applies a seat snapshot exactly as the live paths do (token prime, GET
  /// /seats, `_seat_update`, mutation responses all funnel here), so the
  /// ordering guard can be asserted without a live engine.
  @visibleForTesting
  void debugApplySeatState(Map<String, dynamic> data) =>
      _applyBackendSeatState(data);

  void _applyBackendSeatState(Map<String, dynamic> data) {
    // Reached through awaited async paths (reconnect full-sync, GET /seats fallback). If dispose() ran during the await gap the
    // notifiers are already disposed. Bail out.
    if (_disposed) return;
    // The order guard and the generation bump are the SDK state's; [_onGrid] runs when it accepts the snapshot.
    _state.applyGrid(sdk.UTDSeatGrid.fromJson(data));
  }

  /// A grid the SDK state accepted: mode, requests and the seat list, each seat enriched from the live participant.
  void _onGrid() {
    if (_disposed) return;
    final grid = _state.seats.value;
    final roomState = _gridToRoomState(grid);

    // Ordering guard: drop a snapshot older than the one already applied. Equal
    // revisions are applied — two concurrent server syncs report the same value
    // and carry equivalent state, so rejecting them would drop real updates.
    // A snapshot with no revision is from an older engine: apply it, since the
    // guard must never make this kit worse against a backend that predates it.
    utdLog(() => 
        '$_tag grid applied — count: ${roomState.count}, mode: ${roomState.mode}, '
        'seats: ${roomState.seats.length}, requests: ${roomState.requests.length}');

    // Update seat mode
    seatMode.value = roomState.mode;

    // Update mode ID if present
    if (roomState.modeId != null) {
      modeId.value = roomState.modeId;
    }

    // Update pending requests
    pendingRequests.value = roomState.requests;

    // Update seat count if changed
    if (roomState.count != _seatCount && roomState.count > 0) {
      _seatCount = roomState.count;
    }

    // Build new seat list from backend data
    final newSeats = List<SeatState>.generate(_seatCount, (i) {
      // Find matching seat from backend
      final backendSeat =
          roomState.seats.where((s) => s.index == i).firstOrNull;

      if (backendSeat != null) {
        // Backend attributes win, but blanks are repaired PER KEY: (a) from
        // the previous local state when the SAME user still occupies this
        // index, or held another seat a moment ago (a move) (a partial server payload — e.g. the DB fallback knows only
        // the avatar — must not strip a frame we already had), then (b) from
        // the occupant's LIVE RTC participant state, so seats never render
        // anonymous while the user is right there in the room. Never merged
        // across different occupants — a vacated-and-retaken seat must not
        // graft the previous occupant's identity onto the new one.
        var seat = backendSeat;
        if (seat.occupantUserId != null && _departed.contains(seat.occupantUserId)) {
          // he left the room: the seat is empty here (it keeps its lock and its reservation)
          return SeatState(index: i, isLocked: seat.isLocked, reservedFor: seat.reservedFor);
        }
        if (seat.occupantUserId != null) {
          // The seat he held before this snapshot: the same index (a partial payload) or ANOTHER index (he moved: the index changed, the
          // user did not, so his frame must come with him). A user holds one seat, so the first seat of his in the previous list is it.
          final previous = seats.value;
          SeatState? existing = i < previous.length ? previous[i] : null;
          if (existing == null || existing.occupantUserId != seat.occupantUserId) {
            existing = previous.where((p) => p.occupantUserId == seat.occupantUserId).firstOrNull;
          }
          if (existing != null &&
              existing.occupantUserId == seat.occupantUserId &&
              existing.attributes.isNotEmpty) {
            final merged = Map<String, String>.from(seat.attributes);
            var changed = false;
            existing.attributes.forEach((key, value) {
              if (value.isNotEmpty && (merged[key] ?? '').isEmpty) {
                merged[key] = value;
                changed = true;
              }
            });
            if (changed) seat = seat.copyWith(attributes: merged);
          }
          seat = _withLiveAttributes(seat);
        }
        return seat;
      }
      return SeatState(index: i);
    });

    // Only reassign (and thus notify -> rebuild the whole seat grid) when the
    // seat content actually changed. The backend pushes _seat_update frequently
    // and a fresh List instance always != the old one by identity, so without
    // this guard every redundant push rebuilt all SeatAvatarWidgets. SeatState
    // is Equatable, so listEquals compares by content.
    if (!listEquals(newSeats, seats.value)) {
      seats.value = newSeats;
    }
  }

  RoomSeatState _gridToRoomState(sdk.UTDSeatGrid g) => RoomSeatState(
        count: g.seatCount,
        mode: g.seatMode,
        modeId: g.modeId,
        seats: [
          for (final x in g.seats)
            SeatState(
              index: x.index,
              occupantUserId: x.identity,
              isLocked: x.locked,
              reservedFor: x.reservedFor,
              attributes: x.attributes,
            ),
        ],
        requests: [for (final r in g.requests) SpeakerRequest(id: r.id, identity: r.identity, createdAt: r.createdAt)],
      );

  /// Live name/attributes for a connected participant, or null when [identity]
  /// is not (yet) in the room.
  /// O(1) identity resolver supplied by the room controller from its participant
  /// index. Without it this falls back to scanning the whole remote list — once
  /// per occupied seat, so a 22-seat grid in a 300-person room cost ~6,600
  /// comparisons every time seat state was rebuilt.
  ({String name, Map<String, String> attributes})? Function(String identity)?
      participantResolver;

  ({String name, Map<String, String> attributes})? _liveParticipantInfo(
      String identity) {
    final resolver = participantResolver;
    if (resolver != null) return resolver(identity);

    // Fallback so this controller stays usable standalone (e.g. in tests).
    final local = _roomManager.localParticipant;
    if (local != null && local.identity == identity) {
      return (
        name: local.name,
        attributes: Map<String, String>.from(local.attributes),
      );
    }
    for (final p in _roomManager.remoteParticipants) {
      if (p.identity == identity) {
        return (
          name: p.name,
          attributes: Map<String, String>.from(p.attributes),
        );
      }
    }
    return null;
  }

  /// Fills occupant info (name/avatar/frame…) from the occupant's live RTC
  /// participant state. The `_seats` metadata is enriched server-side at the
  /// time of the LAST seat mutation — a failed lookup there, or a user who took
  /// a seat before their post-connect setAttributes landed, would otherwise
  /// render as an anonymous circle until the next mutation.
  ///
  /// Merge rule:
  /// - For [_liveCosmeticKeys] (avatar/frame/geometry/name/color): a non-empty
  ///   *live* value WINS over the `_seats` value. These are not server-moderated
  ///   (the backend only reads them), so the occupant's own latest published
  ///   value is authoritative — this is what makes a mid-session avatar/frame
  ///   change repaint an occupied seat and reach late joiners.
  /// - For every other key: backend wins; only blanks are filled from live.
  SeatState _withLiveAttributes(SeatState seat) {
    final occupant = seat.occupantUserId;
    if (occupant == null) return seat;
    final live = _liveParticipantInfo(occupant);
    if (live == null) return seat;
    final attrs = seat.attributes;
    final merged = Map<String, String>.from(attrs);
    var changed = false;
    // Name is a cosmetic key too, but historically filled from live.name (which
    // may live outside the attributes map on some participants) — keep that
    // source. Let a live value override a stale one ONLY when 'name' is a
    // registered cosmetic; otherwise blank-fill only, preserving the original
    // behavior when the app registers no keys.
    if (live.name.isNotEmpty) {
      final nameIsCosmetic = _liveCosmeticKeys.contains('name');
      final current = merged['name'] ?? '';
      final shouldApply = nameIsCosmetic ? current != live.name : current.isEmpty;
      if (shouldApply) {
        merged['name'] = live.name;
        changed = true;
      }
    }
    live.attributes.forEach((key, value) {
      if (value.isEmpty) return;
      final current = merged[key] ?? '';
      final isCosmetic = _liveCosmeticKeys.contains(key);
      // Cosmetic: live wins on any difference. Non-cosmetic: fill blanks only.
      final shouldApply = isCosmetic ? value != current : current.isEmpty;
      if (shouldApply) {
        merged[key] = value;
        changed = true;
      }
    });
    // Mid-session cosmetic override wins over BOTH the live attribute map and the
    // `_seats` snapshot. This is the authoritative source for a change made while
    // seated: the local user's own published values (never echoed back into
    // local.attributes) and remote users' values delivered over the reliable
    // `_cosmetic_update` data message (the attribute fan-out to present peers is
    // not relied upon). Empty values are honored, so clearing an attribute ('') clears a
    // stale non-empty seat value instead of leaving it.
    final override = _cosmeticOverrides[occupant];
    if (override != null) {
      override.forEach((key, value) {
        if ((merged[key] ?? '') != value) {
          merged[key] = value;
          changed = true;
        }
      });
    }
    if (!changed) return seat;
    return seat.copyWith(attributes: merged);
  }

  /// Re-runs the live-attribute fill for [identity]'s seat when their RTC
  /// attributes change (e.g. the unawaited post-connect setAttributes finally
  /// landed after they were already seated) — repairs blanks without waiting
  /// for the next seat mutation. Purely local enrichment: deliberately does
  /// NOT bump `_state.seatGen`.
  void _onLiveAttributesChanged(String identity) {
    if (_disposed) return;
    final current = seats.value;
    var changed = false;
    final updated = List<SeatState>.generate(current.length, (i) {
      final seat = current[i];
      if (seat.occupantUserId != identity) return seat;
      final enriched = _withLiveAttributes(seat);
      if (enriched != seat) changed = true;
      return enriched;
    });
    if (changed) seats.value = updated;
  }

  /// Optimistically merges freshly published cosmetic [attrs] onto [identity]'s
  /// occupied seat WITHOUT waiting for an RTC attribute echo, and repaints the
  /// seat now via the same merge path used for RTC echoes.
  ///
  /// Used for BOTH:
  ///   - the LOCAL user (from [UTDRoomController.updateSelfAttributes]) — Utdm's
  ///     `LocalParticipant.setAttributes` only sends the change to the SFU and
  ///     awaits an ack; it does NOT update `localParticipant.attributes`, and the
  ///     server does not reliably echo the change back to the sender; and
  ///   - REMOTE users (from a received `_cosmetic_update` data message) — the
  ///     participant-attribute fan-out to present peers is as unreliable as the
  ///     sender echo, so the reliable data channel is the authoritative transport
  ///     for a mid-session change to a currently-present occupant. Utdm's
  ///     attribute sync still covers LATE joiners.
  ///
  /// The override is recorded in [_cosmeticOverrides] so a later `_seats` reapply
  /// (which re-reads the still-stale participant attributes) cannot revert the
  /// seat — [_withLiveAttributes] overlays it. Empty values ARE recorded so an
  /// unequip authoritatively clears a stale value. Purely local; does NOT bump
  /// `_state.seatGen`.
  void applyCosmeticOverride(String identity, Map<String, String> attrs) {
    if (_disposed || identity.isEmpty || attrs.isEmpty) return;
    registerCosmeticKeys(attrs.keys);
    final bucket = _cosmeticOverrides.putIfAbsent(identity, () => {});
    attrs.forEach((k, v) {
      if (k.isNotEmpty) bucket[k] = v;
    });
    _onLiveAttributesChanged(identity);
  }

  /// People who left the room and whose seat the engine has not yet said is empty. A seat of one of them is shown empty whatever a
  /// snapshot says (a late `_seat_update`, sent before the engine saw the leave, still lists him). Cleared when he joins again, and
  /// on a new room.
  final Set<String> _departed = <String>{};

  /// A participant left the room: his seat empties on this screen at once (any seat: a mic seat or the owner's), without waiting for
  /// the engine's `_seat_update`, which can be late or lost. The local user is not touched: his own session ending is not a seat event.
  void onParticipantLeft(String identity) {
    clearCosmeticOverride(identity);
    if (_disposed || identity.isEmpty || identity == _roomManager.localIdentity) return;
    // while OUR connection restarts, the media client reports everybody as gone and then as back: that is not a leave
    if (_roomManager.connectionState.value == UTDConnectionState.reconnecting) return;
    // the same identity can already be back (a new session joined before the old one's leave arrived): then he is still in the room
    if (_roomManager.remoteParticipants.any((p) => p.identity == identity)) return;
    _departed.add(identity);
    if (_seatOf(identity) >= 0) _onGrid();
  }

  /// A participant joined the room: his seat is shown again as the engine says (the next snapshot, or the last one if it still has him).
  void onParticipantJoined(String identity) {
    if (_disposed || !_departed.remove(identity)) return;
    _onGrid();
  }

  /// Drops a departed participant's cosmetic override so it cannot outlive them
  /// (and so the map stays bounded). Called from the participant-left path.
  void clearCosmeticOverride(String identity) {
    _cosmeticOverrides.remove(identity);
  }

  // ---------------------------------------------------------------------------
  // API Operations — Call REST API, let _seat_update handle state
  // ---------------------------------------------------------------------------

  /// The host-seat fallback (`UTDAudioRoomConfig.autoSeatHost`): when [identity] sits nowhere yet, takes seat [index] if it is free, else
  /// the first free seat. A seat is free when nobody is on it, it is not locked and it is not reserved for somebody else (the engine reserves
  /// seat 0 for the owner of the room). Sends nothing when [identity] already has a seat or no seat is free. Returns whether the take went
  /// through.
  ///
  /// A host's token asks the engine to seat them (`host_seat`); an app server that does not forward that field leaves the host standing
  /// in their own room. This is the kit's answer to that.
  Future<bool> seatHostIfEmpty(int index, String identity) async {
    if (_disposed || identity.isEmpty || index < 0 || index >= seats.value.length) return false;
    if (_seatOf(identity) >= 0) return false;
    if (_isFreeFor(seats.value[index], identity)) return takeSeat(index, identity);
    return takeFirstFreeSeat(identity);
  }

  /// A seat [identity] could take now: nobody on it, not locked, not reserved for somebody else.
  static bool _isFreeFor(SeatState s, String identity) =>
      s.occupantUserId == null && !s.isLocked && (s.reservedFor == null || s.reservedFor == identity);

  /// The index of the first seat [identity] could take now, or -1 when there is none or [identity] already sits.
  int firstFreeSeatFor(String identity) {
    if (identity.isEmpty || _seatOf(identity) >= 0) return -1;
    return seats.value.indexWhere((s) => _isFreeFor(s, identity));
  }

  /// Puts [identity] on the first free seat ("Take the mic"). False when there is none, or the take failed.
  Future<bool> takeFirstFreeSeat(String identity) async {
    if (_disposed) return false;
    final index = firstFreeSeatFor(identity);
    return index >= 0 ? takeSeat(index, identity) : false;
  }

  /// User takes a seat at [index].
  /// Calls UTD Stream API — state update comes via `_seat_update`.
  ///
  /// One request in flight per (index, user): a second call made while the
  /// first is still waiting for the connection or for the engine gets the
  /// same future — and so the same result — instead of a second POST.
  /// The rules (reasons, repeats, the connection gate, the publish check) are
  /// the SDK's `UTDSeatActions`; the reason of a failure is on [lastSeatError].
  Future<bool> takeSeat(int index, String userId) =>
      _singleFlight('take:$_roomId:$index:$userId', () => _takeSeat(index, userId));

  Future<bool> _takeSeat(int index, String userId) async {
    utdLog(() => '$_tag takeSeat(index: $index, userId: $userId)');
    if (index < 0 || index >= _seatCount) {
      utdLog(() => '$_tag takeSeat REJECTED — index out of range (seatCount: $_seatCount)');
      return false;
    }
    if (_seatApi == null || _roomId == null) {
      utdLog(() => '$_tag takeSeat REJECTED — API not configured');
      return false;
    }
    _syncPolicy();
    _actingUserId = userId;
    final gen = _state.seatGen;
    final rid = _roomId!;
    try {
      final res = await _actions.take(index, beforeSend: () async {
        // Permission dialogs only AFTER the room is connected, and only in the foreground (see
        // [utdMayPromptForPermission]). They used to be raised first, before the connection wait, so a tap during
        // the connect paused the app in the middle of the media handshake: the room said CONNECTED and carried no
        // audio for minutes (2026-09-22). A skipped prompt costs nothing here: the seat is taken either way, and
        // publishing asks the OS for the microphone itself when it starts.
        if (utdMayPromptForPermission(
            isConnected: _roomManager.connectionState.value == UTDConnectionState.connected,
            lifecycle: _lifecycleNow())) {
          final seam = permissionRequester;
          if (seam != null) {
            await seam();
          } else if (!await _microphoneAllowsTake()) {
            return false; // the user refused the microphone: no seat without it (see _microphoneAllowsTake)
          }
        } else {
          utdLog(() => '$_tag takeSeat — permission prompt skipped (not connected, or app not in the foreground)');
        }
        // The prompt can take as long as the user needs; the room may have gone.
        return !(_disposed || _seatApi == null || _roomId == null);
      });
      if (res == null) return false;
      applyMutationResponse(res, gen: gen, roomId: rid);
      utdLog(() => '$_tag takeSeat — UTD API SUCCESS');
      return true;
    } on sdk.UTDStreamException catch (e) {
      utdLog(() => '$_tag takeSeat — UTD API ERROR: $e');
      // A room without a seat grid is not a failed tap: the app has to set the seats up. Say so on onError as well (4.0.4); before, only
      // lastSeatError carried it and an app that showed its own "could not take the seat" never knew why.
      if (e.seatError.code == sdk.UTDSeatErrorCode.noSeatGrid) onKitError?.call(UTDErrorCode.noSeatGrid);
      return false;
    }
  }


  /// The take needs the microphone: a seat nobody can speak from is a seat taken for nothing. So this WAITS for the user's answer, as long
  /// as the dialog is up (that is the user's own time), and answers false when they refused it, after saying so (`mic_permission_denied`
  /// on [lastSeatError] and [onKitError]); the take is then not sent. A request that merely FAILED (another dialog of the app was running)
  /// is not a refusal: the take goes on and the OS asks again when publishing starts, as in 3.16. Bluetooth (Android 12+, only for a paired
  /// headset) never holds the take: it is asked in parallel, and a refusal just leaves the sound on the phone's own speaker.
  Future<bool> _microphoneAllowsTake() async {
    final mic = await utdAskPermissionDetailed(Permission.microphone, requester: requestPermission, tag: _tag);
    if (defaultTargetPlatform == TargetPlatform.android) {
      unawaited(utdAskPermission(Permission.bluetoothConnect, requester: requestPermission, tag: _tag));
    }
    if (mic.decided && !mic.status.isGranted && !mic.status.isLimited) {
      utdLog(() => '$_tag takeSeat — the microphone permission was refused (${mic.status}): the seat is not taken');
      _actions.error.value = const sdk.UTDSeatError(
        UTDErrorCode.micPermissionDenied,
        'The microphone is needed to take a seat. Allow it in the app settings and try again.',
        'المايك مطلوب لتجلس على مقعد. اسمح به من إعدادات التطبيق ثم حاول مرة أخرى.',
        false,
      );
      onKitError?.call(UTDErrorCode.micPermissionDenied);
      return false;
    }
    return true;
  }

  /// Generation counter snapshot for [applyMutationResponse] callers outside
  /// this controller (invitation accept / request approve flows) — capture it
  /// BEFORE issuing the request.
  int get applyGeneration => _state.seatGen;

  /// Applies the enriched `state` snapshot newer engines return inline on seat
  /// mutation responses, so the actor's own UI updates one broadcast round
  /// trip earlier (the `_seat_update` broadcast still updates everyone else
  /// and remains authoritative). [gen] is the `_state.seatGen` captured
  /// before the request: if any backend apply landed during it — e.g. our own
  /// broadcast beat the response, or someone else's change did — the response
  /// snapshot is stale and is skipped. [roomId] is the room the request was
  /// issued against: a room switch during the await (prepareSeats/setSeatApi
  /// repointed the controller) also invalidates the response. Older engines
  /// send no `state`; this is then a no-op.
  void applyMutationResponse(
    Map<String, dynamic>? response, {
    required int gen,
    required String? roomId,
  }) {
    if (response == null || _disposed) return;
    if (gen != _state.seatGen) return;
    if (roomId == null || roomId != _roomId) return;
    final state = response['state'];
    if (state is Map<String, dynamic>) _applyBackendSeatState(state);
  }

  /// User leaves their current seat.
  /// Calls UTD Stream API — state update comes via `_seat_update`.
  /// "Not seated" is the goal state, not a failure (the SDK resyncs and says true).
  Future<bool> leaveSeat(String userId) async {
    utdLog(() => '$_tag leaveSeat(userId: $userId)');
    if (_seatApi == null || _roomId == null) {
      utdLog(() => '$_tag leaveSeat REJECTED — API not configured');
      return false;
    }
    _syncPolicy();
    _actingUserId = userId;
    try {
      await _actions.leave();
      utdLog(() => '$_tag leaveSeat — UTD API SUCCESS');
      _forgetSeatBeforeDrop();
      return true;
    } on sdk.UTDStreamException catch (e) {
      utdLog(() => '$_tag leaveSeat — UTD API ERROR: $e');
      return false;
    }
  }

  /// Move to another seat (atomic operation).
  /// Calls UTD Stream API — state update comes via `_seat_update`.
  /// Same single-flight rule as [takeSeat]. "Already on this seat" is success.
  Future<bool> moveSeat(String userId, int targetSeat) =>
      _singleFlight('move:$_roomId:$userId:$targetSeat', () => _moveSeat(userId, targetSeat));

  Future<bool> _moveSeat(String userId, int targetSeat) async {
    utdLog(() => '$_tag moveSeat(userId: $userId, targetSeat: $targetSeat)');
    if (_seatApi == null || _roomId == null) {
      utdLog(() => '$_tag moveSeat REJECTED — API not configured');
      return false;
    }
    _syncPolicy();
    _actingUserId = userId;
    final gen = _state.seatGen;
    final rid = _roomId!;
    try {
      final res = await _actions.move(targetSeat);
      applyMutationResponse(res, gen: gen, roomId: rid);
      utdLog(() => '$_tag moveSeat — UTD API SUCCESS');
      return true;
    } on sdk.UTDStreamException catch (e) {
      utdLog(() => '$_tag moveSeat — UTD API ERROR: $e');
      return false;
    }
  }


  /// Admin locks a seat at [index].
  /// Calls UTD Stream API — state update comes via `_seat_update`.
  /// Locks every lockable seat at once (host/admin). Occupied seats are left
  /// alone (their speakers stay up), already-locked seats are not re-locked,
  /// and the reserved host seat is never touched — all enforced server-side
  /// in one atomic write with a single `_seat_update` broadcast. Returns the
  /// number of seats that were actually locked, or `null` on failure.
  Future<int?> lockAllSeats({required String identity}) =>
      _batchLock('lock-all', identity);

  /// Unlocks every locked seat at once (host/admin). Open seats are
  /// untouched. Returns the number of seats unlocked, or `null` on failure.
  Future<int?> unlockAllSeats({required String identity}) =>
      _batchLock('unlock-all', identity);

  Future<int?> _batchLock(String op, String identity) async {
    utdLog(() => '$_tag $op(identity: $identity)');
    if (_seatApi == null || _roomId == null) return null;
    try {
      final gen = _state.seatGen;
      final rid = _roomId!;
      final res = op == 'lock-all'
          ? await _seatApi!.lockAllSeats(roomId: rid, identity: identity)
          : await _seatApi!.unlockAllSeats(roomId: rid, identity: identity);
      applyMutationResponse(res, gen: gen, roomId: rid);
      final count =
          (res[op == 'lock-all' ? 'locked_count' : 'unlocked_count'] as num?)
              ?.toInt();
      utdLog(() => '$_tag $op — UTD API SUCCESS ($count seats)');
      return count ?? 0;
    } catch (e) {
      utdLog(() => '$_tag $op — UTD API ERROR: $e');
      return null;
    }
  }

  Future<bool> lockSeat(int index, {required String identity}) async {
    utdLog(() => '$_tag lockSeat(index: $index, identity: $identity)');

    if (_seatApi == null || _roomId == null) {
      utdLog(() => '$_tag lockSeat REJECTED — API not configured');
      return false;
    }

    try {
      utdLog(() => '$_tag lockSeat — calling UTD API: POST /seats/$index/lock');
      final gen = _state.seatGen;
      final rid = _roomId!;
      final res = await _oneSend(() => _seatApi!.lockSeat(roomId: rid,
        seatIndex: index,
        identity: identity,
      ));
      applyMutationResponse(res, gen: gen, roomId: rid);
      utdLog(() => '$_tag lockSeat — UTD API SUCCESS');
      return true;
    } catch (e) {
      utdLog(() => '$_tag lockSeat — UTD API ERROR: $e');
      return false;
    }
  }

  /// Admin unlocks a seat at [index].
  /// Calls UTD Stream API — state update comes via `_seat_update`.
  Future<bool> unlockSeat(int index, {required String identity}) async {
    utdLog(() => '$_tag unlockSeat(index: $index, identity: $identity)');

    if (_seatApi == null || _roomId == null) {
      utdLog(() => '$_tag unlockSeat REJECTED — API not configured');
      return false;
    }

    try {
      utdLog(() => 
          '$_tag unlockSeat — calling UTD API: POST /seats/$index/unlock');
      final gen = _state.seatGen;
      final rid = _roomId!;
      final res = await _oneSend(() => _seatApi!.unlockSeat(roomId: rid,
        seatIndex: index,
        identity: identity,
      ));
      applyMutationResponse(res, gen: gen, roomId: rid);
      utdLog(() => '$_tag unlockSeat — UTD API SUCCESS');
      return true;
    } catch (e) {
      utdLog(() => '$_tag unlockSeat — UTD API ERROR: $e');
      return false;
    }
  }

  /// Remove occupant from seat at [index] (host/admin only).
  /// Calls UTD Stream API — state update comes via `_seat_update`.
  Future<bool> kickFromSeat(int index, {required String identity}) async {
    utdLog(() => '$_tag kickFromSeat(index: $index, identity: $identity)');

    if (_seatApi == null || _roomId == null) {
      utdLog(() => '$_tag kickFromSeat REJECTED — API not configured');
      return false;
    }

    try {
      utdLog(() => 
          '$_tag kickFromSeat — calling UTD API: POST /seats/$index/kick');
      final gen = _state.seatGen;
      final rid = _roomId!;
      final res = await _oneSend(() => _seatApi!.kickFromSeat(roomId: rid,
        seatIndex: index,
        identity: identity,
      ));
      applyMutationResponse(res, gen: gen, roomId: rid);
      utdLog(() => '$_tag kickFromSeat — UTD API SUCCESS');
      return true;
    } catch (e) {
      utdLog(() => '$_tag kickFromSeat — UTD API ERROR: $e');
      return false;
    }
  }

  /// Mute a specific seat (host/admin only).
  /// Calls UTD Stream API — server-side mute via the RTC engine.
  Future<bool> muteSeat(int index, {required String identity}) async {
    utdLog(() => '$_tag muteSeat(index: $index, identity: $identity)');

    if (_seatApi == null || _roomId == null) return false;

    try {
      utdLog(() => '$_tag muteSeat — calling UTD API: POST /seats/$index/mute');
      await _oneSend(() => _seatApi!.muteSeat(roomId: _roomId!,
        seatIndex: index,
        identity: identity,
      ));
      utdLog(() => '$_tag muteSeat — UTD API SUCCESS');
      // The muted user learns that this was an ADMIN mute (so they cannot self-unmute until an admin unmutes them) from the ENGINE: it sends
      // `_force_mute` itself, as a server frame, when the mute request succeeds. This device must NOT send one: a `_force_mute` that has a
      // sender is a reserved frame from a participant, and every receiver drops it (the kit accepts it only from the engine).
      return true;
    } catch (e) {
      utdLog(() => '$_tag muteSeat — UTD API ERROR: $e');
      return false;
    }
  }

  /// Unmute a specific seat (host/admin only).
  /// Calls UTD Stream API — server-side unmute via the RTC engine.
  Future<bool> unmuteSeat(int index, {required String identity}) async {
    utdLog(() => '$_tag unmuteSeat(index: $index, identity: $identity)');

    if (_seatApi == null || _roomId == null) return false;

    try {
      utdLog(() => 
          '$_tag unmuteSeat — calling UTD API: POST /seats/$index/unmute');
      await _oneSend(() => _seatApi!.unmuteSeat(roomId: _roomId!,
        seatIndex: index,
        identity: identity,
      ));
      utdLog(() => '$_tag unmuteSeat — UTD API SUCCESS');
      // The engine clears the admin mute on the target with its own `_force_mute` frame (see muteSeat); nothing is sent from here.
      return true;
    } catch (e) {
      utdLog(() => '$_tag unmuteSeat — UTD API ERROR: $e');
      return false;
    }
  }

  /// Change seat configuration mid-room (host/admin only).
  /// Calls UTD Stream API — state update comes via `_seat_update`.
  ///
  /// [occupantPolicy] controls what happens to people currently on seats:
  /// null/"clear" takes everyone off (engine default), "retain" keeps
  /// everyone whose seat still exists, "compact" additionally slides
  /// displaced occupants onto free seats within the new count.
  Future<bool> setupSeats({
    required String identity,
    required int seatCount,
    required String seatMode,
    String? modeId,
    String? occupantPolicy,
  }) async {
    utdLog(() => 
        '$_tag setupSeats(identity: $identity, count: $seatCount, mode: $seatMode, modeId: $modeId, policy: $occupantPolicy)');

    if (_seatApi == null || _roomId == null) return false;

    try {
      final gen = _state.seatGen;
      final rid = _roomId!;
      final res = await _seatApi!.setupSeats(
        roomId: rid,
        identity: identity,
        seatCount: seatCount,
        seatMode: seatMode,
        modeId: modeId,
        occupantPolicy: occupantPolicy,
      );
      applyMutationResponse(res, gen: gen, roomId: rid);
      utdLog(() => '$_tag setupSeats — UTD API SUCCESS');
      return true;
    } catch (e) {
      utdLog(() => '$_tag setupSeats — UTD API ERROR: $e');
      return false;
    }
  }

  // ---------------------------------------------------------------------------
  // Query helpers
  // ---------------------------------------------------------------------------

  /// Get seat index by user ID. Returns -1 if not found.
  int getSeatIndexByUserId(String userId) {
    return seats.value.indexWhere((s) => s.occupantUserId == userId);
  }

  /// Whether a user is on any seat.
  bool isUserOnSeat(String userId) => getSeatIndexByUserId(userId) >= 0;

  /// Whether the seat at [index] is locked by an admin.
  bool isSeatLocked(int index) {
    if (index < 0 || index >= seats.value.length) return false;
    return seats.value[index].isLocked;
  }

  /// Whether the seat at [index] is available for a user to sit on.
  /// A seat is available when it is empty, not locked, and not reserved
  /// for someone else.
  bool isSeatAvailable(int index, {String? userId}) {
    if (index < 0 || index >= seats.value.length) return false;
    final seat = seats.value[index];
    if (seat.isOccupied) return false;
    if (seat.isLocked) return false;
    if (seat.isReserved && seat.reservedFor != userId) return false;
    return true;
  }

  /// Whether [userId] can take the seat at [index].
  ///
  /// Returns `true` when:
  /// - The seat exists and is not occupied.
  /// - The seat is not locked.
  /// - The seat is either unreserved, or reserved for this [userId].
  bool canUserTakeSeat(int index, String userId) {
    return isSeatAvailable(index, userId: userId);
  }

  /// Set of seat indices that are currently locked.
  Set<int> get lockedSeatIndices {
    return seats.value
        .where((s) => s.isLocked)
        .map((s) => s.index)
        .toSet();
  }

  /// Set of seat indices that are currently unavailable
  /// (locked or reserved for someone else).
  Set<int> get unavailableSeatIndices {
    return seats.value
        .where((s) => s.isLocked || s.isReserved)
        .map((s) => s.index)
        .toSet();
  }

  @Deprecated('Use UTDRoomController.resolveMode(modeId).seatCount instead')
  static int seatCountForMode(String mode) {
    const modeToCount = <String, int>{
      '3': 9,
      '2': 12,
      '1': 16,
      '5': 9,
      '8': 8,
      '6': 2,
      '7': 22,
      '9': 8,
    };
    return modeToCount[mode] ?? 9;
  }

  // ---------------------------------------------------------------------------
  // Private — listen to backend data messages
  // ---------------------------------------------------------------------------

  // ---------------------------------------------------------------------------
  // Room Metadata live listener (Fix #1)
  // ---------------------------------------------------------------------------

  /// Listens to room metadata changes from the RTC engine.
  /// This is a fallback in case a `_seat_update` data message is missed.
  /// On every metadata change, we extract `_seats` and apply it.
  /// Subscribes to RTC participant-attribute changes so a seat rendered with
  /// blank name/avatar self-heals the moment the occupant's live attributes
  /// arrive (see [_onLiveAttributesChanged]).
  void _listenToLiveAttributeChanges() {
    _attrsSub?.cancel();
    _attrsSub = _roomManager.participantAttributesChangedStream.listen((p) {
      _onLiveAttributesChanged(p.identity);
    });
  }

  void _listenToRoomMetadataChanges() {
    utdLog(() => '$_tag _listenToRoomMetadataChanges — subscribing');
    _metadataSub = _roomManager.roomMetadataStream.listen((metadataStr) {
      try {
        final meta = jsonDecode(metadataStr) as Map<String, dynamic>;
        // Comment-lock sync — authoritative backstop for a missed `_chat_lock`.
        onChatLockMetadata?.call(meta['chat_locked'] == true);
        onChatBanMetadata?.call(meta['_chat_bans']);
        onChatMuteMetadata?.call(meta['_chat_mutes']);
        // The `_seats` grid of the same metadata is read by the SDK state.
      } catch (e) {
        utdLog(() => '$_tag room metadata change parse error: $e');
      }
    });
  }

  // ---------------------------------------------------------------------------
  // Reconnection Handler (Fix #4)
  // ---------------------------------------------------------------------------

  /// Hands the SDK room's tiered recovery what to do once the session is back: a short outage re-reads the room's metadata,
  /// a longer one also fetches the seats over the API. The force-exit (the table's 20 minutes) is the SDK's and reaches
  /// the app through [UTDRoomController].
  void _initReconnectionHandler() {
    _roomManager.connectionState.removeListener(_onConnectionForSeatLoss);
    _roomManager.connectionState.addListener(_onConnectionForSeatLoss);
    _roomManager.onLightSync = () async {
      utdLog(() => '$_tag reconnection — light sync');
      _departed.clear(); // what the engine says now is the truth again; a leave or a join missed during the drop must not stick
      resyncFromMetadata();
      _checkSeatAfterReconnect();
    };
    _roomManager.onFullSync = () async {
      utdLog(() => '$_tag reconnection — full sync');
      _departed.clear(); // what the engine says now is the truth again; a leave or a join missed during the drop must not stick
      // Full sync: re-read metadata, then the seats over REST (the SDK state drops it when a fresher push landed meanwhile).
      resyncFromMetadata();
      await _state.sync();
      _checkSeatAfterReconnect();
    };
    // Wire to room manager connection state changes (the periodic sync stops while the session is down).
  }

  // ---------------------------------------------------------------------------
  // Private — listen to backend data messages
  // ---------------------------------------------------------------------------

  /// Listen to ALL data messages from the backend.
  /// Routes `_seat_update` to seat state, and speaker events to their stream.
  void _listenToBackendMessages() {
    utdLog(() => '$_tag _listenToBackendMessages — subscribing to data stream');
    _dataSub = _roomManager.dataStream.listen((data) {
      if (_disposed) return;
      final type = data['type'] as String?;

      // Handle backend system messages (prefixed with _)
      if (type != null) {
        switch (type) {
          case '_mode_change':
            // The seat count and the mode id are applied by the SDK state; the app's raw callback stays.
            utdLog(() => '$_tag received _mode_change from backend: $data');
            onModeChange?.call(data);
            break;
          case '_cosmetic_update':
            // A present participant changed their cosmetics mid-session (avatar/
            // frame/name changed in Profile or the Mall) and broadcast them over
            // the reliable data channel. Apply to their seat now — this is the
            // authoritative path for occupied-seat repaint for peers already in
            // the room (the participant-attribute fan-out to present peers is not
            // relied upon). Sent by the changer via
            // [UTDRoomController.updateSelfAttributes]; ignored for our own echo
            // (already applied optimistically, and the override is idempotent).
            final id = data['identity'] as String?;
            final rawAttrs = data['attrs'];
            if (id != null && id.isNotEmpty && rawAttrs is Map) {
              final attrs = <String, String>{};
              // Who a participant is (his picture, his name) is the token's: a frame of his own cannot change it. Frames
              // and colours still pass.
              rawAttrs.forEach((k, v) {
                if (k is String && !cosmeticUpdateIsIdentityKey(k)) attrs[k] = v?.toString() ?? '';
              });
              if (attrs.isNotEmpty) applyCosmeticOverride(id, attrs);
            }
            break;
          case '_speaker_request':
            utdLog(() => '$_tag received speaker event: $type');
            _speakerEventController.add(data);
            onSpeakerRequestReceived?.call(data);
            break;
          case '_speaker_request_approved':
            utdLog(() => '$_tag received speaker event: $type');
            _speakerEventController.add(data);
            onSpeakerRequestApproved?.call(data);
            break;
          case '_speaker_request_rejected':
            utdLog(() => '$_tag received speaker event: $type');
            _speakerEventController.add(data);
            onSpeakerRequestRejected?.call(data);
            break;
          case '_speaker_invitation':
            utdLog(() => '$_tag received speaker event: $type');
            _speakerEventController.add(data);
            onSpeakerInvitationReceived?.call(data);
            // Also trigger the full invitation flow on UTDRoomController
            // if onInvitationUI is set (package-managed flow)
            _onInvitationHandler?.call(data);
            break;
          case '_speaker_invitation_accepted':
            utdLog(() => '$_tag received speaker event: $type');
            _speakerEventController.add(data);
            onSpeakerInvitationAccepted?.call(data);
            break;
          case '_speaker_invitation_declined':
            utdLog(() => '$_tag received speaker event: $type');
            _speakerEventController.add(data);
            onSpeakerInvitationDeclined?.call(data);
            break;
          case '_speaker_invitation_expired':
            // The host-chosen window closed. Sent to BOTH parties: the invitee
            // so an unanswered dialog stops offering a button that can only
            // fail, and the inviter so their pending state clears.
            utdLog(() => '$_tag received speaker event: $type');
            _speakerEventController.add(data);
            onSpeakerInvitationExpired?.call(data);
            break;
          case '_banned':
            utdLog(() => '$_tag received _banned from backend: $data');
            // The server only sends `_banned` to the banned participant, but
            // guard with an identity check when one is present, just in case.
            final target = data['identity'] as String?;
            final me = _roomManager.localIdentity;
            if (target == null || me == null || target == me) {
              _forgetSeatBeforeDrop();
              onBanned?.call(data);
            }
            break;
          case '_kicked':
            // Single-active-session takeover: the account signed in elsewhere and
            // the engine is removing this device. Sent only to the kicked
            // participant, just before removeParticipant. Surface it as a distinct
            // "signed in elsewhere" exit (not a ban) before the disconnect lands.
            utdLog(() => '$_tag received _kicked from backend: $data');
            _forgetSeatBeforeDrop();
            onKicked?.call(data);
            break;
          case '_removed':
            utdLog(() => '$_tag received _removed from backend: $data');
            _forgetSeatBeforeDrop();
            onRemoved?.call(data);
            break;
          case '_role_change':
            // Broadcast to everyone (server-sent, so the event participant is
            // null). Do NOT filter by identity — the controller needs every
            // change to maintain its role cache.
            utdLog(() => '$_tag received _role_change from backend: $data');
            onRoleChanged?.call(data);
            break;
          case '_chat_mute':
            // Server frame to the whole room (the muted member included) when a host or an admin mutes or allows one member's comments.
            utdLog(() => '$_tag received _chat_mute from backend: $data');
            onChatMuteFrame?.call(data);
            break;
          case '_chat_lock':
            // Broadcast to everyone when the host locks/unlocks comments. Only
            // affects chat; other messages, reactions and seat events are never gated.
            utdLog(() => '$_tag received _chat_lock from backend: $data');
            onChatLockEvent?.call(data['locked'] == true);
            break;
          case '_force_mute':
            // Sent targeted to the muted/unmuted user by an admin's mute action.
            // Targeting already scopes delivery, but guard by identity too
            // (mirrors the _banned handler) in case of a broadcast fallback.
            utdLog(() => '$_tag received _force_mute from admin: $data');
            final fmTarget = data['identity'] as String?;
            final fmMe = _roomManager.localParticipant?.identity;
            if (fmTarget == null || fmMe == null || fmTarget == fmMe) {
              localForceMuted = data['muted'] == true;
              onForceMuteEvent?.call(data['muted'] == true);
            }
            break;
        }
        return;
      }

      // Legacy client-side messages (messageContent pattern) — keep for backward compat
      final content = data['messageContent'] as Map<String, dynamic>?;
      if (content == null) return;

      final message = content['message'] as String?;
      if (message == null) return;

      utdLog(() => 
          '$_tag received legacy data channel message: $message | content: $content');
    });
  }

  /// Disarms the recovery hooks (and the connection-state listener) while a kit-driven (re)connect is in flight.
  /// [initSeats] re-arms them once the connect succeeds.
  void suspendReconnectionHandling() {
    _roomManager.onLightSync = null;
    _roomManager.onFullSync = null;
  }

  void stopListening() {
    _roomManager.connectionState.removeListener(_onConnectionForSeatLoss);
    _seatBeforeDrop = null;
    _identityBeforeDrop = null;
    _dataSub?.cancel();
    _dataSub = null;
    _metadataSub?.cancel();
    _metadataSub = null;
    _attrsSub?.cancel();
    _attrsSub = null;
    _roomManager.onLightSync = null;
    _roomManager.onFullSync = null;
    if (_seatsListener != null) {
      seats.removeListener(_seatsListener!);
      _seatsListener = null;
    }
  }

  bool _disposed = false;

  /// Dispose resources.
  void dispose() {
    if (_disposed) return;
    _disposed = true;
    _state.seats.removeListener(_onGrid);
    _state.dispose();
    _actions.dispose();
    _inFlight.clear();
    utdLog(() => '$_tag dispose()');
    _cosmeticOverrides.clear();
    stopListening();
    _occupiedSeatsController.close();
    _speakerEventController.close();
    seatMode.dispose();
    modeId.dispose();
    pendingRequests.dispose();
    seats.dispose();
  }
}

/// The kit's HTTP stack as the SDK's seat transport: the kit's `UTDSeatApi` (Dio) answers, a `DioException` becomes
/// the SDK's `UTDStreamException` (same mapping the SDK's own client uses), and `timeout` is a deadline for the whole
/// request.
class _KitSeatTransport implements sdk.UTDSeatTransport {
  _KitSeatTransport(this._c);
  final UTDSeatController _c;

  Future<Map<String, dynamic>> _call(
    Future<Map<String, dynamic>> Function(UTDSeatApi api, String roomId, String me) f,
    Duration? timeout,
  ) async {
    final api = _c._seatApi;
    final rid = _c._roomId;
    final me = _c._actingUserId;
    if (api == null || rid == null || me == null) {
      throw const sdk.UTDStreamException('Seat API not configured', code: sdk.UTDErrorCode.notConnected);
    }
    try {
      final future = f(api, rid, me);
      return await (timeout == null ? future : future.timeout(timeout));
    } on TimeoutException {
      throw const sdk.UTDStreamException('The request timed out', code: sdk.UTDErrorCode.timeout);
    } on DioException catch (e) {
      throw sdk.utdStreamExceptionFromDio(e);
    }
  }

  @override
  Future<Map<String, dynamic>> takeSeat(int index, {String? idempotencyKey, Duration? timeout}) => _call(
        (api, rid, me) => api.takeSeat(
            roomId: rid, seatIndex: index, identity: me, idempotencyKey: idempotencyKey, timeout: timeout),
        timeout,
      );

  @override
  Future<Map<String, dynamic>> leaveSeat({String? idempotencyKey, Duration? timeout}) => _call(
        (api, rid, me) => api.leaveSeat(roomId: rid, identity: me, idempotencyKey: idempotencyKey, timeout: timeout),
        timeout,
      );

  @override
  Future<Map<String, dynamic>> moveSeat(int target, {String? idempotencyKey, Duration? timeout}) => _call(
        (api, rid, me) => api.moveSeat(
            roomId: rid, identity: me, targetSeat: target, idempotencyKey: idempotencyKey, timeout: timeout),
        timeout,
      );

  @override
  Future<Map<String, dynamic>> reassertSeat() =>
      _call((api, rid, me) => api.reassertSeat(roomId: rid, identity: me), null);
}

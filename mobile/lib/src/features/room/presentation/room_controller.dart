import 'package:general/src/components/user_tiers/user_tiers.dart';
import 'package:general/src/components/utd_stream/room_hive.dart';
import 'package:general/src/features/room/room_state_manager.dart';
import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/features/room/room_colors.dart';
import 'dart:async';
import 'package:general/src/features/room/engine/stream_bearer_refresher.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/components/utd_stream/user_in_room_model.dart';
import 'package:general/src/features/room/presentation/component/games/paid_games/games_images_bloc.dart';
import 'package:general/src/features/room/engine/rtm_handler.dart';
import 'package:general/src/components/utd_stream/live_session.dart';
import 'package:general/src/components/utd_stream/user_entry_effect.dart';
import 'package:general/src/features/room/presentation/owner_join_local.dart';
import 'package:general/src/features/room/presentation/engine_state/room_seat_grid_setup.dart';
import 'package:general/src/features/room/api.dart';
import 'package:general/src/features/room/room.dart';
import 'package:utd_media_client/utd_media_client.dart';
import 'package:general/src/features/room/engine/room_chat_tabs.dart';
import 'package:general/src/features/profile/profile_reads.dart';
import 'package:general/src/features/room/engine/agora_room_controller.dart';
import 'package:general/src/features/room/engine/agora_config.dart';

export 'package:general/src/features/room/engine/equality_value_notifier.dart';
export 'package:general/src/components/utd_stream/users_cache.dart';
export 'package:general/src/features/room/engine/users_directory.dart';
export 'package:general/src/features/room/engine/room_wire_keys.dart';
export 'package:general/src/features/room/engine/room_entered.dart';

// ---------------------------------------------------------------------------
// Message constants (unchanged — transport-agnostic)
// ---------------------------------------------------------------------------


const String userEntro = "userEntro";
const String entroImgIdKey = "entroImgId";
const String userName = "userName";
const String userImge = "userImge";
const String sendIdKey = "send_id";
const String receiverIdKey = "receiver_id";
const String giftImgKey = "giftImg";
const String showGiftKey = "showGift";
const String isExpensive = "isExpensive";
const String plural = "plural";
const String numGift = "num_gift";
const String roomGiftsPriceKey = "gift_price";
const String changeBackground = "changeBackground";
const String imgBackgroundKey = "imgbackground";
const String roomImgKey = "roomImg";
const String roomDescriptionKey = "roomDescription";
const String roomNameKey = "room_name";
const String removeChatKey = "removeChat";
const String kicKout = "kickout";
const String topSendGifts = "topSendGifts";
const String ownerId = "owner_id";
const String boxCoinsKey = "boxCoins";
const String boxIDKey = "boxId";
const String boxTypeKey = "boxType";
const String ownerBoxNameKey = "ownerBoxName";
const String ownerBoxIdKey = "ownerBoxId";
const String _micStateCacheKey = 'user_mic_state';

// ---------------------------------------------------------------------------
// RoomData singleton (core room state)
// ---------------------------------------------------------------------------

class RoomData {
  RoomData._privateConstructor();

  static final RoomData _instance = RoomData._privateConstructor();

  static RoomData get instance => _instance;

  /// What the room's card in the list said about who is inside (the count and the first faces): the header draws it from the first frame,
  /// until the room's own list of people arrives. Only for the room it names.
  ({int roomId, int count, List<String> images})? cardVisitors;

  // ========== UTD Room Controller ==========
  final ValueNotifier<UTDRoomController?> _utdControllerNotifier =
      ValueNotifier<UTDRoomController?>(null);

  ValueNotifier<UTDRoomController?> get utdControllerNotifier =>
      _utdControllerNotifier;

  UTDRoomController? get utdController => _utdControllerNotifier.value;
  set utdController(UTDRoomController? value) =>
      _utdControllerNotifier.value = value;

  UTDChatController? get chatController => utdController?.chatController;

  RoomSession get _session => RoomSession.instance;

  /// Returns true if currently in the process of exiting a room
  bool get isExitingRoom => _session.isExitingRoom;

  /// Starts tracking an exit room operation
  void startExitRoom() => _session.startExitRoom();

  /// Marks the exit room operation as complete
  void completeExitRoom({bool success = true}) =>
      _session.completeExitRoom(success: success);

  /// Waits for the current exit room operation to complete if one is in progress
  /// Returns immediately if no exit is in progress
  Future<void> waitForExitRoomComplete() => _session.waitForExitRoomComplete();

  /// In-room admin membership, keyed by user id. The app backend is the source
  /// of truth: this map is SEEDED from the enter-room admin list
  /// ([EnterRoomModel.admins]) on connect and kept in sync via live
  /// `_role_change` deltas (see [wireRoleSync]/[seedAdminsFromEnterRoom]).
  /// Every UI gate reads this map.
  Map<String, String> get adminsInRoom => _session.adminsInRoom;

  /// The admins the server named (never `_role_change`): what the frame gate trusts.
  Set<String> get trustedAdmins => _session.trustedAdmins;
  /// Bumped whenever admin/role state changes (local action or remote
  /// `_role_change`) so role-dependent widgets rebuild. Just a rebuild signal —
  /// the data lives in [adminsInRoom].
  ValueNotifier<int> get roleVersion => _session.roleVersion;
  void bumpRoleVersion() => _session.bumpRoleVersion();

  StreamSubscription<UTDRoleChangeEvent>? _roleSub;
  VoidCallback? _roleConnListener;

  static List<List<int>>? cpGridRowsForMode(String? modeId) {
    const map = <String, List<List<int>>>{
      '3': [[1, 2, 3, 4], [5, 6, 7, 8]],
      '2': [[0, 1, 2, 3], [4, 5, 6, 7], [8, 9, 10, 11]],
      '1': [[0, 1, 2, 3], [4, 5, 6, 7], [8, 9, 10, 11], [12, 13, 14, 15]],
    };
    return map[modeId];
  }

  EqualityValueNotifier<bool> get minimizeGiftFamous =>
      _session.minimizeGiftFamous;
  EqualityValueNotifier<String> get myCoins => _session.myCoins;
  String differentCommentKey = "";

  EnterRoomModel get room => _session.room;

  /// [room] without the throw before the first enter-room response.
  EnterRoomModel? get roomOrNull => _session.roomOrNull;
  set room(EnterRoomModel value) => _session.room = value;

  /// Changes every time the room record is replaced (see [RoomSession.roomVersion]).
  ValueListenable<int> get roomVersion => _session.roomVersion;

  /// True when [RoomStateManager] dispatched [EnterRoomEvent] at TAP TIME
  /// (before pushing the room route) so the response overlaps the route
  /// transition. The screen's setup consumes (and clears) it to skip its
  /// duplicate dispatch.
  void markEnterRoomDispatchedAtTap() => _session.markEnterRoomDispatchedAtTap();

  /// Reads AND clears the tap-dispatch flag.
  bool takeEnterRoomDispatchedAtTap() =>
      _session.takeEnterRoomDispatchedAtTap();

  /// Resolves with the room's backend admin list the moment an enter-room
  /// response with a non-null `admins` lands (immediately if it already did).
  Future<List<String>> get adminsWhenLoaded => _session.adminsWhenLoaded;

  /// The userId (as String) of the user currently controlling the shared
  /// music session (the "DJ"). Null when no music session is active.
  /// Set when a user starts a track, cleared when the music stops or the DJ
  /// leaves. Used to lock playback controls to a single user.
  String? musicControllerUserId;
  bool isShowInvitation = false;
  final EqualityValueNotifier<bool> isError =
      EqualityValueNotifier<bool>(false);
  final EqualityValueNotifier<bool> isCommentsClosed =
      EqualityValueNotifier<bool>(false);
  // Real-time room-lock indicator shown next to the room name in the header.
  // Seeded from the enter-room password status, flipped live on lock/unlock
  // (owner action broadcasts `roomPassword` to everyone in the room).
  EqualityValueNotifier<bool> get isRoomLocked => _session.isRoomLocked;
  bool cachedMicState = true;

  // ========== RTM Subscription Management ==========
  final List<StreamSubscription<dynamic>> _rtmSubs = [];
  RtmHandler? rtmHandler;
  bool _rtmActive = false;
  VoidCallback? _modeIdListener;
  String? _rtmRoomId;

  /// Set while [initRtm] ran before the kit's controller was handed to [utdController]: the subscriptions finish the moment it arrives.
  VoidCallback? _rtmControllerWait;

  /// Initializes RTM by subscribing to the voice engine's data channel events
  /// via [UTDRoomController].
  ///
  /// Replaces the legacy engine's RTM subscriptions:
  /// - the in-room text message stream → removed (was empty)
  /// - the in-room command stream → [UTDRoomController.dataStream]
  /// - the user-join stream → [UTDRoomManager.participantJoinedStream]
  void initRtm({
    required String roomId,
    required String userModelId,
    required bool isHost,
    required TickerProvider tickerProvider,
  }) {
    if (_rtmActive || _rtmControllerWait != null) return;
    _rtmRoomId = roomId;
    if (AgoraConfig.isConfigured) {
      rtmHandler = RtmHandler(
        roomId: roomId,
        userModelId: userModelId,
        isHost: isHost,
        tickerProvider: tickerProvider,
      );
      final navState = SafeNavigator.state;
      if (navState != null) {
        rtmHandler!.contextSupplier = () => navState.context;
      }
      _attachAgoraRtm(roomId);
      return;
    }

    rtmHandler = RtmHandler(
      roomId: roomId,
      userModelId: userModelId,
      isHost: isHost,
      tickerProvider: tickerProvider,
    );
    // Only install a navigator-backed supplier when the navigator is mounted.
    // When it is not, leave it unset so RtmHandler's `??=` fallback supplies a
    // valid context from the incoming message call site instead of crashing on
    // a null check.
    final navState = SafeNavigator.state;
    if (navState != null) {
      rtmHandler!.contextSupplier = () => navState.context;
    }

    // The screen asks for this in a post-frame callback registered before the kit's own "controller ready" one, so the controller can still be
    // null here: wait for it instead of marking RTM active with no subscriptions (gifts and every data frame would never arrive).
    if (utdController == null) {
      void onController() {
        if (utdController == null) return;
        _utdControllerNotifier.removeListener(onController);
        _rtmControllerWait = null;
        _attachRtm();
      }

      _rtmControllerWait = onController;
      _utdControllerNotifier.addListener(onController);
      return;
    }
    _attachRtm();
  }

  void _attachRtm() {
    // Subscribe to the voice engine's data channel messages (replaces the legacy engine's in-room command stream)
    {
      // The frame stream, not dataStream: same frames, plus the sender
      // identity (null = server API) the processor needs to trust a frame.
      // roomManager stays (deprecated in kit 4.x): its frame stream refuses the engine's reserved `_` frames from anyone but the server, a
      // second guard the session's own `dataFrames` does not have and the kit does not export; it moves when the kit (5.0) offers both.
      // ignore: deprecated_member_use
      _rtmSubs.add(utdController!.roomManager.dataFrameStream.listen((frame) {
        final ctx = navKey.currentState?.context;
        if (ctx == null) return;
        // Data arrives already parsed as Map<String, dynamic> from the voice engine's data channel.
        // Pass to rtmHandler for batched processing.
        rtmHandler?.onDataReceived(
          frame.payload,
          ctx,
          senderIdentity: frame.senderIdentity,
        );
      }));

      // Subscribe to participant join events (replaces the legacy engine's user-join stream)
      _rtmSubs.add(utdController!.participantJoinedStream
          .listen((participant) {
        onUserJoined(participant);
      }));

      // Subscribe to participant leave events so we can release the shared-music
      // DJ lock if the active DJ leaves without broadcasting a stop.
      _rtmSubs.add(utdController!.participantLeftStream
          .listen((participant) {
        onUserLeft(participant);
      }));
    }

    _rtmActive = true;

    // Charisma totals are server-authoritative: a (re)joiner gets the live seat
    // totals from the enter-room payload (per-seat charisma_total) on entry and
    // from each gift frame thereafter — no client resync request needed.

    // Wire speaker invitation UI callback from the package.
    // The package handles accept/decline + takeSeat + mic internally —
    // the app just needs to show the dialog and return true/false.
    if (utdController != null) {
      utdController!.onInvitationUI = (data) async {
        return await showSpeakerInvitationDialog(data);
      };

      _modeIdListener = () {
        final newModeId = utdController!.seatController.modeId.value;
        if (newModeId != null) {
          handleRoomModeChangeNew(mode_id: newModeId);
        }
      };
      utdController!.seatController.modeId.addListener(_modeIdListener!);
      watchSeatChanges(utdController!.seatController.seats, _rtmRoomId!);
    }
  }

  /// The Agora layer's equivalent of [_attachRtm]: data frames from the
  /// room channel into the same processor (server frames trusted as the
  /// engine's were), presence into the same join/leave handling, seat and
  /// mode and admin state into the same listeners the kit fed.
  void _attachAgoraRtm(String roomId) {
    final agora = AgoraRoomController.instance;
    agora.onDataFrame = (frame, senderId, server) {
      final ctx = navKey.currentState?.context;
      if (ctx == null) return;
      rtmHandler?.onDataReceived(
        frame,
        ctx,
        senderIdentity: server ? null : senderId,
      );
    };
    var knownVisitors = <String>{
      for (final v in agora.visitors.value) v.id,
    };
    void onVisitors() {
      final now = <String>{for (final v in agora.visitors.value) v.id};
      for (final id in now.difference(knownVisitors)) {
        if (id.isNotEmpty) onUserJoinedId(id);
      }
      for (final id in knownVisitors.difference(now)) {
        if (id.isNotEmpty) onUserLeftId(id);
      }
      knownVisitors = now;
    }

    agora.visitors.addListener(onVisitors);
    _agoraVisitorsListener = onVisitors;
    var knownSeats = <int, String>{
      for (final s in agora.seats.value)
        if (s.userId != null) s.index: s.userId!,
    };
    void onSeats() {
      final now = <int, String>{
        for (final s in agora.seats.value)
          if (s.userId != null) s.index: s.userId!,
      };
      final before = knownSeats;
      knownSeats = now;
      notifyRoomSeatChanges(roomId, before, now);
    }

    agora.seats.addListener(onSeats);
    _agoraSeatsListener = onSeats;
    void onMode() {
      final mode = agora.modeId.value;
      if (mode != null && mode.isNotEmpty) {
        handleRoomModeChangeNew(mode_id: mode);
      }
    }

    agora.modeId.addListener(onMode);
    _agoraModeListener = onMode;
    void onAdmins() {
      adminsInRoom
        ..clear()
        ..addEntries(agora.admins.value.map((id) => MapEntry(id, id)));
      trustedAdmins
        ..clear()
        ..addAll(agora.admins.value);
      bumpRoleVersion();
    }

    agora.admins.addListener(onAdmins);
    _agoraAdminsListener = onAdmins;
    void onComments() {
      isCommentsClosed.value = agora.commentsClosed.value;
    }

    agora.commentsClosed.addListener(onComments);
    _agoraCommentsListener = onComments;
    onComments();
    seedAdminsFromEnterRoom();
    onAdmins();
    _rtmActive = true;
  }

  VoidCallback? _agoraVisitorsListener;
  VoidCallback? _agoraSeatsListener;
  VoidCallback? _agoraModeListener;
  VoidCallback? _agoraAdminsListener;
  VoidCallback? _agoraCommentsListener;

  void disposeRtm() {
    if (_rtmControllerWait != null) {
      _utdControllerNotifier.removeListener(_rtmControllerWait!);
      _rtmControllerWait = null;
    }
    if (_modeIdListener != null) {
      utdController?.seatController.modeId.removeListener(_modeIdListener!);
      _modeIdListener = null;
    }
    unwatchSeatChanges();
    final agora = AgoraRoomController.instance;
    if (_agoraVisitorsListener != null) {
      agora.visitors.removeListener(_agoraVisitorsListener!);
      _agoraVisitorsListener = null;
    }
    if (_agoraSeatsListener != null) {
      agora.seats.removeListener(_agoraSeatsListener!);
      _agoraSeatsListener = null;
    }
    if (_agoraModeListener != null) {
      agora.modeId.removeListener(_agoraModeListener!);
      _agoraModeListener = null;
    }
    if (_agoraAdminsListener != null) {
      agora.admins.removeListener(_agoraAdminsListener!);
      _agoraAdminsListener = null;
    }
    if (_agoraCommentsListener != null) {
      agora.commentsClosed.removeListener(_agoraCommentsListener!);
      _agoraCommentsListener = null;
    }
    agora.onDataFrame = null;
    for (final sub in _rtmSubs) {
      sub.cancel();
    }
    _rtmSubs.clear();
    rtmHandler?.dispose();
    rtmHandler = null;
    _rtmActive = false;
  }

  // ========== Seat changes (roomSeatChangeListeners) ==========

  /// The seats [watchSeatChanges] listens to, so [unwatchSeatChanges] detaches from the SAME list even if [utdController] was reassigned.
  ValueListenable<List<SeatState>>? _watchedSeats;
  VoidCallback? _seatChangeListener;

  static Map<int, String> _occupants(List<SeatState> seats) => {
        for (final s in seats)
          if (s.occupantUserId != null && s.occupantUserId!.isNotEmpty) s.index: s.occupantUserId!,
      };

  /// Tells the seat-change listeners each time somebody sits on one of [seats] of room [roomId] or leaves it. The seats as they are when this
  /// starts are not told: a listener reads who already sits from `RoomSeatMaps`.
  @visibleForTesting
  void watchSeatChanges(ValueListenable<List<SeatState>> seats, String roomId) {
    unwatchSeatChanges();
    var known = _occupants(seats.value);
    void onSeats() {
      final now = _occupants(seats.value);
      final before = known;
      known = now;
      notifyRoomSeatChanges(roomId, before, now);
    }

    _watchedSeats = seats;
    _seatChangeListener = onSeats;
    seats.addListener(onSeats);
  }

  @visibleForTesting
  void unwatchSeatChanges() {
    final listener = _seatChangeListener;
    if (listener != null) _watchedSeats?.removeListener(listener);
    _watchedSeats = null;
    _seatChangeListener = null;
  }

  // ========== Engine role sync ==========

  /// The controller [wireRoleSync] attached listeners to, so [unwireRoleSync]
  /// detaches from the SAME instance even if [utdController] was reassigned.
  UTDRoomController? _roleSyncController;

  /// Wires admin role sync to [controller]: seeds [adminsInRoom] from the app's
  /// own enter-room admin list ([EnterRoomModel.admins]) and keeps it in sync
  /// via live `_role_change` deltas. Idempotent (safe on minimize-restore).
  void wireRoleSync(UTDRoomController controller) {
    unwireRoleSync();
    _roleSyncController = controller;

    // Initial seed of the admin map from the app backend (enter-room response).
    seedAdminsFromEnterRoom();

    // Live updates: a role change adds/removes admin membership.
    _roleSub = controller.roleChangeStream.listen((e) {
      if (e.identity.isEmpty) return;
      if (e.role == 'admin') {
        adminsInRoom[e.identity] = e.identity;
      } else {
        adminsInRoom.remove(e.identity);
      }
      bumpRoleVersion();
    });

    // On reconnect, re-apply the backend baseline ADDITIVELY so in-session
    // promotions (live `_role_change` deltas already in [adminsInRoom]) survive.
    _roleConnListener = () {
      if (controller.connectionState.value == UTDConnectionState.connected) {
        seedAdminsFromEnterRoom(merge: true);
      }
    };
    controller.connectionState.addListener(_roleConnListener!);
  }

  void unwireRoleSync() {
    _roleSub?.cancel();
    _roleSub = null;
    if (_roleConnListener != null) {
      _roleSyncController?.connectionState.removeListener(_roleConnListener!);
      _roleConnListener = null;
    }
    _roleSyncController = null;
  }

  /// Seeds [adminsInRoom] from the app's enter-room admin list
  /// ([EnterRoomModel.admins]) — the app backend is the source of truth for
  /// admins. Then bumps [roleVersion].
  ///
  /// When [merge] is true (reconnect), the backend baseline is added without
  /// clearing, so live `_role_change` promotions already in [adminsInRoom] are
  /// preserved. When false (initial seed), the map is reset to the baseline.
  void seedAdminsFromEnterRoom({bool merge = false}) {
    try {
      final admins = <String>{
        for (final id in (room.admins ?? const <String>[]))
          if (id.isNotEmpty) id,
      };
      // the trusted list is the server's list only (not the local metadata role below), and only from a FRESH enter-room: on a reconnect the snapshot in
      // [room.admins] is the old one (an admin removed during the session would come back trusted), so a reconnect leaves the list the server's
      // `updateAdmins` frames have kept
      if (!merge) {
        trustedAdmins
          ..clear()
          ..addAll(admins);
      }
      // Fold in the local user's own role so a rejoining admin's gates are
      // correct immediately (their token metadata role reflects the app list).
      final localId = utdController?.localIdentity;
      if (localId != null &&
          utdController?.getParticipantRole(localId) == 'admin') {
        admins.add(localId);
      }
      if (AgoraConfig.isConfigured &&
          AgoraRoomController.instance.myRole.value == 'admin') {
        admins.add(MyDataModel.getInstance().id.toString());
      }
      if (!merge) adminsInRoom.clear();
      adminsInRoom.addEntries(admins.map((id) => MapEntry(id, id)));
      bumpRoleVersion();
    } catch (e) {
      Methods.printLog('seedAdminsFromEnterRoom error: $e');
    }
  }

  Map<int, UserInRoomModel> get users => _session.users;

  Map<String, String> roomDataUpdates = {
    'room_description': '',
    'room_name': '',
    'room_img': '',
    'room_type': ''
  };

  Map<String, dynamic> userGameBanner = {
    'user_image': "",
    'user_name': "",
    'uId': "",
    'coins': "",
    'game_image': "",
  };

  /// Resets all mutable room state. Call on every room exit to prevent
  /// stale values and accumulated listeners across sessions.
  void reset() {
    // (The gifts' own state, the self-heal memory included, and the lucky
    // box timer are let go by their features' onExit hooks, which run before
    // this in the exit sequence.)
    _session.reset();
    isError.value = false;
    isCommentsClosed.value = false;
    RoomChatTabs.enabled.value = RoomChatTabs.defaultEnabled;
    isShowInvitation = false;
    musicControllerUserId = null;
    unwireRoleSync();
    // Stop renewing the engine bearer: the session it belonged to is over.
    StreamBearerRefresher.instance.stop();
    final oldController = utdController;
    utdController = null;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      oldController?.dispose();
    });
    RoomScreenState.seatAvatarKeys.clear();
    RoomScreenState.seatAvatarIds.clear();
    userGameBanner = {
      'user_image': "",
      'user_name': "",
      'uId': "",
      'coins': "",
      'game_image': "",
    };
    RoomService.instance.reset();
  }
}

// ---------------------------------------------------------------------------
// Mic state cache (unchanged)
// ---------------------------------------------------------------------------

void loadCachedMicState() {
  RoomData.instance.cachedMicState = HiveManager().getData<bool>(
        RoomHive.prefsBox,
        _micStateCacheKey,
      ) ??
      true;
}

void saveMicState(bool isEnabled) {
  RoomData.instance.cachedMicState = isEnabled;
  HiveManager().saveData(
    RoomHive.prefsBox,
    _micStateCacheKey,
    isEnabled,
  );
}

void sendRoomData({required Map<String, dynamic> data, String? userId}) {
  // Wire contract (see RoomMessageProcessor): {"messageContent": {"message": ..}}.
  // Correct callers pass the bare inner map {"message": ..}. Some callers reuse
  // the legacy video-room map shape {"action": .., "messageContent": {..}} (or an
  // already-wrapped {"messageContent": {..}}). Without normalization those get
  // double-wrapped here and the receiver's content['message'] is null, so the
  // message is silently dropped. Unwrap an already-present messageContent so
  // every send site lands on the single correct shape.
  final inner = data['messageContent'];
  final Map<String, dynamic> content =
      inner is Map ? Map<String, dynamic>.from(inner) : data;
  final payload = {"messageContent": content};

  // Route to the ACTIVE room's controller. In a live (video) room the audio
  // `utdController` is null, so without this every shared broadcast (lucky
  // gifts, entry effects, …) would be silently dropped. The live room keeps its
  // own controller and exposes the same wire contract via
  // LiveSession.sendRoomData.
  if (di<RoomStateManager>().isInVideoRoom) {
    LiveSessions.current.sendRoomData(payload, userId: userId);
    return;
  }
  if (AgoraConfig.isConfigured && AgoraRoomController.instance.isActive) {
    AgoraRoomController.instance
        .sendRoomDataFrame(payload, targetUserId: userId);
    return;
  }
  final controller = RoomData.instance.utdController;
  if (controller == null) return;

  if (userId != null) {
    controller.sendTargetedMessage(payload, [userId]);
  } else {
    controller.sendRoomMessage(payload);
  }
}

// ---------------------------------------------------------------------------
// Shared-music permission helpers
// ---------------------------------------------------------------------------

/// True if the current user is the room owner or an admin.
bool _isOwnerOrAdmin() {
  final myId = MyDataModel.getInstance().id.toString();
  return myId == RoomData.instance.room.ownerId.toString() ||
      RoomData.instance.adminsInRoom.containsKey(myId);
}

/// Whether the current user may START a new shared-music session.
/// Allowed only for the owner/admin AND only when no DJ session is active
/// (control is locked to whoever started the current session).
bool canStartMusic() =>
    _isOwnerOrAdmin() &&
    RoomAdminPermissions.iCan(RoomAdminPermissions.music) &&
    RoomData.instance.musicControllerUserId == null;

/// Whether the current user controls the live shared-music session.
/// Only the active DJ (the user who started the music) can control playback.
bool canControlMusic() =>
    RoomData.instance.musicControllerUserId != null &&
    RoomData.instance.musicControllerUserId ==
        MyDataModel.getInstance().id.toString();

/// Kicks a user from the microphone by broadcasting a data channel message.
/// Replaces the legacy engine version that used an in-room command.
void kickUserfromMic({required String userId}) {
  sendRoomData(data: {
    "message": "kickUserfromMic",
    "user_id": userId,
  });
}

// ---------------------------------------------------------------------------
// Coins & CP (unchanged)
// ---------------------------------------------------------------------------

Future<String> getUserCoins() async {
  try {
    final result = await RoomRemoteDataSourceImp(di()).fetchConfigKey(null);
    final coins = result.data?.userCoin.toString() ?? "0";
    RoomData.instance.myCoins.value = coins;
    return coins;
  } catch (error) {
    Methods.printLog(
      'getUserCoins failed: ${NetworkExceptions.getErrorMessage(NetworkExceptions.getDioException(error))}',
    );
    return RoomData.instance.myCoins.value;
  }
}

void showGameBanner(
  Map<String, dynamic> result,
  Map<String, dynamic> userGameBanner,
) {
  userGameBanner['user_image'] = result[messageContent]['uImage'].toString();
  userGameBanner['user_name'] = result[messageContent]['uName'].toString();
  userGameBanner['coins'] = result[messageContent]['coins'].toString();
  userGameBanner['game_image'] = result[messageContent]['gImage'].toString();
  userGameBanner['uId'] = result[messageContent]['uId'].toString();
}

// ---------------------------------------------------------------------------
// Invite to seat — uses package speaker API (_speaker_invitation)
// ---------------------------------------------------------------------------

/// Shows the speaker invitation dialog when the backend sends a
/// `_speaker_invitation` data message to the invited user.
///
/// The invitation flow is now driven entirely by the package:
/// 1. Host calls `controller.inviteToSpeak(targetId)` → REST API
/// 2. Backend sends `_speaker_invitation` to the target user
/// 3. This function is called from the speakerEventStream listener
/// 4. On accept: `controller.acceptInvitation(id)` → backend auto-seats user
/// 5. On decline: `controller.declineInvitation(id)`
/// Shows the speaker invitation dialog and returns `true` if user accepted,
/// `false` if declined. The package handles all the logic (accept API call,
/// takeSeat, mic enable) — this function just shows UI.
Future<bool> showSpeakerInvitationDialog(Map<String, dynamic> data) async {
  if (RoomData.instance.isShowInvitation) return false;

  final inviterIdentity = data['inviter_identity'] as String?;
  final seatIndex = (data['seat_index'] as num?)?.toInt();

  // Try to get inviter name/image from cached user data
  final inviterId = int.tryParse(inviterIdentity ?? '');
  final inviterData =
      inviterId != null ? UsersCache().getUser(inviterId) : null;

  RoomData.instance.isShowInvitation = true;

  final ctx = navKey.currentState?.context;
  if (ctx == null) {
    RoomData.instance.isShowInvitation = false;
    return false;
  }

  // Use a Completer to track user's decision
  final completer = Completer<bool>();

  // Live room: the invite is to the STAGE (الجست), not a numbered mic seat.
  final isLiveInvite = di<RoomStateManager>().isInVideoRoom;
  final invitationTitle = isLiveInvite
      ? RoomStrings.invitedToStageWithName.tr(namedArgs: {
          'name': inviterData?.name ?? inviterIdentity ?? '',
        })
      : "${RoomStrings.invitationToMic.tr()} #${seatIndex != null ? seatIndex + 1 : ''}";

  AppDialog.open(context: ctx, builder: (_) => AppDialog.animated(
      titleColor: PinnedColors.textPrimary,
      color: PinnedColors.gold,
      title: invitationTitle,
      height: 55.h,
      width: 12.w,
      titleDivider: false,
      cancelHeight: 55.h,
      cancelWidth: 12.w,
      isHideConfirm: false,
      cancelText: RoomStrings.denied.tr(),
      conText: RoomStrings.accept.tr(),
      child: Column(
        children: [
          UserImage(
            shape: AvatarShape.person,
            image: inviterData?.image ?? "",
            displayName: inviterData?.name ?? inviterIdentity ?? "",
            imageSize: 80.w,
            borderRadius: BorderRadius.circular(AppRadius.xl.r),
          ),
          AppSpace.lg.hBox,
          TextWidget(
            inviterData?.name ?? inviterIdentity ?? "",
            style: ctx.bodyMedium.w500
                .size(18)
                .colorExt(RoomColors.backConnction),
          ),
          AppSpace.lg.hBox,
          TextWidget(
            RoomStrings.invitationToMicSeat.tr(namedArgs: {
              'seat': seatIndex != null ? '${seatIndex + 1}' : '',
            }),
            isTranslate: false,
            style: ctx.bodyMedium.w500
                .size(18)
                .colorExt(RoomColors.backConnction),
          ),
        ],
      ),
      onTap: () {
        SafeNavigator.pop();
        if (!completer.isCompleted) completer.complete(true);
      },
    )).then((_) {
    // Dialog dismissed (cancel button or back button)
    if (!completer.isCompleted) completer.complete(false);
    RoomData.instance.isShowInvitation = false;
  });

  return completer.future;
}

// ---------------------------------------------------------------------------
// Background change (unchanged)
// ---------------------------------------------------------------------------

void changeBackgroundRoom(
  Map<String, dynamic> result,
  Map<String, String> roomDataUpdates,
) {
  RoomBackground.imgBackground.value =
      result[messageContent][imgBackgroundKey] ?? "";
  roomDataUpdates['room_img'] = result[messageContent][roomImgKey];
  roomDataUpdates['room_description'] = result[messageContent][roomDescriptionKey];
  roomDataUpdates['room_name'] = result[messageContent][roomNameKey];
  roomDataUpdates['room_type'] = result[messageContent]['room_type'] ?? "";
  OwnerOfRoom.isEditRoom.value = OwnerOfRoom.isEditRoom.value + 1;
  RoomHive.saveRoom(
    data: {
      "name": RoomData.instance.room.roomName ?? "",
      "ownerId": RoomData.instance.room.ownerId,
      "id": RoomData.instance.room.id,
      "cover": RoomData.instance.room.roomCover,
      "background": result[messageContent][imgBackgroundKey],
      "mode": RoomData.instance.room.mode,
      "uid": RoomData.instance.room.uidOwnerRoom,
      "luckyGiftCoins": RoomData.instance.room.luckyGiftCoins,
      "giftPrice": RoomData.instance.room.giftPrice,
      "ownerSpecialId": RoomData.instance.room.ownerSpecialId,
      'ownerIdColors': RoomData.instance.room.ownerImageColor?.color
    },
    id: RoomData.instance.room.id.toString(),
  );
}

// ---------------------------------------------------------------------------
// Kick out member (unchanged)
// ---------------------------------------------------------------------------

/// Legacy custom-kickout fallback. Moderation now flows through the UTD-Stream
/// kit (engine ban → `_banned` → the kit's own banned dialog + clean leave), so
/// this is only a defensive exit for any stray legacy `kickout` frame.
void kicKoutMember(
  Map<String, dynamic> result,
  String ownerId,
  int roomId,
  String id,
  BuildContext context,
) async {
  final ctx = SafeNavigator.context;
  if (ctx == null) return;
  await di<RoomStateManager>().exitRoomBounded(
    ctx,
    callback: () {
      Navigator.popUntil(
          context, (route) => route.settings.name == Routes.layout);
    },
  );
}

// ---------------------------------------------------------------------------
// Room entry success — UTD Kit
// ---------------------------------------------------------------------------

/// The caller's own entrance, played locally when they enter (the broadcast of it
/// is skipped by everyone else's copy of the room, which already played it).
/// Only when the user's room effects allow entrances.
void playOwnEntranceEffect(Map<String, dynamic> entroData) {
  if (MyDataModel.getInstance().roomEffects?.showEntring == true) {
    UserEntryEffect.play({"messageContent": entroData});
  }
}

void onEnterRoomSuccess() {
  // The owner's seat and mic do not wait for the 1 s the others' join messages
  // keep: nothing in them needs it, and it was seconds added to their own entry.
  if (OwnerJoinLocal.isOwner()) unawaited(_takeOwnerSeat());

  Future.delayed(const Duration(seconds: 1), () async {
    // Guard: abort if the user exited the room during the delay
    if (!di<RoomStateManager>().isInRoom || RoomData.instance.isExitingRoom) {
      return;
    }

    if (!MyDataModel.getInstance().isAnonymous) {
      // Send join message via data channel
      final joinUserData = {
          "img": MyDataModel.getInstance().profile?.image ?? "",
          "bu": MyDataModel.getInstance().extras.text('bubble'),
          "buId": MyDataModel.getInstance().extras.integer('bubble_id').toString(),
          "sender_level_img": UserTiers.of(MyDataModel.getInstance().extras).senderPlate ?? "",
          "receiver_level_img": UserTiers.of(MyDataModel.getInstance().extras).receiverPlate ?? "",
          "plate": ProfileNameLook.of(MyDataModel.getInstance().extras).emblem,
          "name_color": ProfileNameLook.of(MyDataModel.getInstance().extras).nameColor,
          "senderId": MyDataModel.getInstance().id?.toString() ?? "",
          "senderName": MyDataModel.getInstance().name ?? "",
          'type': 'message',
      };
      if (AgoraConfig.isConfigured && AgoraRoomController.instance.isActive) {
        AgoraRoomController.instance
            .sendChat("joinRoom", userData: joinUserData);
      } else {
        RoomData.instance.chatController
            ?.sendMessage("joinRoom", userData: joinUserData);
      }

      // Send user entro via data channel
      final entroData = OwnerJoinLocal.ownEntroData();
      sendRoomData(data: entroData);

      // The owner's own entrance already played when the screen came up.
      if (!OwnerJoinLocal.takePlayed()) playOwnEntranceEffect(entroData);
    }
  });
}

Future<void> _takeOwnerSeat() async {
  bool stillIn() =>
      di<RoomStateManager>().isInRoom && !RoomData.instance.isExitingRoom;
  if (!stillIn()) {
    // The entry bookkeeping may land a beat after the connection: the old fixed second, only when it is needed.
    await Future.delayed(const Duration(seconds: 1));
    if (!stillIn()) {
      OwnerJoinLocal.pendingSeat.value = false;
      return;
    }
  }

  // The microphone is asked by the kit inside takeSeat (4.0.3: through the app queue, and a refusal means no seat); asking here too showed the dialog twice.
  // Take seat 0 via UTD Kit seat controller
  if (AgoraConfig.isConfigured && AgoraRoomController.instance.isActive) {
    try {
      await OwnerJoinLocal.takeSeatThenMic(
        () => AgoraRoomController.instance.takeSeat(0),
        () async {
          await AgoraRoomController.instance
              .setMicrophoneEnabled(RoomData.instance.cachedMicState);
        },
      );
    } catch (e) {
      Methods.printLog('Owner seat (Agora) failed: $e');
      OwnerJoinLocal.pendingSeat.value = false;
    }
    return;
  }
  final controller = RoomData.instance.utdController;
  if (controller != null) {
    try {
      // Guard the owner seat/mic initialization with an overall timeout so a
      // hung connect/seat operation can never freeze the user in the room.
      // Enable mic after a short delay, and only for a seat that was taken. Publishing the mic track can throw
      // a realtime-engine exception (TrackPublishException / NegotiationError
      // / TimeoutException) when the media server is slow; this runs detached
      // so an unhandled throw would escape to the zone guard and read as a
      // crash. Guard it and record non-fatal.
      Future<bool> takeOwnerSeat() => controller.seatController
          .takeSeat(
            0,
            MyDataModel.getInstance().id.toString(),
          )
          .timeout(const Duration(seconds: 30));
      // A room the engine reopened has no seat grid: the owner sets it up (saved mode, seat count) and takes the seat again.
      await OwnerJoinLocal.takeSeatThenMic(
        () => RoomSeatGridSetup.takeThroughCurrent(takeOwnerSeat),
        () async {
          try {
            await controller.mediaController
                .setMicrophoneEnabled(RoomData.instance.cachedMicState);
          } catch (e, s) {
            Methods.recordNonFatal(e, s,
                reason: 'owner seat setMicrophoneEnabled');
          }
        },
      );
    } on TimeoutException catch (e) {
      Methods.printLog('Owner seat initialization timed out: $e');
      // Bail out gracefully so the user is not stuck on a frozen room.
      final ctx = navKey.currentContext;
      if (ctx != null) {
        await di<RoomStateManager>().exitRoomBounded(ctx);
      }
    } catch (e) {
      Methods.printLog('Owner seat initialization failed: $e');
    }
  } else {
    OwnerJoinLocal.pendingSeat.value = false;
  }
}

// ---------------------------------------------------------------------------
// User join handling — replaces UTDParticipant with the engine's Participant
// ---------------------------------------------------------------------------

// Tracks user IDs currently being fetched to prevent concurrent onUserJoined
// calls from double-removing and double-fetching the same user data.
final Set<int> _pendingUserFetches = {};

/// Clear pending user fetch tracking. Call on room exit to prevent
/// stale IDs from blocking fetches in the next room session.
void clearPendingUserFetches() {
  _pendingUserFetches.clear();
}

/// Called when a participant joins the room.
/// Accepts the engine's [Participant] (replaces old `List<UTDParticipant>`).
void onUserJoined(Participant participant) =>
    onUserJoinedId(participant.identity);

void onUserJoinedId(String participantId) async {

  // The addons that hold state of the room (the cinema's video position) bring the new member up to date.
  for (final entry in roomParticipantJoinedSlot.visible()) {
    await entry.builder(participantId);
  }

  // If I'm the active music DJ and a song is playing, sync the newly-joined
  // user so they hear the current track from the current position. Delayed so
  // the joiner's data-channel listener is ready to receive it.
  if (RoomData.instance.musicControllerUserId ==
          MyDataModel.getInstance().id.toString() &&
      RoomMediaSyncs.current.isPlaying &&
      MyDataModel.getInstance().id.toString() != participantId) {
    Future.delayed(const Duration(seconds: 2), () {
      if (RoomData.instance.musicControllerUserId !=
              MyDataModel.getInstance().id.toString() ||
          !RoomMediaSyncs.current.isPlaying) {
        return;
      }
      final payload = RoomMediaSyncs.current.buildSyncPayload();
      if (payload == null) return;
      payload['message'] = 'playMusicForOneUser';
      Methods.printLog('🎵 [music] syncing late joiner $participantId');
      sendRoomData(data: payload, userId: participantId);
    });
  }

  // Charisma is server-authoritative: a late joiner gets the live seat totals
  // from the enter-room payload and from each gift frame thereafter — there is
  // no client-side resync request/response.

  final userId = int.tryParse(participantId);
  if (userId == null) return;

  final userIds = [userId];

  // Skip IDs already being fetched — prevents a second concurrent call from
  // clearing the cache for the same user while the first fetch is in flight.
  if (_pendingUserFetches.contains(userId)) return;

  _pendingUserFetches.addAll(userIds);
  try {
    final fetchedUsers = await getUsersByIds(userIds);

    for (final entry in fetchedUsers.entries) {
      final uId = entry.value.id ?? 0;
      RoomData.instance.users[uId] = entry.value;
      await UsersCache().setUser(entry.value);
    }

    RoomData.instance.utdController?.refreshParticipants();
  } finally {
    _pendingUserFetches.removeAll(userIds);
  }
}

/// Called when a participant leaves the room. If the departing user is the
/// active shared-music DJ, release the lock and stop receiver playback.
///
/// The DJ normally broadcasts a stop (`destroyMusic`) when they end a session,
/// but an unclean leave (app killed, network drop, or exiting while paused)
/// sends nothing — without this every other client keeps [musicControllerUserId]
/// pinned to the departed DJ, so `canStartMusic()` stays false and nobody can
/// start a new music session.
void onUserLeft(Participant participant) => onUserLeftId(participant.identity);

void onUserLeftId(String leftId) {
  if (RoomData.instance.musicControllerUserId != leftId) return;

  Methods.printLog('🎵 [music] active DJ $leftId left — releasing music lock');
  if (RoomMediaSyncs.available) {
    // Mirrors the destroyMusic receiver path: stops the player AND clears
    // musicControllerUserId.
    RoomMediaSyncs.current.releaseController();
  } else {
    // No player to stop: at least clear the lock so a new DJ can start.
    RoomData.instance.musicControllerUserId = null;
  }
}

// ---------------------------------------------------------------------------
// Users cache (unchanged)
// ---------------------------------------------------------------------------


// ---------------------------------------------------------------------------
// Room setup (unchanged except removed legacy engine dependency)
// ---------------------------------------------------------------------------

void setupRoomAndUser({
  required bool isLocked,
  required String roomId,
  required BuildContext context,
}) {
  // Skip enter_room API if restoring from minimize — the room is already active.
  // On first entry utdController is null (set later by onControllerReady),
  // so this only triggers on minimize restore where the controller persists.
  final stateManager = di<RoomStateManager>();
  final isMinimizeRestore = (RoomData.instance.utdController != null ||
          (AgoraConfig.isConfigured &&
              AgoraRoomController.instance.isActive &&
              AgoraRoomController.instance.roomId == roomId)) &&
      stateManager.isInRoom &&
      stateManager.currentRoomId?.toString() == roomId;

  if (isMinimizeRestore) {
    return;
  }

  // Consume the tap-dispatch flag in all paths so it can never leak into a
  // later, unrelated entry.
  final dispatchedAtTap = RoomData.instance.takeEnterRoomDispatchedAtTap();

  if (isLocked == false) {
    // Skip the duplicate dispatch when the tap-time enter_room is already in
    // flight. Exception: if it ALREADY failed (a very fast failure can beat
    // this screen's listeners), re-dispatch so the error is delivered to the
    // now-mounted listeners and the normal error/exit flow runs.
    final tapDispatchInFlight = dispatchedAtTap &&
        di<RoomHandlerBloc>().state is! EnterRoomErrorMessageState;
    if (!tapDispatchInFlight) {
      di<RoomHandlerBloc>().add(
        EnterRoomEvent(
          isVip: ProfileNameLook.of(MyDataModel.getInstance().extras).grade,
          roomId: roomId,
          roomPassword: "",
          context,
        ),
      );
    }
  } else {
    WidgetsBinding.instance.addPostFrameCallback((_) {
      di<RoomHandlerBloc>().add(
        EmitCachedRoomDataEvent(RoomData.instance.room),
      );
    });
  }

  final user = UserInRoomModel.fromMyData(MyDataModel.getInstance());

  RoomData.instance.users[MyDataModel.getInstance().id ?? -1] = user;

  // (Firestore room_users mirror removed — the Hive cache + backend are the
  // only stores now.)
  UsersCache().setUser(user);
}

// ---------------------------------------------------------------------------
// Secondary data loading
// ---------------------------------------------------------------------------

void loadSecondaryData({
  required String roomId,
  required String? userCoins,
}) {
  RoomBackground.imgBackground.value =
      RoomData.instance.room.roomBackground ?? "";

  applyRoomEntered(
    room: RoomData.instance.room,
    roomId: roomId,
    userCoins: userCoins,
  );

  if (!di<GamesImagesBloc>().state.state.isLoaded) {
    di<GamesImagesBloc>().add(const FetchGamesImagesEvent());
  }

  // Admin membership is seeded from the engine (see RoomData.wireRoleSync),
  // not from the app-backend `room.admins` list.
}

// ---------------------------------------------------------------------------
// Room mode change — backend handles via _mode_change event
// ---------------------------------------------------------------------------

void handleRoomModeChangeNew({
  required String mode_id,
}) {
  RoomData.instance.room.mode = mode_id;

  RoomHive.saveRoom(
    data: {
      "name": RoomData.instance.room.roomName ?? "",
      "ownerId": RoomData.instance.room.ownerId,
      "id": RoomData.instance.room.id,
      "cover": RoomData.instance.room.roomCover,
      "background": RoomData.instance.room.roomBackground,
      "mode": mode_id,
      "uid": RoomData.instance.room.uidOwnerRoom,
      "luckyGiftCoins": RoomData.instance.room.luckyGiftCoins,
      "giftPrice": RoomData.instance.room.giftPrice,
      "ownerSpecialId": RoomData.instance.room.ownerSpecialId,
      'ownerIdColors': RoomData.instance.room.ownerImageColor?.color,
    },
    id: RoomData.instance.room.id.toString(),
  ).catchError((e) {
    if (kDebugMode) {
      debugPrint('handleRoomModeChangeNew: cache persist failed: $e');
    }
  });
}

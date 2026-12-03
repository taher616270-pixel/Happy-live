import 'package:general/src/components/user_tiers/user_tiers.dart';
import 'package:general/src/components/utd_stream/room_user_fields.dart' show RoomOwnedMyDataFields;
import 'package:general/src/core/base/places.dart';
import 'package:general/src/components/person_look/user_look.dart';
import 'package:general/src/features/live/live_user_fields.dart';
import 'package:general/src/features/live/presentation/widgets/live_follow_host_button.dart' show seededFollowState;
import 'package:general/src/features/live/engine/equality_value_notifier.dart';
import 'package:general/src/features/live/engine/live_engine_session.dart';
import 'package:general/src/features/live/engine/live_entered.dart';
import 'package:general/src/features/live/engine/users_directory.dart';
import 'package:general/src/components/utd_stream/users_cache.dart';
import 'dart:async';
import 'package:general/src/features/live/engine/stream_bearer_refresher.dart';
import 'package:general/src/features/live/presentation/taps/live_taps_controller.dart';

import 'package:general/src/features/live/engine/live_scene.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/live/api.dart';
// TEMP — تشخيص تكرار التسليم، يُزال بعد الحسم
import 'package:general/src/components/utd_stream/duplicate_log.dart';
import 'package:general/src/features/live/engine/rtm_handler.dart';
import 'package:utd_media_client/utd_media_client.dart' show Participant;
import 'package:utd_live_room_kit/utd_live_room_kit.dart' as live;
import 'package:general/src/features/live/engine/live_chat_tabs.dart';
import 'package:general/src/features/live/engine/models/stream_model.dart';
import 'package:general/src/components/utd_stream/user_entry_effect.dart';

/// Share of the SCREEN the kit's PK panes take (`UTDPkConfig.paneHeightFraction`).
///
/// Single source: the room screen configures the kit with it and the chat
/// column sizes itself against it. It used to be written twice — `0.55` in the
/// room screen and a hand-derived `0.45` in the chat column — so one could be
/// changed without the other.
///
/// NOTE (board #48): measured from two real captures the panes occupy ~43% of
/// the screen, which matches the kit's own `0.42` default, not the 0.55 we
/// send. utd_live_room_kit 3.7.2 may be ignoring the property; that is with
/// the kit team. This constant only guarantees the two call sites agree —
/// nothing here assumes the kit honours it.
const double kPkPaneHeightFraction = 0.55;

/// What is left of the chat band once the PK panes are painted over it.
const double kPkFreeHeightFraction = 1 - kPkPaneHeightFraction;

/// Live (video) room state container — the live room's own singleton, forked
/// off the audio room's [RoomData].
///
/// It OWNS the live-only state: the live kit controller and the live room's RTM
/// (data-channel) wiring. It DELEGATES the genuinely shared room state ([room],
/// [myCoins], [minimizeGiftFamous]) to [LiveEngineSession], because the app-wide gift
/// engine (RtmHandler / LiveMessageProcessor / GiftController and the gift blocs)
/// is controller-agnostic and reads/writes the shared `LiveEngineSession` — those pieces
/// are shared infrastructure, not audio-room chrome. The live room drives that
/// shared engine from its OWN controller's data stream (see [initRtm]).
class LiveRoomData {
  LiveRoomData._();
  static final LiveRoomData instance = LiveRoomData._();

  // ========== Live controller (moved off RoomData) ==========
  final ValueNotifier<live.UTDRoomController?> _controllerNotifier =
      ValueNotifier<live.UTDRoomController?>(null);

  ValueNotifier<live.UTDRoomController?> get liveControllerNotifier =>
      _controllerNotifier;

  live.UTDRoomController? get liveController => _controllerNotifier.value;
  set liveController(live.UTDRoomController? value) =>
      _controllerNotifier.value = value;

  live.UTDChatController? get chatController => liveController?.chatController;

  /// Where gifts fly to in a broadcast: the host's header avatar and the
  /// visitors bar. The header sets them while it is mounted; reset clears them.
  /// Gifts read them through [LiveSeatMap].
  GlobalKey? hostAvatarKey;
  GlobalKey? visitorsBarKey;

  // ========== Per-stage guest gift counter (المسّات) ==========
  /// Gift value each CURRENTLY-SEATED guest received during THIS stage stint,
  /// keyed by userId. Shown on the guest tile; a guest who leaves the stage
  /// and comes back starts from zero (owner spec). Wired to seat changes in
  /// [watchGuestSeats].
  final ValueNotifier<Map<String, int>> guestStageTouches =
      ValueNotifier(const {});

  Set<String> _seatedGuests = {};
  VoidCallback? _seatsListener;
  live.UTDRoomController? _seatsController;

  /// Adds [amount] to every seated recipient in [recipientIds]. No-op for
  /// recipients who aren't on stage.
  void addGuestStageTouches(Iterable<String> recipientIds, int amount) {
    if (amount <= 0) return;
    final current = Map<String, int>.from(guestStageTouches.value);
    var changed = false;
    for (final id in recipientIds) {
      if (!_seatedGuests.contains(id)) continue;
      current[id] = (current[id] ?? 0) + amount;
      changed = true;
    }
    if (changed) guestStageTouches.value = current;
  }

  /// Starts tracking seat occupancy on [controller]: a newly seated guest
  /// starts at 0, a guest who left the stage is dropped (so a re-join starts
  /// fresh). Idempotent per controller.
  void watchGuestSeats(live.UTDRoomController controller) {
    if (_seatsController == controller) return;
    _unwatchGuestSeats();
    _seatsController = controller;
    _seatsListener = () => updateSeatedGuests({
          for (final seat in controller.seatController.seats.value)
            if (seat.isOccupied && (seat.occupantUserId?.isNotEmpty ?? false))
              seat.occupantUserId!,
        });
    controller.seatController.seats.addListener(_seatsListener!);
    _seatsListener!();
  }

  /// Applies a new stage roster: guests who left lose their stint counter,
  /// newly seated guests start at 0 (unless [seedGuestStageTouches] already
  /// put a server total under their id).
  void updateSeatedGuests(Set<String> seated) {
    if (setEquals(seated, _seatedGuests)) return;
    final current = Map<String, int>.from(guestStageTouches.value);
    current.removeWhere((id, _) => !seated.contains(id));
    for (final id in seated) {
      current.putIfAbsent(id, () => _seededTouches[id] ?? 0);
    }
    _seatedGuests = seated;
    guestStageTouches.value = current;
  }

  /// Server totals for the guests already on stage, keyed by userId.
  ///
  /// Without this the counter is built ONLY from the gift events THIS device
  /// witnessed while inside the room: whoever entered early accumulates and
  /// whoever entered late starts at zero and stays there. Measured on two
  /// simultaneous captures of the same broadcast (2026-09-20): the host saw a
  /// guest at 36000, a viewer who joined later saw the same guest at 0.
  ///
  /// The seed survives a re-seat (it is the guest's server-side total, not a
  /// stint delta), and is cleared with the room in [_unwatchGuestSeats].
  Map<String, int> _seededTouches = const {};

  void seedGuestStageTouches(Map<String, int> totals) {
    _seededTouches = Map<String, int>.unmodifiable(totals);
    final current = Map<String, int>.from(guestStageTouches.value);
    var changed = false;
    totals.forEach((id, total) {
      if (!_seatedGuests.contains(id)) return;
      if ((current[id] ?? 0) >= total) return;
      current[id] = total;
      changed = true;
    });
    if (changed) guestStageTouches.value = current;
  }

  void _unwatchGuestSeats() {
    if (_seatsListener != null) {
      _seatsController?.seatController.seats.removeListener(_seatsListener!);
      _seatsListener = null;
    }
    _seatsController = null;
    _seatedGuests = {};
    _seededTouches = const {};
    guestStageTouches.value = const {};
  }

  // ========== Who is in the room (one list, every device) ==========
  /// The people in the live room right now, as THIS device can know them.
  ///
  /// [live.UTDRoomController.participants] alone is not that list.
  /// utd_live_room_kit 3.7.2 fills its participant registry from
  /// `ParticipantConnectedEvent` only — `_seedRegistry()` in
  /// `utd_room_controller.dart` is reachable from the metadata-changed handler
  /// and from nowhere else, so it never runs on connect. A device that joins an
  /// ALREADY-POPULATED room therefore learns about the people who arrived
  /// AFTER it and about nobody else. The host, who was there first, sees
  /// everyone; a late viewer sees a head count of one or two and renders no
  /// name for guests who were already on stage. Both symptoms were measured on
  /// two simultaneous captures of one broadcast (2026-09-20): host 3 viewers /
  /// guest named, viewer 1 viewer / guest name blank.
  ///
  /// The media session itself is complete on every device, so the app unions
  /// the registry with `roomManager`'s own participants. Reported to the kit
  /// team; this union stays correct either way (a seeded registry just makes
  /// the second half redundant).
  static List<live.UTDParticipant> participantsOf(
      live.UTDRoomController? controller) {
    if (controller == null) return const [];
    return mergeParticipants(
      registry: controller.participants,
      session: [
        controller.roomManager.localParticipant,
        ...controller.roomManager.remoteParticipants,
      ].whereType<Participant>().map(_participantOf).toList(),
      // The PK opponent publishes into this room but is not a member of it —
      // the kit filters them out of `participants` and the union must not put
      // them back.
      pkOpponent: controller.pkOpponentIdentity,
    );
  }

  static live.UTDParticipant _participantOf(Participant p) =>
      live.UTDParticipant(
        id: p.identity.toString(),
        name: p.name,
        isMicEnabled: p.isMicrophoneEnabled(),
        isSpeaking: p.isSpeaking,
        attributes: Map<String, String>.from(p.attributes),
      );

  /// [registry] first (it carries the kit's decoded roles/attributes), then
  /// whoever only the media session knows about.
  static List<live.UTDParticipant> mergeParticipants({
    required List<live.UTDParticipant> registry,
    required List<live.UTDParticipant> session,
    String? pkOpponent,
  }) {
    final byId = <String, live.UTDParticipant>{};
    for (final p in [...registry, ...session]) {
      if (p.id.isEmpty || p.id == pkOpponent) continue;
      byId.putIfAbsent(p.id, () => p);
    }
    return List<live.UTDParticipant>.unmodifiable(byId.values);
  }

  // ========== Shared room state (single source = RoomData) ==========
  // The gift engine and RoomStateManager keep these in RoomData; the live UI
  // reaches them through LiveRoomData so live files don't reference RoomData.

  /// The current live room (the enter-room response). Assigned by the foreground
  /// widget's enter-room listener once `EnterLiveSuccesMessageState` arrives, and
  /// cleared on [reset]. Reading [room] before the response throws — code that
  /// can run on the live screen's FIRST frame (the screen/chat/overlay all build
  /// before enter-room completes) must use [roomOrNull] (or its own widget data)
  /// instead, otherwise the first live-room entry per launch crashes.
  StreamModel? _room;
  StreamModel get room => _room!;
  set room(StreamModel value) {
    _room = value;
    // The header, gift button and share sheet read the same room from the engine session: it gets the enter-room response too.
    LiveEngineSession.instance.room = value;
    // Seed the follow pill from the enter-room response (true = pill hidden;
    // the default true keeps it hidden until the server state is known).
    followsHost.value = seededFollowState(value);
    LiveChatTabs.enabled.value = value.chatTabsEnabled;
    if (_adminsCompleter != null && !_adminsCompleter!.isCompleted) {
      _adminsCompleter!.complete(value.admins ?? const []);
    }
  }

  /// Whether the LOCAL user follows the host of the current broadcast.
  /// Seeded from enter_room's `is_following_owner`; flipped to true the moment
  /// the user taps the live "متابعة" pill (LiveFollowHostButton). Defaults to
  /// true so the pill never flashes before the enter-room response lands.
  final ValueNotifier<bool> followsHost = ValueNotifier<bool>(true);

  bool _followAnnounced = false;

  /// Called whenever the LOCAL user follows [userId] from ANY in-live entry
  /// point (broadcast-card pill, details-sheet pill, in-room profile). No-op
  /// outside a live session or when [userId] isn't the host. Hides the pill
  /// everywhere and posts ONE "«فلان» followedLive" chat line per session —
  /// the sentinel is localized in LiveMessagesView (same pattern as
  /// likedLive / sharedLive); the guard keeps API retries from spamming.
  void noteHostFollowed(int userId) {
    final ownerId = roomOrNull?.ownerId;
    if (ownerId == null || userId != ownerId) return;
    followsHost.value = true;
    if (_followAnnounced) return;
    final chat = chatController;
    if (chat == null) return;
    _followAnnounced = true;
    final me = MyDataModel.getInstance();
    chat.sendMessage(
      '${me.name ?? ''} followedLive',
      userData: {
        'img': me.profile?.image ?? '',
        'senderId': me.id?.toString() ?? '',
        'senderName': me.name ?? '',
        'type': 'message',
      },
    );
  }

  /// Resolves with the room's backend admin list the moment the enter-room
  /// response lands (immediately if it already did). Used by the live kit's
  /// token step so a room admin joins with an `admin` token instead of an
  /// `audience` one — the engine enforces token-baked permissions, so seeding
  /// adminIds after connect was too late and admins lost their powers on every
  /// broadcast restart (owner report 2026-06-11).
  Completer<List<String>>? _adminsCompleter;
  Future<List<String>> get adminsWhenLoaded {
    final loaded = _room;
    if (loaded != null) return Future.value(loaded.admins ?? const []);
    _adminsCompleter ??= Completer<List<String>>();
    return _adminsCompleter!.future;
  }

  /// Null-safe view of [room] for paths that may run before the enter-room
  /// response (initial frame of the live screen / chat list / side overlay).
  StreamModel? get roomOrNull => _room;

  EqualityValueNotifier<String> get myCoins => LiveEngineSession.instance.myCoins;
  EqualityValueNotifier<bool> get minimizeGiftFamous =>
      LiveEngineSession.instance.minimizeGiftFamous;

  // ========== RTM (data-channel) wiring — live only ==========
  RtmHandler? rtmHandler;
  final List<StreamSubscription<dynamic>> _rtmSubs = [];
  bool _rtmActive = false;
  final Set<int> _pendingUserFetches = {};

  // Admin/role sync bound to the LIVE controller — mirror of RoomData's role
  // sync, which is typed to the audio kit and can't take a live controller.
  // Writes the SHARED RoomData.adminsInRoom that every admin gate reads.
  StreamSubscription<live.UTDRoleChangeEvent>? _roleSub;
  VoidCallback? _roleConnListener;
  live.UTDRoomController? _roleSyncController;

  /// Subscribes the live controller's data channel + participant streams to the
  /// (shared) gift engine, so incoming gift / lucky-box / entry / PK overlays
  /// fire in the live room. Mirrors [RoomData.initRtm] but bound to the LIVE
  /// controller. Idempotent.
  void initRtm({
    required String roomId,
    required String userModelId,
    required bool isHost,
    required TickerProvider tickerProvider,
  }) {
    final controller = liveController;
    if (_rtmActive || controller == null) return;

    rtmHandler = RtmHandler(
      roomId: roomId,
      userModelId: userModelId,
      isHost: isHost,
      tickerProvider: tickerProvider,
    );
    rtmHandler!.contextSupplier = () => navKey.currentState!.context;

    // The frame stream, not dataStream: same frames, plus the sender identity
    // (null = server API) the processor needs to trust a frame.
    _rtmSubs.add(
      controller.roomManager.dataFrameStream.listen((frame) {
        final ctx = navKey.currentState?.context;
        if (ctx == null) return;
        rtmHandler?.onDataReceived(
          frame.payload,
          ctx,
          senderIdentity: frame.senderIdentity,
        );
      }),
    );

    // TEMP — تشخيص تكرار التسليم، يُزال بعد الحسم
    // Same frames as dataStream above, plus the engine's per-send id, which is
    // the only thing that separates a transport duplicate from a repeated send.
    _rtmSubs.add(
      controller.roomManager.dataFrameStream.listen((frame) {
        logDuplicate(
          surface: 'live',
          payload: frame.payload,
          id: frame.id,
          senderIdentity: frame.senderIdentity,
        );
      }),
    );

    _rtmSubs.add(
      controller.roomManager.participantJoinedStream.listen(_onUserJoined),
    );

    // Admin/role sync bound to the LIVE controller. Writes the shared
    // RoomData.adminsInRoom that every admin gate reads.
    _wireRoleSync(controller);

    // Tap-hearts session (التكبيس): per-broadcast counter + pulse batching.
    // Seeded from the enter-room payload's `live_taps_total`, so a device
    // joining a broadcast that has already been tapped shows the number
    // everyone else is looking at instead of starting its own count at zero.
    // initRtm only runs once `room` is set (see the race guard in
    // LiveForegroundWidget), so the value is there by now.
    LiveTapsController.instance.start(
      roomId,
      initialTotal: roomOrNull?.tapsTotal ?? 0,
    );

    _rtmActive = true;
  }

  // ========== Admin/role sync (live controller) ==========

  /// Wires admin role sync to [controller]: seeds the shared
  /// [RoomData.adminsInRoom] from the app's enter-room admin list, keeps it in
  /// sync via live `_role_change` deltas, and re-seeds on reconnect. Mirror of
  /// `RoomData.wireRoleSync` but bound to the LIVE controller. Idempotent.
  void _wireRoleSync(live.UTDRoomController controller) {
    _unwireRoleSync();
    _roleSyncController = controller;

    // Initial seed of the admin map from the app backend (enter-room response).
    _seedAdmins(controller);

    // Live updates: a role change adds/removes admin membership.
    _roleSub = controller.roleChangeStream.listen((e) {
      if (e.identity.isEmpty) return;
      if (e.role == 'admin') {
        LiveEngineSession.instance.adminsInRoom[e.identity] = e.identity;
      } else {
        LiveEngineSession.instance.adminsInRoom.remove(e.identity);
      }
      LiveEngineSession.instance.bumpRoleVersion();
    });

    // On reconnect, re-apply the backend baseline ADDITIVELY so in-session
    // promotions (live `_role_change` deltas already in adminsInRoom) survive.
    _roleConnListener = () {
      if (controller.isConnected) _seedAdmins(controller, merge: true);
    };
    controller.connectionState.addListener(_roleConnListener!);
  }

  void _unwireRoleSync() {
    _roleSub?.cancel();
    _roleSub = null;
    if (_roleConnListener != null) {
      _roleSyncController?.connectionState.removeListener(_roleConnListener!);
      _roleConnListener = null;
    }
    _roleSyncController = null;
  }

  /// Seeds the shared [RoomData.adminsInRoom] from the app's enter-room admin
  /// list ([StreamModel.admins]) — the app backend is the source of truth.
  /// When [merge] is true (reconnect) the baseline is added without clearing, so
  /// live promotions already in the map survive; when false it is reset.
  void _seedAdmins(live.UTDRoomController controller, {bool merge = false}) {
    try {
      final admins = <String>{
        for (final id in (room.admins ?? const <String>[]))
          if (id.isNotEmpty) id,
      };
      // Fold in the local user's own role so a rejoining admin's gates are
      // correct immediately.
      final localId = controller.roomManager.localParticipant?.identity;
      if (localId != null &&
          controller.getParticipantRole(localId) == 'admin') {
        admins.add(localId);
      }
      if (!merge) LiveEngineSession.instance.adminsInRoom.clear();
      LiveEngineSession.instance.adminsInRoom.addEntries(
        admins.map((id) => MapEntry(id, id)),
      );
      LiveEngineSession.instance.bumpRoleVersion();
    } catch (e) {
      Methods.printLog('live _seedAdmins error: $e');
    }
  }

  void disposeRtm() {
    _unwireRoleSync();
    for (final sub in _rtmSubs) {
      sub.cancel();
    }
    _rtmSubs.clear();
    rtmHandler?.dispose();
    rtmHandler = null;
    _rtmActive = false;
    _pendingUserFetches.clear();
  }

  /// Fetches + caches a newly-joined participant's profile (so avatars/names
  /// resolve), then refreshes the live tiles. No seat/music/youtube logic
  /// (those are audio-room concerns).
  void _onUserJoined(Participant participant) async {
    final userId = int.tryParse(participant.identity);
    if (userId == null || _pendingUserFetches.contains(userId)) return;
    _pendingUserFetches.add(userId);
    try {
      final fetched = await getUsersByIds([userId]);
      for (final entry in fetched.entries) {
        LiveEngineSession.instance.users[entry.value.id ?? 0] = entry.value;
        await UsersCache().setUser(entry.value);
      }
      liveController?.refreshParticipants();
    } finally {
      _pendingUserFetches.remove(userId);
    }
  }

  // ========== Room entry (live) ==========

  /// Live-room entry sequence: announce join + entry effect, and load secondary
  /// data (gift price, background, charisma, music volume). Unlike the audio
  /// room it does NOT take a seat, request mic permission, or enable the mic —
  /// the live host publishes the camera through the kit's "Go Live" flow.
  void onEnterLiveRoomSuccess() {
    // Defense in depth for the connect/enter_room race: the caller
    // (LiveForegroundWidget._handleConnection) only invokes this once the room
    // is assigned, but reading `room` (`_room!`) here was a live fatal — keep
    // this method itself unable to crash on a missing room.
    final enteredRoom = roomOrNull;
    if (enteredRoom == null) {
      Methods.recordNonFatal(
        StateError('onEnterLiveRoomSuccess before enter_room response'),
        StackTrace.current,
        reason: 'live entry sequence skipped — room not assigned yet',
      );
      return;
    }
    applyLiveEntered(
      room: enteredRoom,
      roomId: enteredRoom.streamId.toString(),
      userCoins: '${MyDataModel.getInstance().myStore?.coinsNew}',
    );

    Future.delayed(const Duration(seconds: 1), () {
      if (!Places.flag('room.stage', 'inRoom') || LiveEngineSession.instance.isExitingRoom) {
        return;
      }
      final me = MyDataModel.getInstance();

      // Hidden entry (pack 17, "anonymous man") — see `MyDataModel
      // .hasHiddenRoomEntry` and room_controller.dart's `onEnterRoomSuccess`
      // for the audio-room twin of this gate (#30).
      if (me.isAnonymous) return;

      chatController?.sendMessage(
        "joinRoom",
        userData: {
          "img": me.profile?.image ?? "",
          "bu": me.extras.text('bubble') ?? "",
          "buId": me.extras.integer('bubble_id').toString(),
          "sender_level_img": UserTiers.of(me.extras).senderPlate ?? "",
          "receiver_level_img": UserTiers.of(me.extras).receiverPlate ?? "",
          "plate": UserLook.of(me.extras).emblem,
          "name_color": UserLook.of(me.extras).nameColor,
          "senderId": me.id?.toString() ?? "",
          "senderName": me.name ?? "",
          'type': 'message',
        },
      );

      final entroData = {
        "message": "userEntro",
        "userId": me.id.toString(),
        "wabbleId": me.extras.integer('wabble_id', -1) ?? -1,
        "entroImg": me.intro,
        "entroImgId": me.introId,
        "entroType": me.introType,
        'userName': me.name,
        'userVip': UserLook.of(me.extras).grade,
        'userImge': me.profile?.image,
        'vip': ((UserLook.of(me.extras).grade) > 0) ? true : false,
      };
      sendLiveRoomData(data: entroData);

      if (me.roomEffects?.showEntring == true) {
        UserEntryEffect.play({
          "messageContent": entroData,
        });
      }
    });
  }

  /// Broadcasts a data-channel message via the LIVE controller. Mirrors the
  /// audio `sendRoomData` wire contract: `{"messageContent": {..}}`.
  void sendLiveRoomData({required Map<String, dynamic> data, String? userId}) {
    final controller = liveController;
    if (controller == null) return;
    final inner = data['messageContent'];
    final Map<String, dynamic> content =
        inner is Map ? Map<String, dynamic>.from(inner) : data;
    final payload = {"messageContent": content};
    if (userId != null) {
      controller.sendTargetedMessage(payload, [userId]);
    } else {
      controller.sendRoomMessage(payload);
    }
  }

  /// Tears down live state on room exit. Called from the live exit / teardown
  /// path. Does not touch [RoomData] (audio state).
  void reset() {
    // Features holding per-room state (gift self-heal, queued gifts) let go.
    unawaited(runLiveSessionCleanups());
    LiveChatTabs.enabled.value = LiveChatTabs.defaultEnabled;
    LiveTapsController.instance.stop();
    disposeRtm();
    _unwatchGuestSeats();
    // Stop renewing the engine bearer: the session it belonged to is over.
    StreamBearerRefresher.instance.stop();
    liveController = null;
    // What addons keep per broadcast (the camera processor of live_beauty) lets go.
    for (final e in liveSessionEndSlot.visible()) {
      e.builder();
    }
    // Drop the lucky-gift fly targets the live header registered (host avatar +
    // visitor avatars + bar area) so they can't leak into the next room.
    LiveEngineSession.instance.seatAvatarKeys.clear();
    hostAvatarKey = null;
    visitorsBarKey = null;
    // Clear the room so the next entry's first frame can't read a previous
    // room's data (rule/intro/admins). Early readers use [roomOrNull].
    _room = null;
    LiveEngineSession.instance.clearRoom();
    followsHost.value = true;
    _followAnnounced = false;
    // Release any token step still waiting on admins (it falls back to
    // audience) and start the next room with a fresh completer.
    if (_adminsCompleter != null && !_adminsCompleter!.isCompleted) {
      _adminsCompleter!.complete(const []);
    }
    _adminsCompleter = null;
  }
}

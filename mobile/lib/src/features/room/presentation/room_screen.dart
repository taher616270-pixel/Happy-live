import 'package:general/src/features/room/engine/participant_avatar.dart';
import 'package:general/src/features/room/room_trace.dart';
import 'package:general/src/components/utd_stream/early_stream_token.dart';
import 'package:general/src/features/room/domain/entities/room_entity.dart';
import 'package:general/src/components/utd_stream/join_timeline.dart';
import 'package:general/src/components/utd_stream/stream_composer_gate.dart';
import 'package:general/src/components/id_look/id_look_entity.dart';
import 'package:general/src/features/room/room_state_manager.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/features/room/presentation/engine_state/room_connection_trace.dart';
import 'package:general/src/features/room/presentation/engine_state/room_engine_state.dart';
import 'package:general/src/features/room/presentation/engine_state/room_engine_overlay.dart';
import 'package:general/src/features/room/presentation/engine_state/room_reconnecting_banner.dart';
import 'package:general/src/features/room/presentation/engine_state/room_mic_denied_notice.dart';
import 'package:general/src/features/room/presentation/engine_state/room_seat_grid_setup.dart';
import 'package:general/src/features/room/presentation/engine_state/room_seat_lost_notice.dart';
import 'package:general/src/features/room/presentation/engine_state/room_offline_bottom_bar.dart';
import 'package:general/src/features/room/engine/room_token_latch.dart';
import 'dart:async';
import 'package:general/src/features/room/presentation/gifts/transport/room_gift_transport.dart';
import 'dart:io';
import 'package:audio_session/audio_session.dart';
import 'package:general/src/core/utils/permission_request.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/engine/stream_config.dart';
import 'package:general/src/features/room/engine/agora_config.dart';
import 'package:general/src/features/room/engine/agora_room_controller.dart';
import 'package:general/src/features/room/presentation/agora_room_body.dart';
import 'package:general/src/features/room/engine/stream_bearer_refresher.dart';
import 'package:general/src/features/room/engine/stream_token_service.dart';
import 'package:general/src/features/room/presentation/room_minimizer.dart';
import 'package:general/src/features/room/presentation/owner_join_local.dart';
import 'package:general/src/features/room/presentation/component/seat_config/seat_presence_guard.dart';
import 'package:general/src/features/room/room_connect_guard.dart';
import 'package:general/src/core/utils/app_lifecycle_signal.dart';
import 'package:general/src/features/room/presentation/room_banned_dialog.dart';
import 'package:general/src/features/room/presentation/engine_state/room_ban_notice.dart';
import 'package:general/src/features/room/presentation/component/room_header/exit_room/exit_side_panel_overlay.dart';
import 'package:general/src/features/room/presentation/component/seat_config/empty_seat_widget.dart';
import 'package:general/src/features/room/presentation/component/seat_config/locked_seat_widget.dart';
import 'package:general/src/features/room/presentation/component/seat_config/scene_mode_seats.dart';
import 'package:general/src/features/room/presentation/component/seat_config/seat_avatar_widget.dart';
import 'package:general/src/features/room/api.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/features/room/presentation/component/messages/tabbed_messages_view.dart';
import 'package:general/src/features/room/presentation/component/buttom_bar/buttom_bar_widget.dart';
import 'package:general/src/features/room/presentation/component/widgets/seat_options_sheet.dart';
import 'package:general/src/features/room/engine/room_chat_tabs.dart';
import 'package:general/src/features/profile/profile_reads.dart';

/// Asks for the room's stream token at the tap, beside the enter-room request and the route push; the screen's token
/// provider takes it ([EarlyStreamToken.take]). The role is left to the server, which knows who owns and who administers.
void startEarlyRoomToken(RoomEntity room) {
  final roomId = room.id.toString();
  final isHost = MyDataModel.getInstance().id == room.ownerId;
  final seatParams = UTDAudioRoom.resolveTokenSeatParams(
    layoutMode: room.mode ?? '3',
    isHost: isHost,
    modes: RoomScreenState.buildRoomModes(),
  );
  EarlyStreamToken.start(
    roomId,
    () => StreamTokenService.fetchResult(
      roomName: roomId,
      service: 'rooms',
      roomOwnerId: room.ownerId.toString(),
      seatCount: seatParams.seatCount,
      seatMode: seatParams.seatMode,
      hostSeat: seatParams.hostSeat,
      modeId: seatParams.modeId,
    ),
  );
}

class RoomScreen extends StatefulWidget {
  final MyDataModel userModel;
  final String roomId;
  final String ownerId;
  final bool isHost;
  final bool isLocked;
  final bool? isGame;
  final bool? isExit;
  final bool? fromDynamicLink;
  final Object? entryPayload;
  final String? specialIdImage;
  final ImageColorEntity? imageColorEntity;

  const RoomScreen({
    super.key,
    required this.userModel,
    required this.isHost,
    required this.isLocked,
    required this.roomId,
    required this.ownerId,
    this.isGame,
    this.isExit,
    this.fromDynamicLink,
    this.entryPayload,
    this.specialIdImage,
    this.imageColorEntity,
  });

  @override
  State<RoomScreen> createState() => RoomScreenState();
}

class RoomScreenState extends State<RoomScreen> with TickerProviderStateMixin {
  static Map<String, GlobalKey> get seatAvatarKeys =>
      RoomSession.instance.seatAvatarKeys;
  static Map<int, String> get seatAvatarIds =>
      RoomSession.instance.seatAvatarIds;

  /// Live subscription to audio-output device changes, so the room re-routes
  /// audio the moment a Bluetooth headset connects/disconnects mid-session.
  StreamSubscription<Set<AudioDevice>>? _audioDevicesSub;

  /// Where the engine connection is. The room is on screen whatever it says (see [RoomEngineOverlay]).
  final RoomEngineState _engine = RoomEngineState();

  /// The kit's connection state, one line per change in the release log (`[ROOM_CONN]`).
  RoomConnectionTrace? _connTrace;

  /// Sets the seat grid up when the kit says the room has none (see [RoomSeatGridSetup]), and the seat error it traces.
  RoomSeatGridSetup? _seatGrid;
  ValueListenable<UTDSeatError?>? _seatErrors;
  VoidCallback? _seatErrorTrace;

  /// The header the kit draws, so the overlay starts under it.
  final GlobalKey _headerKey = GlobalKey();

  double _headerBottom() {
    final box = _headerKey.currentContext?.findRenderObject();
    if (box is! RenderBox || !box.hasSize) return MediaQuery.paddingOf(context).top + 96;
    return box.localToGlobal(Offset.zero).dy + box.size.height;
  }

  UTDRoomMode? _entryMode() {
    final id = RoomData.instance.roomOrNull?.mode ?? '3';
    for (final m in buildRoomModes()) {
      if (m.id == id) return m;
    }
    return null;
  }

  /// The grid setup of this room: the host or an admin, the saved mode and its seat count (see [RoomSeatGridSetup]).
  void _watchSeatGrid(UTDRoomController controller) {
    _unwatchSeatGrid();
    final seats = controller.seatController;
    _seatGrid = RoomSeatGridSetup.current = RoomSeatGridSetup(
      canSetup: () => RoomSeatGridSetup.mayOpenRoom(
        isHost: widget.isHost,
        me: MyDataModel.getInstance().id.toString(),
        ownerId: RoomData.instance.roomOrNull?.ownerId.toString(),
        admins: RoomData.instance.roomOrNull?.admins ?? const <String>[],
        adminsInRoom: RoomData.instance.adminsInRoom.keys,
      ),
      lastErrorCode: () => seats.lastSeatError.value?.code,
      setup: () async {
        final id = RoomData.instance.roomOrNull?.mode;
        if (id == null) return false;
        return seats.setupSeats(
          identity: MyDataModel.getInstance().id.toString(),
          seatCount: controller.resolveMode(id).seatCount,
          seatMode: seats.seatMode.value,
          modeId: id,
          occupantPolicy: 'retain',
        );
      },
    );
    void trace() {
      final code = seats.lastSeatError.value?.code;
      if (code != null) roomTrace('ROOM_CONN', 'seat error code=$code');
    }

    _seatErrors = seats.lastSeatError..addListener(trace);
    _seatErrorTrace = trace;
  }

  void _unwatchSeatGrid() {
    _seatGrid?.dispose();
    _seatGrid = null;
    final trace = _seatErrorTrace;
    if (trace != null) _seatErrors?.removeListener(trace);
    _seatErrors = null;
    _seatErrorTrace = null;
  }

  /// Try the engine again: the room widget gets a new key (a new connect), and nothing else starts over - the room was entered once, by the
  /// manager, before this screen, and is not entered again.
  void _retryEngine() {
    setState(() => _engine.retry());
  }

  /// Watches the one connect this screen owns: see [RoomConnectGuard] for the
  /// measurement this exists for.
  late final RoomConnectWatchdog _connectWatchdog = RoomConnectWatchdog(
    onSuspect: _reportSuspectConnect,
  );

  UTDRoomController? _watchedController;
  VoidCallback? _connectionWatchListener;

  void _onLifecycleChanged() =>
      _connectWatchdog.lifecycleChanged(AppLifecycleSignal.state.value);

  /// Arms the watchdog for this entry and defers every permission dialog until
  /// the room is actually connected and on screen.
  void _watchRoomConnect(UTDRoomController controller) {
    _stopWatchingConnect();
    _watchedController = controller;
    _connectWatchdog.connectStarted();
    AppLifecycleSignal.state.addListener(_onLifecycleChanged);

    void onConnectionChanged() {
      if (!mounted) return;
      if (!controller.isConnected) return;
      _connectWatchdog.connected();
      JoinTimeline.mark('connected');
      _engine.connected();
      _watchFirstAudio(controller);
      _stopWatchingConnect();
      _requestBluetoothWhenSafe(controller);
    }

    _connectionWatchListener = onConnectionChanged;
    controller.connectionState.addListener(onConnectionChanged);
    // The room can already be connected on a minimize/PiP restore, where the
    // notifier never fires again and the listener above would wait forever.
    onConnectionChanged();
  }

  ValueNotifier<Set<String>>? _speakers;

  /// The first moment someone is heard speaking in the room (the kit has no hook for the first audio frame; this is the earliest signal it gives).
  void _watchFirstAudio(UTDRoomController controller) {
    _stopWatchingAudio();
    if (_othersSpeaking(controller.activeSpeakers.value)) {
      JoinTimeline.mark('firstAudio');
      return;
    }
    _speakers = controller.activeSpeakers..addListener(_onSpeakers);
  }

  /// Someone other than me is heard: my own voice is not the audio of the room arriving.
  static bool _othersSpeaking(Set<String> ids) =>
      ids.any((id) => id != MyDataModel.getInstance().id.toString());

  void _onSpeakers() {
    if (!_othersSpeaking(_speakers?.value ?? const <String>{})) return;
    JoinTimeline.mark('firstAudio');
    _stopWatchingAudio();
  }

  void _stopWatchingAudio() {
    _speakers?.removeListener(_onSpeakers);
    _speakers = null;
  }

  void _stopWatchingConnect() {
    AppLifecycleSignal.state.removeListener(_onLifecycleChanged);
    final listener = _connectionWatchListener;
    if (listener != null) {
      _watchedController?.connectionState.removeListener(listener);
      _connectionWatchListener = null;
    }
  }

  void _requestBluetoothWhenSafe(UTDRoomController controller) {
    if (kIsWeb || !Platform.isAndroid) return;
    if (!RoomConnectGuard.mayPrompt(
      isConnected: controller.isConnected,
      lifecycle: AppLifecycleSignal.state.value,
    )) {
      return;
    }
    // Serialized + never throws (central permission requester).
    PermissionRequest.ask(Permission.bluetoothConnect);
  }

  /// A connect that did not keep the foreground produced a room with no audio
  /// and no error. It does not get to be silent again: the user
  /// is told the session is suspect, and it is recorded so we can count it.
  void _reportSuspectConnect(String reason) {
    Methods.recordNonFatal(
      StateError('room connect interrupted: $reason'),
      StackTrace.current,
      reason: 'room ${widget.roomId} connected while the app was backgrounded',
    );
    if (!mounted) return;
    AppToast.error(context, RoomStrings.roomAudioMayBeSilent.tr());
  }

  /// Route room audio to a connected Bluetooth headset (falling back to the
  /// loudspeaker), and re-apply whenever one connects or disconnects. Fixes
  /// "audio plays from the phone speaker instead of Bluetooth".
  ///
  /// This used to call session.configure() first, declaring the session as
  /// playAndRecord + voiceChat with androidWillPauseWhenDucked. That is the
  /// kit's job, not ours, and ours ran second: UTD Stream traced two shipped
  /// bugs to it — a listener hearing nothing, and audio leaving the earpiece
  /// instead of the speaker — and androidWillPauseWhenDucked could pause room
  /// music outright. It also masked their echo-cancellation fix, so a device
  /// test with these lines in place could not tell us whether the fix worked.
  ///
  /// Only the configure() call went. AudioSession.instance stays, because
  /// devicesStream is how we learn a headset appeared, and routing still goes
  /// through the kit's applyBluetoothAudioRouting() — the one call that beats
  /// the voice engine's MODE_IN_COMMUNICATION on Android. Reading the device list never
  /// conflicted with anything; declaring the session did.
  Future<void> _setupBluetoothAwareAudio(UTDRoomController controller) async {
    try {
      final session = await AudioSession.instance;
      await controller.mediaController.applyBluetoothAudioRouting();
      // …and re-apply whenever a headset connects/disconnects.
      _audioDevicesSub?.cancel();
      _audioDevicesSub = session.devicesStream.listen((_) {
        controller.mediaController.applyBluetoothAudioRouting();
      });
    } catch (_) {}
  }

  /// The signed-in user's own seat data, from what the app already holds: the kit gets it as `userInRoomAttributes`, and seat 0 shows it
  /// for the owner before the kit has seated them.
  Map<String, String> _ownSeatAttributes() => {
        ...ownFrameAttributes(
          ProfileAvatarOverlay.of(MyDataModel.getInstance().extras)?.url,
          ProfileAvatarOverlay.of(MyDataModel.getInstance().extras)?.type,
        ),
        'avatar': EndPoints.getImage(
          MyDataModel.getInstance().profile?.image,
        ),
        'name_color_name': ProfileNameLook.of(MyDataModel.getInstance().extras).nameColor,
        // Local user's name so their seat initial is their name letter,
        // not '?' when the avatar URL fails to load.
        'name': MyDataModel.getInstance().name ?? "",
      };

  /// Set once the token provider has asked for this entry's stream token (taking the early one, or minting its own).
  bool _tokenAsked = false;

  /// A ban handled once is handled for the whole entry (the kit asks the token provider again after a null answer).
  final RoomBanLatch _banLatch = RoomBanLatch();

  @override
  void initState() {
    super.initState();

    // A connected room with no screen and no mini-window is the failure this
    // counts: see [RoomMinimizer.anyRoomScreenMounted].
    RoomMinimizer.screenMounted();
    _engine.startConnecting();

    loadCachedMicState();

    // The owner's entrance and own face on seat 0 are drawn from local data from the first frame, not after the connection.
    OwnerJoinLocal.begin(
      isOwner: widget.ownerId == MyDataModel.getInstance().id?.toString(),
      restoring: RoomData.instance.utdController?.isConnected ?? false,
    );

    // Coming back to a room that is still connected (minimize / PiP restore): the kit's body is there from the first frame.
    if (RoomData.instance.utdController?.isConnected ?? false) _engine.bodyReady();

    // The "please wait" toast of the tap has done its job once the room screen is up.
    WidgetsBinding.instance.addPostFrameCallback((_) => AppToast.dismissLoading());

    _deferRtmStart();

    setupRoomAndUser(
      isLocked: widget.isLocked,
      roomId: widget.roomId,
      context: context,
    );
  }

  void _deferRtmStart() {
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) _startRtm();
    });
  }

  void _startRtm() {
    RoomData.instance.initRtm(
      roomId: widget.roomId,
      userModelId: widget.userModel.id.toString(),
      isHost: widget.isHost,
      tickerProvider: this,
    );
  }

  @override
  void dispose() {
    // The entry ended (refused, wrong password, closed, or the user went back) before the screen asked for the token it had been started
    // for: forget it, so a second entry from a link or a push does not take a stale one.
    if (!_tokenAsked) EarlyStreamToken.discard(widget.roomId);
    RoomMinimizer.screenUnmounted();
    OwnerJoinLocal.end();
    _stopWatchingConnect();
    _stopWatchingAudio();
    _connectWatchdog.cancel();
    _connTrace?.dispose();
    _unwatchSeatGrid();
    _engine.dispose();
    if (AgoraConfig.isConfigured) AgoraRoomController.instance.leave();
    _audioDevicesSub?.cancel();
    runRoomSessionListeners((hook) => hook.onScreenClosed?.call());
    RoomMediaSyncs.current.refreshNowPlaying();

    super.dispose();
  }

  void _showExitDialog() {
    // Side drawer (the room stays visible behind it) instead of a bottom sheet.
    //
    // THIS screen's context, not `SafeNavigator.context`: the panel's
    // "minimize" runs against the context it was opened with, and the kit
    // records that context's route as the one to push back. The navigator's own
    // context has no ModalRoute, so a room minimized from here had no way
    // home.
    ExitSidePanelOverlay.show(context);
  }

  /// Public for tests: pins how each mode is registered (e.g. mode 8 seat size).
  static List<UTDRoomMode> buildRoomModes() {
    const kit = RoomSeatModeKit();

    return [
      for (final mode in [
        UTDRoomMode(
          id: '3',
          displayName: RoomStrings.classic,
          seatCount: 9,
          rows: const [
            [0],
            [1, 2, 3, 4],
            [5, 6, 7, 8],
          ],
          containerBuilder: kit.rowsContainer(const [
            [0],
            [1, 2, 3, 4],
            [5, 6, 7, 8],
          ]),
        ),
        for (final entry in roomSeatModeSlot.visible()) entry.builder(kit),
      ])
        _withSceneModes(mode),
    ];
  }

  /// [mode] with its seats given to a running scene mode (`room.scene.mode`) while one runs in the room. A mode the kit draws itself
  /// (no container of its own) stays as it is.
  static UTDRoomMode _withSceneModes(UTDRoomMode mode) {
    final layout = mode.containerBuilder;
    if (layout == null) return mode;
    return UTDRoomMode(
      id: mode.id,
      displayName: mode.displayName,
      seatCount: mode.seatCount,
      rows: mode.rows,
      seatSize: mode.seatSize,
      backgroundBuilder: mode.backgroundBuilder,
      containerBuilder: withSceneModes(layout),
    );
  }

  @override
  Widget build(BuildContext mainContext) => AppScene(screen: true, child: _buildRoom(mainContext));

  Widget _buildRoom(BuildContext mainContext) {
    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, _) {
        if (didPop) return;
        _showExitDialog();
      },
      child: BlocListener<RoomHandlerBloc, RoomHandlerStates>(
        bloc: di<RoomHandlerBloc>(),
        listener: (context, state) async {
          if (state is EnterRoomSuccesMessageState) {
            RoomBackground.imgBackground.value =
                state.room.roomBackground ?? "";
            notifyRoomEntered(state.room.raw ?? const <String, dynamic>{});
            RoomData.instance.isCommentsClosed.value =
                state.room.isCommentsClosed ?? false;
            RoomChatTabs.enabled.value = state.room.chatTabsEnabled;
          }
        },
        child: MediaQuery.removePadding(
          context: mainContext,
          removeTop: true,
          removeBottom: true,
          child: Stack(
            children: [
              Positioned.fill(
                child: AgoraConfig.isConfigured
                    ? AgoraRoomBody(
                        roomId: widget.roomId,
                        ownerId: (widget.ownerId.isNotEmpty && widget.ownerId != '0')
                            ? widget.ownerId
                            : RoomData.instance.room.ownerId.toString(),
                        mode: _entryMode(),
                        header: KeyedSubtree(
                          key: _headerKey,
                          child: RoomHeader(
                            imageColorEntity: RoomData.instance.room.ownerImageColor,
                            specialIdImage: RoomData.instance.room.ownerSpecialId ?? "",
                          ),
                        ),
                        specialIdImage: widget.specialIdImage,
                        imageColorEntity: widget.imageColorEntity,
                        giftButtonCallBack: () {
                          Places.call('gift.open', {
                            'context': mainContext,
                            'target': {'userId': ''},
                            'transport': RoomGiftTransport(
                              placeId: RoomData.instance.room.id.toString(),
                              ownerId: RoomData.instance.room.ownerId.toString(),
                            ).values,
                          });
                        },
                      )
                    : UTDAudioRoom(
                  key: ValueKey('room-engine-${_engine.attempt}'),
            // UTD Stream project id (a public identifier). The kit (4.0) holds no
            // app key and mints nothing: the token comes from tokenProvider
            // below, which asks OUR server (POST /stream/token, signed there
            // with the server secret). Server-driven (admin-editable via
            // /config/settings); the build-time default is only the cold-start
            // fallback so an empty/late config can never blank it.
            appId: StreamConfig.effectiveAppId,
            // Only hand the kit an EXISTING controller when it is still
            // connected (minimize/PiP restore). A leftover-but-disposed
            // controller from a previous entry is non-null yet not connected —
            // the kit would reuse it (it only auto-creates a fresh one when the
            // passed controller is null) and then connect() does addListener on
            // a disposed ValueNotifier → the red "used after disposed" crash.
            // Passing null forces a fresh UTDRoomController for every new entry.
            controller: (RoomData.instance.utdController?.isConnected ?? false)
                ? RoomData.instance.utdController
                : null,
            // Server-signed tokens (production pattern): our backend verifies
            // the logged-in user and signs the engine mint with the
            // server_secret (the engine forbids identity mints with the
            // publishable app_key). Seat params mirror the kit's own request
            // via resolveTokenSeatParams. The kit (4.0) has no app_key mint at
            // all: a provider that throws is asked again (after 0.4s and 1.2s)
            // and then ITS error reaches onConnectError; a ban is final, thrown
            // as UTDTokenDeniedException (no retry, no kit dialog). [_banLatch]
            // keeps a handled ban from being asked again.
            tokenProvider: (UTDTokenRequest request) => _banLatch.guard(() async {
              final isHost = widget.isHost ||
                  MyDataModel.getInstance().id.toString() ==
                      RoomData.instance.room.ownerId.toString();
              final admins = <String>{
                ...(RoomData.instance.room.admins ?? const <String>[])
                    .map((e) => e.toString()),
                ...RoomData.instance.adminsInRoom.keys.map((e) => e.toString()),
              };
              final role = isHost
                  ? 'host'
                  : admins.contains(MyDataModel.getInstance().id.toString())
                      ? 'admin'
                      : 'audience';
              final seatParams = UTDAudioRoom.resolveTokenSeatParams(
                layoutMode: RoomData.instance.room.mode ?? '3',
                isHost: isHost,
                modes: buildRoomModes(),
              );
              // The mint asked for at the tap is already in flight: take it; ask here only when there is none.
              _tokenAsked = true;
              // A redial after a drop (4.0.2 marks it `rejoin`) takes a fresh token from our server, never the one asked for at the tap (it is spent).
              final early = request.rejoin ? null : EarlyStreamToken.take<StreamTokenResult>(widget.roomId);
              if (early == null) JoinTimeline.mark('tokenReq');
              final result = await (early ??
                  StreamTokenService.fetchResult(
                    roomName: widget.roomId,
                    service: 'rooms',
                    role: role,
                    roomOwnerId: (widget.ownerId.isNotEmpty && widget.ownerId != '0')
                        ? widget.ownerId
                        : RoomData.instance.room.ownerId.toString(),
                    seatCount: seatParams.seatCount,
                    seatMode: seatParams.seatMode,
                    hostSeat: seatParams.hostSeat,
                    modeId: seatParams.modeId,
                    // A redial after a drop: the network may be down now, and it is this call that must answer the moment it is back.
                    waitForNetwork: request.rejoin,
                    // The room closed (the controller is nulled on exit) while the redial waited: no ask, no renewal for a room that is gone.
                    isCancelled: () => RoomData.instance.utdController == null,
                  ));
              if (early == null) JoinTimeline.mark('tokenResp');
              // The kit shows its body (the seats with their people) in the frame after the token answers: the card's layer goes then, not before.
              WidgetsBinding.instance.addPostFrameCallback((_) {
                if (mounted) _engine.bodyReady();
              });
              // Banned: the engine refused the mint because of WHO this is, so
              // there is no token coming and no point letting the kit retry.
              // Say so and take them home: the dialog is the app's, shown once.
              // The answer is UTDTokenDeniedException (final: the kit does not
              // ask again, shows no ban dialog and no error screen). The latch
              // is set BEFORE the dialog as a second guard, so any ask that
              // still comes is refused at once, with no fetch and no second
              // dialog. The kit's own connect error says nothing for a ban (onConnectError returns on UTDTokenDeniedException).
              if (result.isBanned) {
                _banLatch.markHandled();
                // AWAITED, not fired and forgotten: awaiting means the route
                // is already popped when the kit resumes, and every kit
                // handler past that point is mounted-guarded.
                await showRoomBannedDialog(
                  popUntilRoutes: const [Routes.layout],
                );
                throw const UTDTokenDeniedException('banned', 'banned');
              }
              if (RoomData.instance.utdController == null && request.rejoin) throw UTDTokenException('The room was closed');
              final data = result.data;
              // No token and no ban: the server or the engine failed. The kit asks again twice, then onConnectError.
              if (data == null) throw UTDTokenException('The room token could not be fetched');
              // The bearer inside this response dies after 60 minutes and the
              // kit adopts it exactly once, so past that mark every seat / mic
              // / ban / role / quality call from this session 401s in silence.
              // Renew it for as long as the room lives. The renewal mint sends
              // NO seat parameters: only the bearer is wanted, and a
              // layout-free mint provably leaves seat_count/mode untouched.
              final ownerIdentity =
                  (widget.ownerId.isNotEmpty && widget.ownerId != '0')
                      ? widget.ownerId
                      : RoomData.instance.room.ownerId.toString();
              StreamBearerRefresher.instance.start(
                userToken: (data['user_token'] ?? '') as String,
                fetch: () => StreamTokenService.fetch(
                  roomName: widget.roomId,
                  service: 'rooms',
                  role: role,
                  roomOwnerId: ownerIdentity,
                ),
                adopt: (fresh) => RoomData.instance.utdController
                    ?.adoptTokenResponse(UTDTokenResponse.fromJson(fresh)),
                // Alive means the SESSION still exists, not that the socket is
                // up this instant: a reconnect in flight when the renewal fires
                // would otherwise cancel the loop for good and hand the room
                // back the expiry it just avoided. The controller is nulled
                // (and this loop stopped) on room exit.
                isAlive: () => RoomData.instance.utdController != null,
              );
              return UTDTokenResponse.fromJson(data);
            }),
            userId: MyDataModel.getInstance().id.toString(),
            userName:
                MyDataModel.getInstance().name ??
                MyDataModel.getInstance().id.toString(),
            roomId: widget.roomId,
            roomOwnerId:
                (widget.ownerId.isNotEmpty && widget.ownerId != '0')
                    ? widget.ownerId
                    : RoomData.instance.room.ownerId.toString(),
            // Admins passed to the kit to bake the JOIN-TIME engine role.
            // The kit reads this exactly once in _connect() (which runs BEFORE
            // wireRoleSync seeds adminsInRoom from enter-room), so we must union
            // the enter-room baseline (room.admins, populated at build) with the
            // live map (adminsInRoom, which carries in-session `_role_change`
            // deltas). Using adminsInRoom alone here left it empty at join, so a
            // real admin connected as 'audience' (no moderation perms) — which
            // also made the UI gates hide their own buttons. The app UI gates
            // keep reading the live adminsInRoom; this union only affects the
            // one-shot join-time token. Normalize ids (.toString()).
            adminIds: <String>{
              ...(RoomData.instance.room.admins ?? const <String>[])
                  .map((e) => e.toString()),
              ...RoomData.instance.adminsInRoom.keys.map((e) => e.toString()),
            },
            // Both sources above are usually EMPTY at build: navigation runs
            // before the enter-room response (which carries the admin list).
            // The kit (3.16.2 and 4.0) WAITS for this resolver, bounded to 5
            // seconds, BEFORE it asks tokenProvider for the token: the join is
            // held until the enter-room answer arrives (it is dispatched at the
            // tap, so in production the wait is the length of that request) or
            // the 5 seconds run out, and then it goes on with the best-known
            // role. The role the kit asks for comes from this list, but the
            // token provider above decides the role it sends to our server,
            // which is the one that signs it.
            adminIdsResolver: () async =>
                (await RoomData.instance.adminsWhenLoaded)
                    .map((e) => e.toString())
                    .toSet(),
            // Sync probe at token time: enter_room now fires at TAP (before
            // the route push), so its response often lands during the route
            // transition — in that case the join uses an `admin` token
            // directly and no upgrade round-trip is needed.
            adminIdsNow: () => <String>{
              ...(RoomData.instance.room.admins ?? const <String>[])
                  .map((e) => e.toString()),
              ...RoomData.instance.adminsInRoom.keys.map((e) => e.toString()),
            },
            layoutMode: RoomData.instance.room.mode ?? '3',
            onSeatChanged: (seats) {
              JoinTimeline.seatsFilled(seats.map((s) => s.occupantUserId));
              _engine.bodyReady();
              // Do NOT clear()+recreate every GlobalKey on each seat change:
              // minting a fresh key detaches it from the rendered seat widget for
              // a frame, so LuckyGiftController.getSeatPosition() reads a null
              // currentContext and the gift animation never targets the seat.
              // Keep stable per-userId keys: reuse existing, add new, drop gone.
              final currentUserIds = <String>{};
              seatAvatarIds.clear();
              for (final seat in seats) {
                final userId = seat.occupantUserId;
                if (userId == null || userId.isEmpty) continue;
                currentUserIds.add(userId);
                seatAvatarKeys.putIfAbsent(userId, () => GlobalKey());
                seatAvatarIds[seat.index] = userId;
              }
              // Remove keys only for users who actually left their seat.
              seatAvatarKeys.removeWhere((uid, _) => !currentUserIds.contains(uid));
            },
            onControllerReady: (controller) {
              // Server-driven engine host (utd_stream_host from /config/settings):
              // when the backend project runs on a non-default engine (e.g. the
              // shared test engine) re-point the kit BEFORE it connects —
              // onControllerReady fires ahead of the widget's _connect(), so the
              // token mint and all in-room ops hit the right host. Empty host =
              // keep the kit's built-in production hosts.
              final streamHost = StreamConfig.host;
              if (streamHost != null && streamHost.isNotEmpty) {
                controller.initApi(
                  baseUrl: streamHost,
                  appId: StreamConfig.effectiveAppId,
                );
              }
              // BLUETOOTH_CONNECT on Android 12+ for ALL room members (not
              // just mic users), so listeners also route audio to Bluetooth —
              // but NOT from here. This hook runs microseconds before the kit's
              // own _connect(), and a permission dialog is an Activity: it
              // pauses ours for the whole handshake.
              // Measured on a phone: the one launch that raised this
              // dialog connected on a valid token and then carried zero media
              // in either direction — no onAddTrack, no getUserMedia, no error.
              // See RoomConnectGuard. The request now waits for a connected,
              // foregrounded room; the watchdog armed below makes an
              // interrupted connect say so instead of sitting silent.
              _watchRoomConnect(controller);
              _connTrace?.dispose();
              _connTrace = RoomConnectionTrace(controller.connectionState);
              // Configure the audio session for Bluetooth (HFP/SCO + A2DP) and
              // route audio to a connected headset, falling back to the
              // loudspeaker. Single source of truth for routing — overrides the
              // kit's join-time speaker decision and tracks headset changes.
              _setupBluetoothAwareAudio(controller);
              controller.navigatorKey = navKey;
              controller.minimize.configure(
                UTDMinimizeConfig(
                  roomImage: EndPoints.getImage(
                    RoomData.instance.room.roomCover,
                  ),
                  onClose: () {
                    final navContext = SafeNavigator.context;
                    if (navContext == null) return;
                    di<RoomStateManager>().exitRoomBounded(navContext);
                  },
                ),
              );
              RoomData.instance.utdController = controller;
              // A kick says its minutes, a ban says it is a ban (the kit's dialog says only "until <time>").
              RoomBanNotice.install(controller);
              _watchSeatGrid(controller);
              controller.chatController.canSendChat = streamComposerGate(
                controller.chatController.canSendChat,
                controller.chatBanned,
              );
              RoomData.instance.wireRoleSync(controller);
              controller.onForceExit = () async {
                final ctx = navKey.currentContext;
                if (ctx == null) return;
                AppToast.error(ctx, StringManager.unableToConnect.tr());
                await di<RoomStateManager>().exitRoomBounded(ctx);
                final popCtx = navKey.currentContext;
                if (popCtx != null) {
                  Navigator.popUntil(
                    popCtx,
                    (route) => route.settings.name == Routes.layout,
                  );
                }
              };
            },
            // Once, when the connection is back and the seat this user held is not theirs any more (not when they left it, were removed or banned).
            onSeatLost: (reason, seatIndex) {
              roomTrace('ROOM_CONN', 'seat lost reason=${reason.name} seat=$seatIndex');
              if (mounted) RoomSeatLostNotice.show(context, reason);
            },
            // The kit does not take a seat without the microphone (4.0.3): it says so with this code, and the room tells the user in their language.
            onError: (code, message) {
              roomTrace('ROOM_CONN', 'kit error code=$code');
              // Kit 4.0.4: the take found no seat grid. A host or admin sets it up; for anyone else the room is not ready until they do.
              _seatGrid?.onKitError(code);
              if (mounted) RoomMicDeniedNotice.handle(context, code);
            },
            onConnectError: (error, stackTrace) async {
              // The ban was answered by the app's own dialog (UTDTokenDeniedException is final): the room is going home, nothing to show.
              if (error is UTDTokenDeniedException) return;
              // No seat is coming: seat 0 stops showing the owner.
              OwnerJoinLocal.connectFailed();
              // Initial token-generation / connect failure. Room ENTRY is NOT
              // tied to UTD Stream: enter_room (app REST) already ran, so the
              // user STAYS in the room. UTD Stream only powers audio/video and
              // realtime broadcast — those won't work without it, which is
              // acceptable. Browsing, gift and lucky-gift sending (app REST)
              // keep working. The kit's reconnection force-exit timer only ARMS
              // after a SUCCESSFUL connect, so when connect never succeeds,
              // staying here will NOT auto-exit later. Show a small
              // non-blocking notice ONCE — do NOT exitRoom / pop. The genuine
              // teardown paths (onForceExit / ban / live-ended) are untouched.
              // The room says so itself, inside the room (RoomEngineOverlay: a message in the translation, the room's seats and bar, a try-again
              // button), instead of one toast that is gone and leaves a skeleton.
              _engine.failed();
            },
            config: UTDAudioRoomConfig(
              // The kit asks for the microphone itself when a seat is taken: through the app's one requester, so it never runs beside the room's own
              // request (a second concurrent platform request throws "A request for permissions is already running").
              requestPermission: PermissionRequest.ask,
              turnOnMicrophoneWhenJoining: false,
              useSpeakerWhenJoining: true,
              showControlsBar: false,
              // the name hangs below a worn frame's lower edge: the rows of the kit's grid leave room for it
              seatLayout: UTDSeatLayout.defaults.copyWith(rowSpacing: SeatMetrics.gridRowSpacing),
              emptySeatBuilder:
                  (index, size) => OwnerSeatPlaceholder(
                        index: index,
                        size: size,
                        attributes: _ownSeatAttributes(),
                        fallback: () => EmptySeat(index: index, size: size),
                      ),
              lockedSeatBuilder:
                  (index, size) => LockedSeatWidget(index: index, size: size),
              avatarBuilder:
                  (userId, size, attributes, isMuted, seatIndex, userName) {
                    OwnerJoinLocal.seatSeen(userId);
                    return SeatPresenceGuard(
                      userId: userId,
                      selfId: MyDataModel.getInstance().id?.toString(),
                      participants: () => RoomService.instance.getAllUsers().map((p) => p.id.toString()),
                      changes: RoomService.instance
                          .getUserListStream()
                          .map((l) => l.map((p) => p.id.toString())),
                      empty: () => EmptySeat(index: seatIndex, size: size),
                      occupied: () => SeatAvatarWidget(
                        // Register the stable per-userId key HERE, not only in
                        // onSeatChanged: the kit may build the avatar before
                        // onSeatChanged registers the key, leaving key:null so
                        // the GlobalKey never attaches to a live render box and
                        // the lucky-gift fly-to-seat reads a null context. Lazy
                        // putIfAbsent guarantees the key is always attached.
                        key: seatAvatarKeys.putIfAbsent(userId, () => GlobalKey()),
                        userId: userId,
                        attributes: attributes,
                        size: size,
                      ),
                    );
                  },
              userInRoomAttributes: _ownSeatAttributes(),
              backgroundWidget: Stack(
                fit: StackFit.expand,
                children: [
                  const BackgroundWidget(isAudioRoom: true),
                  // What addons put over the background (the PK's backdrop).
                  for (final e in roomBackdropSlot.visible()) e.builder(context),
                ],
              ),
              headerWidget: KeyedSubtree(
                key: _headerKey,
                child: RoomHeader(
                  imageColorEntity: RoomData.instance.room.ownerImageColor,
                  specialIdImage: RoomData.instance.room.ownerSpecialId ?? "",
                ),
              ),
              messagesWidget: const TabbedMessagesView(),
              controlsBarWidget: const ButtomBarWidget(),
              foregroundWidget: ForegroundWidget(
                imageColorEntity: widget.imageColorEntity,
                specialIdImage: widget.specialIdImage,
                isAudioRoom: true,
                giftButtonCallBack: () {
                  Places.call('gift.open', {
                    'context': mainContext,
                    'target': {'userId': ''},
                    'transport': RoomGiftTransport(
                      placeId: RoomData.instance.room.id.toString(),
                      ownerId: RoomData.instance.room.ownerId.toString(),
                    ).values,
                  });
                },
              ),
              pkWidget: Builder(
                builder: (context) {
                  final top = roomSeatTopSlot.visible();
                  return top.isEmpty ? const SizedBox() : top.first.builder(context);
                },
              ),
            ),
            onSeatTap: (index, seat) {
              if (index == 0 && !widget.isHost && seat.isEmpty) {
                return;
              }
              final user =
                  seat.occupantUserId != null
                      ? UTDParticipant(id: seat.occupantUserId!, name: '')
                      : null;
              final navContext = SafeNavigator.context;
              if (navContext == null) return;
              showSeatOptionsSheet(navContext, index, user);
            },
            modes: buildRoomModes(),
                ),
              ),
              if (!AgoraConfig.isConfigured) RoomEngineOverlay(
                state: _engine,
                mode: _entryMode(),
                topOffset: _headerBottom,
                onRetry: _retryEngine,
                bottomBar: const RoomOfflineBottomBar(),
              ),
              if (!AgoraConfig.isConfigured) RoomReconnectingBanner(controller: RoomData.instance.utdControllerNotifier, topOffset: _headerBottom),
            ],
          ),
        ),
      ),
    );
  }
}

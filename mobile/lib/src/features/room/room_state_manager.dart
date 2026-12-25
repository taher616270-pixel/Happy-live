import 'package:general/src/components/id_look/id_view.dart';
import 'package:general/src/components/id_look/id_look_of_user.dart';
import 'package:general/src/components/utd_stream/early_stream_token.dart';
import 'package:general/src/features/room/presentation/room_screen.dart';
import 'package:general/src/features/room/room_routes.dart';
import 'package:general/src/features/room/room_params.dart';
import 'dart:async';
import 'dart:developer';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/room_trace.dart';
import 'package:general/src/features/room/room_runtime.dart';
import 'package:general/src/features/room/domain/entities/room_entity.dart';
import 'package:general/src/components/utd_stream/join_timeline.dart';
import 'package:general/src/features/room/room_background_service.dart';
import 'package:general/src/features/room/pip_service.dart';
import 'package:wakelock_plus/wakelock_plus.dart';
import 'package:general/src/core/services/connectivity_service.dart';

enum RoomStateType {
  none,
  livePreview,
  audioActive,
  audioPiP,
  videoActive,
  videoMinimized,
  videoPiP,
}

class RoomEntryRequest {
  final BuildContext context;
  final RoomEntity roomData;
  final bool isLive;
  final bool? isGame;
  final Object? entryPayload;
  final bool isPasswordVerified;

  RoomEntryRequest({
    required this.context,
    required this.roomData,
    required this.isLive,
    this.isGame,
    this.entryPayload,
    this.isPasswordVerified = false,
  });

  int? get roomId => roomData.id;
  int? get ownerId => roomData.ownerId;

  /// Effective live flag: callers historically hardcode `isLive: false`, so the
  /// authoritative signal is the room record's own `is_live`. OR them so a live
  /// room routes to the live screen without touching every call site.
  bool get isLiveRoom => isLive || roomData.streamType == "live";

  bool get hasPassword =>
      !isPasswordVerified &&
      roomData.passwordStatus == true &&
      roomData.ownerId != MyDataModel.getInstance().id;
}

class RoomNavigationResult {
  final bool success;
  final String? errorMessage;
  final RoomStateType resultingState;

  RoomNavigationResult({
    required this.success,
    this.errorMessage,
    this.resultingState = RoomStateType.none,
  });

  factory RoomNavigationResult.success(RoomStateType state) {
    return RoomNavigationResult(success: true, resultingState: state);
  }

  factory RoomNavigationResult.failure(String message) {
    return RoomNavigationResult(success: false, errorMessage: message);
  }

  factory RoomNavigationResult.sameRoom() {
    return RoomNavigationResult(
      success: true,
      resultingState: RoomStateType.audioActive,
    );
  }
}

class RoomStateManager {
  static final RoomStateManager _instance = RoomStateManager._internal();
  factory RoomStateManager() => _instance;
  RoomStateManager._internal();

  final ValueNotifier<RoomStateType> stateNotifier =
      ValueNotifier(RoomStateType.none);

  /// The room feature's half of every entry, exit and restore.
  RoomRuntime get _room => RoomRuntime.installed;

  int? _currentRoomId;

  /// Which exit owns the room's state and the operation lock: a new one every time an exit starts, is given up on, or a room is entered. An exit whose
  /// number is not the current one has been given up on (or overtaken by the next room): what it still has to do (reset, release, clean) is not done.
  int _exitEpoch = 0;
  bool _isCurrentRoomLive = false;
  Completer<void>? _operationLock;
  Future<void> Function()? _previewTeardownCallback;

  // ========== Live Preview Management ==========

  void registerPreviewEngine(Future<void> Function() teardown) {
    _previewTeardownCallback = teardown;
    stateNotifier.value = RoomStateType.livePreview;
  }

  void unregisterPreviewEngine() {
    _previewTeardownCallback = null;
    if (stateNotifier.value == RoomStateType.livePreview) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (stateNotifier.value == RoomStateType.livePreview) {
          stateNotifier.value = RoomStateType.none;
        }
      });
    }
  }

  bool get isPreviewActive => stateNotifier.value == RoomStateType.livePreview;

  Future<void> teardownPreviewIfActive() async {
    if (_previewTeardownCallback != null) {
      final callback = _previewTeardownCallback!;
      _previewTeardownCallback = null;
      if (stateNotifier.value == RoomStateType.livePreview) {
        stateNotifier.value = RoomStateType.none;
      }
      await callback();
    }
  }

  // ========== Getters ==========

  RoomStateType get currentState => stateNotifier.value;

  bool get isInRoom =>
      stateNotifier.value != RoomStateType.none &&
      stateNotifier.value != RoomStateType.livePreview;

  bool get isMinimized =>
      stateNotifier.value == RoomStateType.videoMinimized;

  bool get isActive =>
      stateNotifier.value == RoomStateType.audioActive ||
      stateNotifier.value == RoomStateType.videoActive;

  bool get isInPiP =>
      stateNotifier.value == RoomStateType.audioPiP ||
      stateNotifier.value == RoomStateType.videoPiP;

  bool get isInAudioRoom =>
      stateNotifier.value == RoomStateType.audioActive ||
      stateNotifier.value == RoomStateType.audioPiP;

  bool get isInVideoRoom =>
      stateNotifier.value == RoomStateType.videoActive ||
      stateNotifier.value == RoomStateType.videoMinimized ||
      stateNotifier.value == RoomStateType.videoPiP;

  int? get currentRoomId => _currentRoomId;

  bool get isOperationInProgress =>
      _operationLock != null && !_operationLock!.isCompleted;

  // ========== Main Navigation ==========

  Future<RoomNavigationResult> navigateToRoom(RoomEntryRequest request) async {
    log('[RoomStateManager] navigateToRoom called for room ${request.roomId}',
        name: 'room_nav');

    if (!ConnectivityService().isConnected) {
      final message = StringManager.unableToConnect.tr();
      _showError(request.context, message);
      return RoomNavigationResult.failure(message);
    }

    // Ban/kick re-entry is enforced ENTIRELY by the UTD-Stream engine: a banned
    // user's token request returns 403 on (re)join and the kit surfaces it via
    // its banned dialog, then leaves cleanly. No client-side pre-check (which
    // would otherwise wrongly keep blocking after an admin unban).

    // Instant tap feedback — BEFORE the silent operation-lock wait below,
    // which can hold the tap with zero UI for seconds. (Password entries get
    // their dialog instead of a loading toast.)
    JoinTimeline.start('${request.roomId}');
    if (!request.hasPassword) {
      AppToast.show(request.context, '', tone: AppToastTone.success, loading: true);
    }

    await _waitForOperationComplete();
    _operationLock = Completer<void>();

    try {
      if (request.hasPassword) {
        _releaseOperationLock();
        askRoomPassword(request.context, roomId: request.roomData.id.toString(), isLive: request.isLive);
        return RoomNavigationResult.success(RoomStateType.none);
      }

      return await _processRoomNavigation(request);
    } catch (e, s) {
      log('[RoomStateManager] Error in navigateToRoom: $e\n$s',
          name: 'room_nav');
      // Same reason as exitRoom's catch: the room-SWITCH path opens the exit
      // completer inside preCleanup() and closes it after runCriticalCleanup().
      // A throw between the two leaks it and every later entry eats the 10s
      // timeout. No-op when no exit is in flight.
      _room.completeExitRoom(success: false);
      _releaseOperationLock();
      return RoomNavigationResult.failure(e.toString());
    }
  }

  Future<RoomNavigationResult> _processRoomNavigation(
      RoomEntryRequest request) async {
    if (isInPiP) {
      _releaseOperationLock();
      return RoomNavigationResult.failure(
          'Cannot switch rooms while in PiP mode');
    }

    final isSameRoom = _currentRoomId?.toString() == request.roomId?.toString();

    if (isInRoom && isSameRoom) {
      return await _handleSameRoomNavigation(request);
    }

    if (isInRoom && !isSameRoom) {
      return await _handleRoomSwitch(request);
    }

    return await _enterRoom(request);
  }

  Future<RoomNavigationResult> _handleSameRoomNavigation(
      RoomEntryRequest request) async {
    // Video minimize — handled by RoomStateManager
    if (isMinimized) {
      await _restoreFromMinimize(_isCurrentRoomLive);
      _releaseOperationLock();
      return RoomNavigationResult.success(RoomStateType.videoActive);
    }

    // Audio minimize — handled by the audio UTD package's minimize controller.
    if (_room.restoreMinimizedAudioRoom()) {
      _releaseOperationLock();
      return RoomNavigationResult.success(RoomStateType.audioActive);
    }

    // Live minimize — handled by the live kit's own minimize controller (its
    // own state machine, separate from the audio one above). Re-entering the
    // same minimized live room (e.g. from the home/exit-panel list) restores it.
    if (_room.restoreMinimizedLiveRoom()) {
      _releaseOperationLock();
      return RoomNavigationResult.success(RoomStateType.videoActive);
    }

    // Nothing is minimized — but is anything actually ON SCREEN? A session can
    // be connected with no surface at all: the mini-window's restore tears the
    // overlay down BEFORE it discovers it cannot push the room back, and what
    // is left is a live, audible room the user can neither see nor leave.
    // Reporting "you're already in this room" there is what made every later
    // tap do nothing at all. Rebuild it instead — the switch path leaves the
    // old session and enters fresh.
    if (!_room.anyRoomScreenMounted) {
      log('[RoomStateManager] same room, no screen mounted — rebuilding the '
          'session instead of reporting sameRoom', name: 'room_nav');
      return await _handleRoomSwitch(request);
    }

    _releaseOperationLock();
    return RoomNavigationResult.sameRoom();
  }

  Future<RoomNavigationResult> _handleRoomSwitch(
      RoomEntryRequest request) async {
    final ctx = navKey.currentState?.context;
    if (ctx == null) {
      _releaseOperationLock();
      return RoomNavigationResult.failure('No valid context');
    }

    final oldRoomId = _currentRoomId ?? 0;

    // Immediately dismiss any minimize widgets before cleanup, then leave the
    // old room (cleanup, seat, live controller) before entering the new one.
    stateNotifier.value = RoomStateType.none;
    await _room.tearDownForSwitch(oldRoomId);

    // Remove the PREVIOUS room screen from the stack before entering the new
    // one. On a room switch _enterRoom pushes a fresh RoomScreen, but the old
    // one is never popped — it stays mounted underneath. Its ForegroundWidget
    // keeps its listeners on the SINGLETON RoomHandlerBloc and on
    // RoomData.utdControllerNotifier, so when the new room's enter-room state is
    // emitted and the new controller connects, BOTH the stale and the fresh
    // ForegroundWidget run onEnterRoomSuccess() → joinRoom + userEntro are
    // broadcast TWICE (the duplicate room-entry / entrance event). Popping the
    // old route disposes it and its listeners, so the join broadcast fires once.
    // (Also fixes back-navigation landing on the dead previous room screen.)
    navKey.currentState?.popUntil(
      (route) => route.settings.name == Routes.layout,
    );

    return await _enterRoom(request);
  }

  Future<RoomNavigationResult> _enterRoom(RoomEntryRequest request) async {
    try {
      await teardownPreviewIfActive();

      final ctx = navKey.currentState?.context;
      if (ctx == null) {
        _releaseOperationLock();
        return RoomNavigationResult.failure('No valid context');
      }

      _room.prepareRoomData(request.roomData);

      // Tap-time enter_room dispatch: the network round-trip overlaps the
      // ~300ms route transition, so admins are usually known by token time
      // (fewer role upgrades) and the room data lands sooner. The room
      // screen's setup consumes the flag and skips its duplicate dispatch.
      // Password-verified entries are excluded: their enter_room already ran
      // with the password (re-sending with "" would be rejected) and the
      // screen keeps its EmitCachedRoomDataEvent path. A broadcast is entered by its own call (live/streams/{id}/enter): enter_room with a
      // broadcast's id answered 404 on every entry.
      if (!request.isPasswordVerified && !request.isLiveRoom) {
        _room.dispatchEnterRoomAtTap(ctx, request.roomData);
      }
      if (!request.isLiveRoom) {
        // An early start is only a head start: if it cannot be made, the screen asks for its own token as before.
        try {
          startEarlyRoomToken(request.roomData);
        } catch (e) {
          log('[RoomStateManager] early token not started: $e', name: 'room_nav');
        }
      } else {
        try {
          RoomRoutes.startEarlyStream(<String, Object?>{
            'id': request.roomData.id,
            'name': request.roomData.name,
            'cover': request.roomData.cover,
            'ownerName': request.roomData.ownerName,
            'ownerImage': request.roomData.ownerImage,
          });
        } catch (e) {
          log('[RoomStateManager] early stream token not started: $e', name: 'room_nav');
        }
      }

      _navigateToRoomScreen(request);
      JoinTimeline.mark('navigate');

      onRoomEntered(request.roomId ?? 0, request.isLiveRoom);

      _releaseOperationLock();
      return RoomNavigationResult.success(stateNotifier.value);
    } catch (e, s) {
      log('[RoomStateManager] Error entering room: $e\n$s', name: 'room_nav');
      EarlyStreamToken.discard('${request.roomData.id}');
      _resetState();
      _releaseOperationLock();
      return RoomNavigationResult.failure(e.toString());
    }
  }

  /// True when [roomId] names the room the user is currently inside.
  bool isCurrentRoom(String roomId) => _room.currentRoomId == roomId;

  /// Re-surfaces the room the user is already inside: restores the audio
  /// mini-window, or re-pushes the room screen when the video room is
  /// minimized. A room that is already on screen needs nothing done.
  ///
  /// Lives here rather than at the call sites (deep links, banner taps) so the
  /// room-window handles stay inside the manager that owns them.
  void reopenCurrentRoom(BuildContext context) {
    if (_room.restoreMinimizedAudioRoom()) return;

    if (currentState != RoomStateType.videoMinimized) return;
    if (_stageAlreadyOn(_currentRoomId)) {
      roomTrace('ROOM_NAV', 'reopen skipped (already on screen) room=$_currentRoomId');
      return;
    }
    roomTrace('ROOM_NAV', 'stage push (reopen) room=$_currentRoomId');

    Navigator.pushNamed(
      context,
      // videoMinimized covers live too, and a live room re-pushed onto the
      // audio route came back as the wrong screen entirely.
      RoomRoutes.stageRoute(_isCurrentRoomLive),
      arguments: _routeArgs(_isCurrentRoomLive, RoomParameter(
        myDataModel: MyDataModel.getInstance(),
        isLocked: true,
        isHost:
            MyDataModel.getInstance().id.toString() == _room.currentRoomOwnerId,
        roomId: _room.currentRoomId,
        ownerId: _room.currentRoomOwnerId,
      )),
    );
  }

  // ========== Exit ==========

  Future<void> exitRoom(
    BuildContext context, {
    VoidCallback? callback,
  }) =>
      _exitRoom(callback: callback, request: _ExitRequest());

  Future<void> _exitRoom({VoidCallback? callback, required _ExitRequest request}) async {
    if (_currentRoomId == null) {
      callback?.call();
      return;
    }
    final askedFor = _currentRoomId;

    await _waitForOperationComplete();
    // The wait can be long (up to 15s behind another operation). The room this exit was asked for may be gone by then, or the caller may have given
    // up on it and entered another: tearing down whatever room is current now would close the room the user just entered.
    if (request.cancelled) return;
    if (_currentRoomId != askedFor) {
      if (_currentRoomId == null) callback?.call();
      return;
    }
    final myLock = _operationLock = Completer<void>();
    final epoch = ++_exitEpoch;
    bool mine() => epoch == _exitEpoch && identical(_operationLock, myLock);
    final roomId = _currentRoomId ?? 0;

    try {

      // Stop native keep-alive + clear persisted credentials so a clean in-app
      // exit does not leave stale data for the app-kill cleanup to re-fire.
      RoomBackgroundService.stop();

      // Pressing Home outside a room must not float anything.
      PipService.setEligible(false);

      // Release the screen wakelock on room exit. Best-effort; never throws.
      try {
        WakelockPlus.disable();
      } catch (e) {
        log('[RoomStateManager] Wakelock disable failed: $e', name: 'room_nav');
      }

      await _room.tearDownForExit(roomId, isCurrent: mine);

      if (!mine()) {
        log('[RoomStateManager] an exit of room $roomId finished after it was given up on: nothing left to do', name: 'room_nav');
        // its own lock, if nobody has taken the lock since, is freed (never another operation's)
        if (identical(_operationLock, myLock)) _releaseOperationLock();
        return;
      }
      _resetState();
      _releaseOperationLock();
      callback?.call();
    } catch (e) {
      log('[RoomStateManager] Error in exitRoom: $e', name: 'room_nav');
      // The exit completer is opened by preCleanup() and closed on the happy
      // path below it. A throw in between used to leave it OPEN FOREVER:
      // `isExitingRoom` is derived from this completer, so it stayed true and
      // the next room entry paid the full 10s timeout inside
      // waitForExitRoomComplete() before it cleared — a silent stall with the
      // loading toast already on screen. Closing it here is idempotent
      // (guarded by isCompleted) and a no-op when no exit was ever started.
      if (!mine()) return;
      // The teardown threw part of the way: the seat and the audio session may still be up. They are let go of in the background and the room is
      // treated as left (its state reset), like a teardown that ran out of time.
      _exitEpoch++;
      if (roomId != 0) _room.abandonExit(roomId);
      _room.completeExitRoom(success: false);
      _resetState();
      _releaseOperationLock();
    }
  }

  /// How long a user's exit waits for the leave of the engine before it lets go of it.
  static const Duration leaveBudget = Duration(seconds: 4);

  /// [exitRoom] with a limit: a leave that never answers (the join with the engine never finished, so there is nothing to leave) must not keep
  /// the room's state and its operation lock for good. When the budget runs out the room is treated as left: its state is reset and the lock freed;
  /// the hung teardown, if it ever finishes, finds nothing left to do.
  Future<void> exitRoomBounded(BuildContext context, {Duration? limit, VoidCallback? callback}) async {
    final roomId = _currentRoomId;
    final epochBefore = _exitEpoch;
    final request = _ExitRequest();
    roomTrace('ROOM_EXIT', 'exitRoomBounded start room=$roomId');
    try {
      await _exitRoom(callback: callback, request: request).timeout(limit ?? leaveBudget);
      roomTrace('ROOM_EXIT', 'exitRoomBounded end normal room=$roomId');
    } on TimeoutException {
      log('[RoomStateManager] exitRoom did not finish in time: leaving without it', name: 'room_nav');
      // Still queued behind another operation (its epoch never moved): it is cancelled, so it does nothing when it wakes.
      request.cancelled = true;
      final abandoned = _abandonExit(roomId, epochBefore);
      roomTrace('ROOM_EXIT', 'exitRoomBounded end timeout room=$roomId abandoned=$abandoned');
      // the caller's next step runs even when the exit was still queued (nothing else will call it)
      callback?.call();
    } catch (e, s) {
      log('[RoomStateManager] exitRoomBounded: $e', name: 'room_nav', stackTrace: s);
      request.cancelled = true;
      final abandoned = _abandonExit(roomId, epochBefore);
      roomTrace('ROOM_EXIT', 'exitRoomBounded end error room=$roomId abandoned=$abandoned');
      // the caller's next step runs even when the exit was still queued (nothing else will call it)
      callback?.call();
    }
  }

  /// Gives up on the exit that started after [epochBefore] for [roomId]: the room's seat and audio session are let go of in the background, its data
  /// reset, the state set to none and the lock freed, and the exit's number is spent so the hung teardown, if it ever answers, does nothing to a room
  /// entered since. Only acts while that exit is still the current one and the room is still the one being left.
  bool _abandonExit(int? roomId, int epochBefore) {
    final stillThatExit = _exitEpoch == epochBefore + 1 && _currentRoomId == roomId;
    if (!stillThatExit) return false;
    _exitEpoch++;
    if (roomId != null) _room.abandonExit(roomId);
    _room.completeExitRoom(success: false);
    _resetState();
    _releaseOperationLock();
    return true;
  }

  // ========== Minimize/Restore ==========

  void minimizeRoom() {
    if (!isActive) return;

    if (isInVideoRoom) {
      stateNotifier.value = RoomStateType.videoMinimized;
    }
  }

  Future<void> _restoreFromMinimize(bool isLive) async {
    // Video live is removed: the video-minimize state is never entered, so
    // there is nothing to restore. Kept as a safe no-op to clear stale state.
    if (stateNotifier.value == RoomStateType.videoMinimized) {
      stateNotifier.value = RoomStateType.none;
    }
  }


  // ========== Helpers ==========

  void askRoomPassword(BuildContext context, {required String roomId, required bool isLive}) {
    AppDialog.open(context: context, builder: (context) => Dialog(
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(AppRadius.xl),
        ),
        insetPadding: const EdgeInsets.symmetric(horizontal: AppSpace.xxxl),
        child: _room.buildPasswordPrompt(
          roomId: roomId,
          isLive: isLive,
        ),
      ));
  }

  void _showError(BuildContext context, String message) {
    AppToast.error(context, message);
  }

  void _navigateToRoomScreen(RoomEntryRequest request) {
    final context = navKey.currentState?.context;
    if (context == null) {
      // No screen will take what was started at the tap: forget it instead of leaving it for its ttl.
      EarlyStreamToken.discard('${request.roomData.id}');
      return;
    }
    if (_stageAlreadyOn(request.roomData.id)) {
      roomTrace('ROOM_NAV', 'stage push skipped (already on screen) room=${request.roomData.id}');
      return;
    }
    roomTrace('ROOM_NAV', 'stage push room=${request.roomData.id} live=${request.isLiveRoom}');
    Navigator.pushNamed(
      context,
      RoomRoutes.stageRoute(request.isLiveRoom),
      arguments: _routeArgs(request.isLiveRoom, RoomParameter(
        roomId: request.roomData.id.toString(),
        ownerId: request.roomData.ownerId.toString(),
        myDataModel: MyDataModel.getInstance(),
        isLocked: request.isPasswordVerified,
        isHost: MyDataModel.getInstance().id == request.roomData.ownerId,
        isGame: request.isGame,
        entryPayload: request.entryPayload,
        specialIdImage: MyDataModel.getInstance().id == request.roomData.ownerId
            ? IdViews.of(MyDataModel.getInstance().extras).image
            : request.roomData.ownerSpecialId,
        imageColorEntity:
            MyDataModel.getInstance().id == request.roomData.ownerId
                ? MyDataModel.getInstance().imageColorEntity
                : request.roomData.ownerImageColor,
      )),
    );
  }

  /// The stream screen takes plain values; the audio room takes the whole [RoomParameter].
  /// The room [roomId] is already the screen on top: a second push (double tap, a handler that enters again after a slow
  /// connection, a deep link) would stack two room routes, and leaving closed one and left the user in the other.
  bool _stageAlreadyOn(int? roomId) =>
      roomId != null &&
      roomId == _currentRoomId &&
      RoomRoutes.isStageRoute(NavObserver.currentRoute.value);

  static Object _routeArgs(bool isLive, RoomParameter p) => isLive ? p.toStreamArgs() : p;

  void _resetState() {
    _currentRoomId = null;
    _isCurrentRoomLive = false;
    stateNotifier.value = RoomStateType.none;
  }

  Future<void> _waitForOperationComplete() async {
    if (_operationLock != null && !_operationLock!.isCompleted) {
      await _operationLock!.future.timeout(
        const Duration(seconds: 15),
        onTimeout: () {
          _releaseOperationLock();
        },
      );
    }

    await _room.waitForExitRoomComplete();
  }

  void _releaseOperationLock() {
    if (_operationLock != null && !_operationLock!.isCompleted) {
      _operationLock!.complete();
    }
  }

  // ========== Video Room State Callbacks ==========

  void onVideoRoomMinimized() {
    if (stateNotifier.value == RoomStateType.videoActive) {
      stateNotifier.value = RoomStateType.videoMinimized;
    }
  }

  void onVideoRoomRestored() {
    if (stateNotifier.value == RoomStateType.videoMinimized) {
      stateNotifier.value = RoomStateType.videoActive;
    }
  }

  // ========== PiP State ==========

  void onPiPEntered() {
    if (stateNotifier.value == RoomStateType.audioActive) {
      stateNotifier.value = RoomStateType.audioPiP;
    } else if (stateNotifier.value == RoomStateType.videoActive) {
      stateNotifier.value = RoomStateType.videoPiP;
    }
  }

  void onPiPExited() {
    if (stateNotifier.value == RoomStateType.audioPiP) {
      stateNotifier.value = RoomStateType.audioActive;
    } else if (stateNotifier.value == RoomStateType.videoPiP) {
      stateNotifier.value = RoomStateType.videoActive;
    }
  }

  /// Everything an entry owes the rest of the app, in one place.
  ///
  /// navigateToRoom ends here, and so does every flow that builds its own
  /// RoomParameter and pushes the room route itself (deep links, shared-room
  /// cards, creating your own room). Those used to push and say nothing, which
  /// left `isInRoom` false for a user sitting in a room: no wakelock (the
  /// screen locked on them), no keep-alive, no floating window, `emojie_widget`
  /// deciding they were not allowed emojis, and an exitRoom that returned early
  /// on a null [_currentRoomId] — so leaving ran no cleanup at all.
  ///
  /// Idempotent: a restore re-asserting the same room is a no-op worth making.
  void onRoomEntered(int roomId, bool isLive) {
    _exitEpoch++;
    _currentRoomId = roomId;
    _isCurrentRoomLive = isLive;
    stateNotifier.value =
        isLive ? RoomStateType.videoActive : RoomStateType.audioActive;

    // Start native keep-alive + persist credentials so app-kill cleanup
    // (quit_room) and background audio work. Best-effort; never blocks entry.
    RoomBackgroundService.start(
      roomId: roomId.toString(),
      isLive: isLive,
    );

    // Leaving the app from here shrinks the room into a floating window
    // instead of just backgrounding it. Covers live too — this manager owns
    // both. Best-effort; never blocks entry.
    PipService.setEligible(true);

    // Keep the screen awake while inside a room. enable() is async, so a sync
    // try/catch would never see its failure — chain the error instead.
    _setWakelock(true);
  }

  void onRoomExited() {
    RoomBackgroundService.stop();
    PipService.setEligible(false);
    _setWakelock(false);
    _resetState();
  }

  /// Best-effort, and LOUD in the log when it is not: a silently dropped
  /// wakelock is a phone that sleeps in the middle of a room.
  void _setWakelock(bool enable) {
    Future<void> toggle() =>
        enable ? WakelockPlus.enable() : WakelockPlus.disable();
    try {
      toggle().catchError((Object e) {
        log('[RoomStateManager] Wakelock ${enable ? 'enable' : 'disable'} '
            'failed: $e', name: 'room_nav');
      });
    } catch (e) {
      log('[RoomStateManager] Wakelock ${enable ? 'enable' : 'disable'} '
          'failed: $e', name: 'room_nav');
    }
  }

  /// THE ONLY PLACE IN THE APP THAT PUSHES A ROOM ROUTE, besides the entry
  /// path above — enforced by test.
  ///
  /// Flows that resolve the room themselves (deep link, shared-room card,
  /// create-room) hand their RoomParameter here instead of calling
  /// Navigator.pushNamed, so the entry can never again be pushed without being
  /// registered.
  void pushRoomScreen({
    required BuildContext context,
    required RoomParameter parameter,
    required int roomId,
    required bool isLive,
  }) {
    if (_stageAlreadyOn(roomId)) {
      roomTrace('ROOM_NAV', 'stage push skipped (already on screen) room=$roomId');
      return;
    }
    roomTrace('ROOM_NAV', 'stage push room=$roomId live=$isLive');
    onRoomEntered(roomId, isLive);
    Navigator.pushNamed(
      context,
      RoomRoutes.stageRoute(isLive),
      arguments: _routeArgs(isLive, parameter),
    );
  }
}

/// One exit asked for; [exitRoomBounded] marks it cancelled when it stops waiting for it.
class _ExitRequest {
  bool cancelled = false;
}

import 'dart:async';
import 'package:general/src/components/id_look/id_look_entity.dart';
import 'package:general/src/components/utd_stream/room_hive.dart';
import 'package:general/src/features/room/room_state_manager.dart';
import 'dart:developer';

import 'package:general/src/features/room/room_runtime.dart';
import 'package:general/src/core/entities/my_data_entity.dart';
import 'package:general/src/features/room/domain/entities/room_entity.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/components/utd_stream/join_timeline.dart';
import 'package:general/src/components/utd_stream/live_session.dart';
import 'package:general/src/features/room/presentation/component/enter_room_pass/enter_room_password.dart';
import 'package:general/src/features/room/presentation/manager/room_cleanup_helper.dart';
import 'package:general/src/features/room/presentation/ended_session_guard.dart';
import 'package:general/src/features/room/presentation/room_minimizer.dart';
import 'package:general/src/features/room/presentation/room_shell_layer.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/features/profile/profile_reads.dart';

/// The room feature's side of [RoomRuntime]: every call lands on the same
/// singletons (`RoomData`, the live session, `RoomCleanupHelper`, the two kits'
/// minimize controllers) that `RoomStateManager` used to call directly, in the
/// same order.
class RoomRuntimeImpl implements RoomRuntime {
  const RoomRuntimeImpl();

  RoomCleanupHelper get _cleanupHelper => RoomCleanupHelper();

  @override
  Widget buildAppShell(Widget? child) => RoomShellLayer(child: child);

  @override
  bool get anyRoomScreenMounted => RoomMinimizer.anyRoomScreenMounted;

  @override
  String get currentRoomId => RoomData.instance.room.id.toString();

  @override
  String get currentRoomOwnerId => RoomData.instance.room.ownerId.toString();

  @override
  Widget buildPasswordPrompt({required String roomId, required bool isLive}) =>
      EnterRoomPasswordScreen(roomId: roomId, isLive: isLive);

  @override
  void prepareRoomData(Object room) {
    final roomData = room as RoomEntity;
    final cachedData = RoomHive.fetchRoom(id: roomData.id.toString());
    RoomData.instance.cardVisitors = (
      roomId: roomData.id ?? 0,
      count: roomData.visitorsCount ?? 0,
      images: roomData.visitorsImages ?? const <String>[],
    );

    RoomData.instance.room =
        cachedData.isNotEmpty
            ? EnterRoomModel(
              ownerId: cachedData['ownerId'],
              id: cachedData['id'],
              roomName: cachedData['name'],
              roomCover: cachedData['cover'],
              roomBackground: cachedData['background'],
              mode: cachedData['mode'],
              roomDescription: cachedData['roomDescription'],
              uidOwnerRoom: cachedData['uid'],
              giftPrice: cachedData['gift_price'],
              ownerSpecialId: cachedData['ownerSpecialId'],
              roomRule: cachedData['roomRule'] ?? "",
              roomLevelImage: cachedData['roomLevelImage'] ?? "",
              luckyGiftCoins: cachedData['luckyGiftCoins'] ?? "0",
              ownerImageColor: ImageColorEntity(
                color: cachedData['ownerIdColors'],
              ),
            )
            : EnterRoomModel(
              ownerId: roomData.ownerId,
              id: roomData.id,
              roomDescription: roomData.roomDescription,
              roomName: roomData.name,
              roomCover: roomData.cover,
              roomRule: roomData.roomRule ?? "",
              roomBackground: roomData.roomBackground,
              mode: roomData.mode,
              giftPrice: roomData.giftPrice,
              ownerSpecialId: roomData.ownerSpecialId,
              uidOwnerRoom: roomData.uidOwnerRoom,
              ownerImageColor: roomData.ownerImageColor,
              roomLevelImage: roomData.roomLevelImage,
              luckyGiftCoins: roomData.luckyGiftCoins,
            );
  }

  @override
  void dispatchEnterRoomAtTap(BuildContext context, Object roomObject) {
    final room = roomObject as RoomEntity;
    RoomData.instance.markEnterRoomDispatchedAtTap();
    JoinTimeline.mark('enterRoomReq');
    di<RoomHandlerBloc>().add(
      EnterRoomEvent(
        context,
        isVip: ProfileNameLook.of(MyDataModel.getInstance().extras).grade,
        roomId: room.id.toString(),
        roomPassword: "",
      ),
    );
  }

  @override
  bool restoreMinimizedAudioRoom() {
    final controller = RoomData.instance.utdController;
    if (!(controller?.minimize.isMinimizing ?? false)) return false;
    controller!.minimize.restoreWithNavigator();
    return true;
  }

  @override
  bool restoreMinimizedLiveRoom() {
    if (!LiveSessions.current.isMinimizing) return false;
    LiveSessions.current.restoreMinimized();
    return true;
  }

  @override
  Future<void> waitForExitRoomComplete() =>
      RoomData.instance.waitForExitRoomComplete();

  @override
  void completeExitRoom({bool success = true}) =>
      RoomData.instance.completeExitRoom(success: success);

  @override
  Future<void> tearDownForSwitch(int oldRoomId) async {
    final oldController = RoomData.instance.utdController;

    // Immediately dismiss any minimize widgets before cleanup
    if (oldController?.minimize.isMinimizing ?? false) {
      oldController!.minimize.dismiss();
    }

    // Pre-cleanup (marks exit, stops RTM, clears gifts). The lucky-gift end
    // call is network-bound and is deferred on the switch path — the state
    // resets inside preCleanup still run synchronously before the new entry.
    await _cleanupHelper.preCleanup(deferSessionEnd: true);

    // Critical cleanup (Firebase, legacy realtime, room data reset) — must complete
    await _cleanupHelper.runCriticalCleanup(oldRoomId);
    RoomData.instance.completeExitRoom();

    // Leave old room before entering new one so the server clears the seat.
    // Leave via whichever controller is active; live teardown runs right after.
    try {
      if (oldController != null) await endAudioRoomSession(oldController);
    } catch (e) {
      log('[RoomStateManager] Old room teardown error: $e', name: 'room_nav');
    }
    await _teardownLiveController();

    // Non-critical BLoC resets can run in the background
    _cleanupHelper.runDeferredCleanup();
  }

  @override
  Future<void> leaveMySeat() async {
    try {
      await RoomData.instance.utdController?.seatController
          .leaveSeat(MyDataModel.getInstance().id.toString());
    } catch (_) {}
  }

  @override
  Future<void> tearDownForExit(int roomId, {bool Function()? isCurrent}) async {
    bool mine() => isCurrent?.call() ?? true;
    // the room's own controller, taken now: a step that answers late must not end whatever controller is there by then
    final controller = RoomData.instance.utdController;
    await _cleanupHelper.preCleanup();
    if (!mine()) return;

    await _cleanupHelper.cleanupAudio(controller: controller);
    if (!mine()) return;
    await _teardownLiveController();
    if (!mine()) return;

    await _cleanupHelper.runCriticalCleanup(roomId);
    _cleanupHelper.runDeferredCleanup();
    RoomData.instance.completeExitRoom();
  }

  @override
  void abandonExit(int roomId) {
    final controller = RoomData.instance.utdController;
    if (controller != null) {
      unawaited(Future<void>(() async {
        try {
          await controller.seatController.leaveSeat(MyDataModel.getInstance().id.toString());
        } catch (error, stack) {
          logSwallowed(error, stack, 'RoomRuntimeImpl.abandonExit.leaveSeat');
        }
      }));
      unawaited(Future<void>(() async {
        try {
          await endAudioRoomSession(controller);
        } catch (error, stack) {
          logSwallowed(error, stack, 'RoomRuntimeImpl.abandonExit.endAudio');
        }
      }));
    }
    unawaited(Future<void>(() async {
      try {
        await _cleanupHelper.runCriticalCleanup(roomId);
        _cleanupHelper.runDeferredCleanup();
      } catch (error, stack) {
        logSwallowed(error, stack, 'RoomRuntimeImpl.abandonExit.cleanup');
      }
    }));
    RoomData.instance.completeExitRoom();
  }

  /// Disconnects + clears the live room state (the live session). The live screen's
  /// own exit goes through exitRoom() too, so this is the single teardown path;
  /// idempotent so room-switch / minimize-close / force-exit that bypass the
  /// screen still tear it down.
  Future<void> _teardownLiveController() async {
    final live = LiveSessions.current;
    if (!live.isActive) return;
    try {
      await live.leave();
    } catch (e) {
      log(
        '[RoomStateManager] Live controller teardown error: $e',
        name: 'room_nav',
      );
    }
    // Cancels live RTM subscriptions + nulls the controller.
    live.reset();
  }
}

import 'package:general/src/features/room/room_scene.dart';
import 'dart:async';
import 'dart:developer';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/animated_media/entro_signal.dart';
import 'package:general/src/features/room/presentation/manager/clear_mode_manager/clear_mode_bloc.dart';
import 'package:general/src/features/room/presentation/ended_session_guard.dart';
import 'package:general/src/features/room/presentation/manager/room_mode/room_mode_cubit.dart';
import 'package:general/src/features/room/presentation/room_comments/block_comments_bloc/block_comments_bloc.dart';
import 'package:general/src/features/room/room.dart';

class RoomCleanupHelper {
  static final RoomCleanupHelper _instance = RoomCleanupHelper._internal();
  factory RoomCleanupHelper() => _instance;
  RoomCleanupHelper._internal();

  /// [deferSessionEnd] — room-switch path only: the features' session end
  /// (the lucky-gift end call) is network-bound and must not delay entering
  /// the next room. All synchronous state resets above it always run before
  /// this returns.
  Future<void> preCleanup({bool deferSessionEnd = false}) async {
    RoomData.instance.startExitRoom();
    RoomData.instance.disposeRtm();
    // Features let go of their per-room state (gifts: sound, pending win, queue).
    runRoomSessionListeners((hook) => hook.onExit?.call());
    if (deferSessionEnd) {
      unawaited(runRoomSessionEnds());
    } else {
      await runRoomSessionEnds();
    }
  }

  Future<void> cleanupAudio({UTDRoomController? controller}) async {
    // Features stop what plays on its own (the music player) before the
    // room's state is reset.
    await runRoomLeaveForGood();

    final session = controller ?? RoomData.instance.utdController;
    if (session != null) {
      await endAudioRoomSession(session);
    }
  }

  /// Critical cleanup that must complete before entering a new room.
  Future<void> runCriticalCleanup(int roomId) async {
    // Charisma is server-authoritative now (the backend owns the per-room
    // totals); there is no client-side snapshot to clear on room switch.
    // (Firestore room_users presence removed — occupancy is engine-driven.)

    RoomData.instance.roomDataUpdates = {
      'room_description': '',
      'room_name': '',
      'room_img': '',
      'room_type': ''
    };
    di<RoomOverlayCubit>().resetToDefault();
    RoomData.instance.adminsInRoom.clear();
    RoomData.instance.users.clear();

    RoomData.instance.reset();
    RoomBackground.imgBackground.value = "";
    RoomData.instance.room = EnterRoomModel();
  }

  /// Non-critical cleanup that can run asynchronously (fire-and-forget).
  void runDeferredCleanup() {
    try {
      // Async hooks (a feature ending a network session) finish in the
      // background, in order; this stays fire-and-forget like the rest.
      unawaited(runRoomSessionCleanups());
      clearPendingUserFetches();

      EntroSignal.showEntro.value = null;

      di<RoomHandlerBloc>().add(ResetRoomHandlerEvent());

      di.resetLazySingleton<BlockCommentsBloc>();
      di.resetLazySingleton<ClearModeBloc>();
    } catch (e) {
      log('[RoomCleanupHelper] Error in deferred cleanup: $e',
          name: 'room_nav');
    }
  }
}

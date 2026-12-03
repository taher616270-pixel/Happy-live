import 'package:general/src/features/room/room_routes.dart';
import 'package:general/src/features/room/room_state_manager.dart';
import 'package:general/src/features/room/engine/room_session.dart';
import 'dart:developer';

import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:general/src/core/constants/string_manager.dart';
import 'package:general/src/core/routes/routes.dart';
import 'package:general/src/core/services/dependency_injection_service.dart';
import 'package:general/src/features/room/room_state_manager.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/components/utd_stream/live_session.dart';
import 'package:general/src/features/room/presentation/room_controller.dart';
import 'package:easy_localization/easy_localization.dart' hide TextDirection;
import 'package:utd_audio_room_kit/utd_audio_room_kit.dart' as audio;

/// Shrinking a room into the floating mini-window, and making sure the way back
/// out of it exists before the room screen is taken off the stack.
///
/// The kits' `minimize.startMinimize(context)` records the restore target as
/// `ModalRoute.of(context)?.settings.name` and then pops that same context's
/// route. So the context handed to it has to be the ROOM SCREEN's, and only the
/// room screen's: handed the exit panel's (a `showGeneralDialog` route, which
/// carries no `settings.name`) the captured name is `null`, `restore()` fails —
/// after it has already torn the mini-window down — and the user is left with a
/// live, audible, invisible session they cannot return to or replace. That is
/// the 2026-09-21 report, and everything here exists to make that state
/// unreachable:
///
///  * [minimize] refuses to shrink a room whose route cannot be restored,
///    instead of shrinking it into a dead end,
///  * [_armRestoreGuard] closes the session if a restore fails anyway, so a
///    connected room never outlives the last surface showing it,
///  * [anyRoomScreenMounted] lets room entry tell "the user is in this room"
///    from "a room object still exists somewhere with nothing on screen".
class RoomMinimizer {
  RoomMinimizer._();

  /// Route names a minimized room can be pushed back onto.

  /// Whether ANY room screen is on the tree right now.
  ///
  /// A connected controller says nothing about what the user can see: it stays
  /// connected while minimized (by design) and also after a failed restore (the
  /// bug). This is the only signal that separates the two.
  static bool get anyRoomScreenMounted => RoomSession.instance.anyScreenMounted;

  static void screenMounted() => RoomSession.instance.screenMounted();

  static void screenUnmounted() => RoomSession.instance.screenUnmounted();

  /// Shrinks the room the user is currently inside into the floating window.
  ///
  /// [roomContext] MUST come from inside the room screen — its route is both
  /// the restore target and the route that gets popped. Returns false (and
  /// leaves the room on screen) when the room cannot be restored afterwards.
  static bool minimize(BuildContext roomContext) {
    final routeName = ModalRoute.of(roomContext)?.settings.name;
    if (!RoomRoutes.isStageRoute(routeName)) {
      // Refusing is the whole point: a minimize from here would pop the room
      // screen and record a restore target that cannot be pushed back.
      log('[RoomMinimizer] refused: context is on route "$routeName", '
          'not a room screen', name: 'room_nav');
      AppToast.error(roomContext, StringManager.someThingWrong.tr());
      return false;
    }

    if (di<RoomStateManager>().isInVideoRoom) {
      final session = LiveSessions.current;
      if (!session.isActive) return false;
      if (!session.startMinimize(roomContext)) return false;
      _armRestoreGuard<LiveMinimizeState>(
        stateNotifier: session.minimizeState,
        isMinimizing: (s) => s == LiveMinimizeState.minimizing,
        isRestoring: (s) => s == LiveMinimizeState.restoring,
        close: () async => session.closeMinimized(),
      );
      return true;
    }

    final controller = RoomData.instance.utdController;
    if (controller == null) return false;
    if (!controller.minimize.startMinimize(roomContext)) return false;
    _armRestoreGuard<audio.UTDMiniOverlayState>(
      stateNotifier: controller.minimize.stateNotifier,
      isMinimizing: (s) => s == audio.UTDMiniOverlayState.minimizing,
      isRestoring: (s) => s == audio.UTDMiniOverlayState.inAudioRoom,
      close: () => controller.minimize.close(),
    );
    return true;
  }

  /// A minimized room must end up either on screen or closed — never connected
  /// with no surface at all.
  ///
  /// The kits leave `minimizing` for `inAudioRoom` the moment a restore is
  /// ATTEMPTED, which is also the moment the mini-window is torn down; whether
  /// the room screen actually came back is only visible a frame or two later.
  /// If it did not, the session is orphaned — close it, which leaves the room
  /// and runs the app's own exit teardown through the kit's `onClose`.
  static void _armRestoreGuard<T>({
    required ValueListenable<T> stateNotifier,
    required bool Function(T) isMinimizing,
    required bool Function(T) isRestoring,
    required Future<void> Function() close,
  }) {
    void onStateChanged() {
      final state = stateNotifier.value;
      if (isMinimizing(state)) return;
      stateNotifier.removeListener(onStateChanged);
      // Anything other than a restore attempt (close / dismiss / room switch)
      // already tore the session down on its own.
      if (!isRestoring(state)) return;

      Future<void>.delayed(const Duration(milliseconds: 600), () {
        if (anyRoomScreenMounted) return;
        log('[RoomMinimizer] restore left no room screen — closing the '
            'orphaned session', name: 'room_nav');
        close();
      });
    }

    stateNotifier.addListener(onStateChanged);
  }
}

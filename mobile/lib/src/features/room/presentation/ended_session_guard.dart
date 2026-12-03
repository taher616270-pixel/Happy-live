import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:utd_audio_room_kit/utd_audio_room_kit.dart'
    show UTDConnectionState, UTDReconnectSchedule, UTDRoomController, UTDTokenDeniedException;

/// How long after leaving a room the app keeps checking that the old session
/// did not come back to life. The old screen is unmounted (and its controller
/// disposed, which releases any late session by itself) within a second or two
/// of the pop; this only covers the gap before that.
const Duration kEndedSessionWatch = Duration(seconds: 15);

/// Leaves a room session AND keeps it left.
///
/// `UTDRoomController.leave()` ends the session that exists at that instant.
/// A join still in flight is not part of it: the kit widget is between its
/// token request and its dial, `leave()` finds no connection to close, and the
/// dial then completes (re-arming the kit's own recovery as it does). The user
/// is by then in another room, so the engine sees the same identity twice and
/// evicts one of the two with DUPLICATE_IDENTITY. Measured on NUO Live user 60
/// (10-19 11:01 UTC): a new entry began 2.4s, 4s and 9.9s after the previous
/// one, whose connect had not yet become active.
///
/// So: stop recovery first (it would re-dial a session nobody is looking at),
/// leave, then watch the old session for [watch]; if it connects after all,
/// close it again. The returned function cancels the watch.
///
/// [mayClose] vetoes that second close. `leave()` is not local to its
/// controller: it dismisses the process-wide minimize overlay and disarms the
/// process-wide OS PiP auto-enter, so a late close landing while the user has
/// ALREADY minimized (or armed PiP for) the next room would take that room's
/// mini-window away. The unmounted screen's dispose still releases the zombie.
Future<void Function()> endRoomSession({
  required ValueListenable<UTDConnectionState> state,
  required Future<void> Function() leave,
  required void Function() stopRecovery,
  Duration watch = kEndedSessionWatch,
  bool Function()? mayClose,
}) async {
  stopRecovery();

  var closing = false;
  Future<void> close() async {
    if (closing) return;
    if (mayClose != null && !mayClose()) return;
    closing = true;
    try {
      await leave();
    } catch (_) {
      // Best effort: the watch below gets another chance on the next change.
    } finally {
      closing = false;
    }
  }

  void onChange() {
    if (state.value == UTDConnectionState.connected) unawaited(close());
  }

  Timer? timer;
  var cancelled = false;
  void cancel() {
    if (cancelled) return;
    cancelled = true;
    timer?.cancel();
    try {
      state.removeListener(onChange);
    } catch (_) {
      // The controller was disposed first; nothing left to unhook.
    }
  }

  await leave();
  if (state.value == UTDConnectionState.connected) {
    await close();
  }
  try {
    state.addListener(onChange);
  } catch (_) {
    // Already disposed (the screen unmounted first): no session left to watch.
    return () {};
  }
  timer = Timer(watch, cancel);
  return cancel;
}

/// What [endAudioSession] needs from a kit controller, so the wiring between
/// the two can be tested without a live engine.
abstract class AudioSessionHandle {
  ValueListenable<UTDConnectionState> get connectionState;
  Future<void> leave();
  /// Turns the kit's recovery after a drop off (the room is being left for good).
  void stopRecovery();

  /// The minimize overlay is process-wide: true when ANY room is minimized.
  bool get isMinimizing;
}

class _KitSession implements AudioSessionHandle {
  _KitSession(this._c);
  final UTDRoomController _c;

  @override
  ValueListenable<UTDConnectionState> get connectionState =>
      _c.connectionState;
  @override
  Future<void> leave() => _c.leave();
  @override
  void stopRecovery() => _c.reconnectSchedule = UTDReconnectSchedule.disabled;
  @override
  bool get isMinimizing => _c.minimize.isMinimizing;
}

/// [endRoomSession] wired to an audio session: recovery off, and a late close
/// never dismisses another room's minimize overlay (it is a singleton).
Future<void Function()> endAudioSession(
  AudioSessionHandle session, {
  Duration watch = kEndedSessionWatch,
}) =>
    endRoomSession(
      state: session.connectionState,
      leave: session.leave,
      stopRecovery: session.stopRecovery,
      mayClose: () => !session.isMinimizing,
      watch: watch,
    );

/// [endAudioSession] for a kit controller.
Future<void> endAudioRoomSession(UTDRoomController controller) =>
    endAudioSession(_KitSession(controller));

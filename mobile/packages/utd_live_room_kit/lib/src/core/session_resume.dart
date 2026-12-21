import 'dart:async';

import 'package:flutter/foundation.dart';

import 'room_manager.dart';

/// Whether the session already in hand can serve a join request for
/// [targetRoomName], instead of dialing a new one.
///
/// Coming back from the background, the app asks the kit to join the room it is
/// already in. Answering that with a NEW join is not a no-op: the engine
/// enforces one session per identity, so the fresh join EVICTS the old one
/// (`DUPLICATE_IDENTITY` — 374 times in one day on a single project) and the
/// audio cuts out for as long as the new session takes to establish. The
/// session that was merely suspended could have been resumed, keeping its
/// PeerConnection and its TURN allocation.
///
/// A resume is only right for the SAME room: a different room name is a room
/// switch and must tear the old session down.
bool utdCanResumeSession({
  required String? currentRoomName,
  required String targetRoomName,
  required UTDConnectionState state,
}) {
  if (currentRoomName == null || currentRoomName.isEmpty) return false;
  if (currentRoomName != targetRoomName) return false;
  return state == UTDConnectionState.connected ||
      state == UTDConnectionState.reconnecting;
}

/// Waits for [state] to settle on [UTDConnectionState.connected], up to
/// [timeout].
///
/// Returns true when the session came back — the caller then keeps it and skips
/// the join entirely. Returns false when the resume timed out or the session
/// ended for good ([UTDConnectionState.disconnected] / [UTDConnectionState.error]),
/// which is the caller's signal to fall back to a fresh join.
///
/// The bound matters as much as the wait: an unbounded wait on a session that
/// will never come back is a room the user cannot re-enter.
Future<bool> utdAwaitResumed(
  ValueNotifier<UTDConnectionState> state, {
  required Duration timeout,
}) {
  if (state.value == UTDConnectionState.connected) return Future.value(true);
  if (_isTerminal(state.value)) return Future.value(false);

  final completer = Completer<bool>();
  Timer? timer;
  late VoidCallback listener;

  void finish(bool resumed) {
    if (completer.isCompleted) return;
    timer?.cancel();
    state.removeListener(listener);
    completer.complete(resumed);
  }

  listener = () {
    if (state.value == UTDConnectionState.connected) {
      finish(true);
    } else if (_isTerminal(state.value)) {
      finish(false);
    }
  };

  state.addListener(listener);
  timer = Timer(timeout, () => finish(false));
  return completer.future;
}

bool _isTerminal(UTDConnectionState state) =>
    state == UTDConnectionState.disconnected ||
    state == UTDConnectionState.error;

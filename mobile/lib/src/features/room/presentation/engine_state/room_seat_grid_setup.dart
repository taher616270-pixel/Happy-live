import 'dart:async';

import 'package:general/src/features/room/room_trace.dart';

/// The engine closes a room when it empties and opens a new one, with NO seat grid (`seat_count` 0), for whoever comes in next; every take is then
/// refused (HTTP 400 "no seat grid"; the kit reports it as `no_seat_grid`, on `lastSeatError` and on `onError`). The kit does not set seats up by
/// itself (a grid is the owner's decision: count, mode), and it shows no public sign of a missing grid before a take is refused, so the host (or an
/// admin) sets the grid up when the refusal says so, with the room's saved mode and its seat count, and takes the seat again. That holds on every
/// entry and every rejoin, because it follows the refusal, not a first join. Anyone else waits: the server hands the saved layout to the engine with
/// every token, and the host's own setup covers the rest.
class RoomSeatGridSetup {
  RoomSeatGridSetup({
    required this.canSetup,
    required this.setup,
    required this.lastErrorCode,
    void Function(String tag, String message)? trace,
  }) : _trace = trace ?? roomTrace;

  /// The grid setup of the room on screen (one per room screen); the seat tap and the owner's seat take go through it.
  static RoomSeatGridSetup? current;

  static const String noSeatGridCode = 'no_seat_grid';

  /// Host, or an admin who may open the room (read when it is needed: the admin list can arrive late).
  final bool Function() canSetup;

  /// `setupSeats` with the room's saved mode and its seat count, keeping the people on seats. False when it could not (no room, no controller).
  final Future<bool> Function() setup;

  /// The code of the kit's last seat error (never a user's data).
  final String? Function() lastErrorCode;
  final void Function(String tag, String message) _trace;

  Future<bool>? _running;
  bool _disposed = false;

  /// Who may set a room's seats up: its owner, or an admin of it.
  static bool mayOpenRoom({
    required bool isHost,
    required String me,
    required String? ownerId,
    required Iterable<Object?> admins,
    required Iterable<Object?> adminsInRoom,
  }) {
    if (isHost || (ownerId != null && me == ownerId)) return true;
    return admins.any((e) => e.toString() == me) || adminsInRoom.any((e) => e.toString() == me);
  }

  void dispose() {
    _disposed = true;
    if (identical(current, this)) current = null;
  }

  /// The setup itself. While one is running, a second call gets the same answer (the kit's `onError` and the take that was refused both ask).
  Future<bool> force() {
    if (_disposed || !canSetup()) return Future<bool>.value(false);
    return _running ??= _run();
  }

  Future<bool> _run() async {
    try {
      final ok = await setup();
      _trace('ROOM_CONN', 'seat grid setup ok=$ok');
      return ok;
    } finally {
      _running = null;
    }
  }

  /// The kit's `onError(code)`: the host or an admin sets the grid up as soon as the kit says it is missing.
  void onKitError(String code) {
    if (code == noSeatGridCode) unawaited(force());
  }

  /// The take of the room on screen: through its setup when there is one, as it is when none is registered (no room screen, a closed room). The seat tap
  /// and the owner's seat take call only this.
  static Future<bool> takeThroughCurrent(Future<bool> Function() attempt) {
    final grid = current;
    return grid == null ? attempt() : grid.take(attempt);
  }

  /// A seat take that, when the grid is missing, sets it up and takes once more. Anyone who may not set it up gets the refusal as it is.
  Future<bool> take(Future<bool> Function() attempt) async {
    final ok = await attempt();
    if (ok || _disposed || lastErrorCode() != noSeatGridCode) return ok;
    if (!await force()) return false;
    return attempt();
  }
}

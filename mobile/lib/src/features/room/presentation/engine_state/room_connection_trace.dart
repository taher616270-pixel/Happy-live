import 'package:flutter/foundation.dart';
import 'package:general/src/features/room/room_trace.dart';
import 'package:utd_audio_room_kit/utd_audio_room_kit.dart';

/// One short line in the release log for every change of the kit's connection state (`[ROOM_CONN] state=connected->reconnecting t=+41.2s`), so a
/// test on a device with the network switched off shows WHEN the kit moved, not only what the screen drew. It names no user, no room and no token:
/// only the two states and the seconds since the room's controller was watched.
class RoomConnectionTrace {
  RoomConnectionTrace(
    this._state, {
    void Function(String tag, String message)? sink,
    Stopwatch? clock,
  })  : _sink = sink ?? roomTrace,
        _clock = clock ?? (Stopwatch()..start()),
        _last = _state.value {
    _sink('ROOM_CONN', 'watching state=${_label(_last)}');
    _state.addListener(_onChange);
  }

  final ValueListenable<UTDConnectionState> _state;
  final void Function(String tag, String message) _sink;
  final Stopwatch _clock;
  UTDConnectionState _last;

  static String _label(UTDConnectionState s) => s.name;

  void _onChange() {
    final next = _state.value;
    if (next == _last) return;
    final seconds = (_clock.elapsedMilliseconds / 1000).toStringAsFixed(1);
    _sink('ROOM_CONN', 'state=${_label(_last)}->${_label(next)} t=+${seconds}s');
    _last = next;
  }

  void dispose() => _state.removeListener(_onChange);
}

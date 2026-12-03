import 'dart:async';
import 'dart:developer';

import 'package:flutter/foundation.dart' show visibleForTesting;
import 'package:general/src/features/room/engine/stream_config.dart';
import 'package:utd_audio_room_kit/utd_audio_room_kit.dart';

/// Warms the connection to the stream hosts while the rooms list is on screen, so the tap on a room finds DNS, TCP and TLS already done.
/// The kit sends unauthenticated HEAD requests only (no token, no room, no presence, no audio) and lets go by itself 45 seconds after the last
/// call, so it is asked again while the list stays up. Nothing here waits for the kit: the list never sits behind it.
class RoomListWarmer {
  RoomListWarmer({
    Future<void> Function()? warm,
    void Function()? stop,
    this.every = const Duration(seconds: 30),
  })  : _warm = warm ?? _kitWarm,
        _stop = stop ?? UTDRoomController.stopWarmingRoomList;

  final Future<void> Function() _warm;
  final void Function() _stop;

  /// Under the kit's 45 second window, so the warm-up never lapses while the list is up.
  final Duration every;

  Timer? _timer;

  @visibleForTesting
  bool get isWarming => _timer != null;

  /// The kit's call, a seam for the test. The kit (4.0) warms the RTC edge only: the device no longer calls a token host.
  @visibleForTesting
  static Future<void> Function() kit = UTDRoomController.warmForRoomList;

  static Future<void> _kitWarm() => kit();

  /// The rooms list appeared: warm now (after the frame that is being built, not in it) and keep it warm.
  void shown() {
    _timer?.cancel();
    _timer = Timer.periodic(every, (_) => _fire());
    scheduleMicrotask(_fire);
  }

  /// The rooms list went away: stop warming.
  void left() {
    _timer?.cancel();
    _timer = null;
    try {
      _stop();
    } catch (e) {
      log('[RoomListWarmer] stop failed: $e', name: 'room_nav');
    }
  }

  void _fire() {
    try {
      unawaited(_warm().catchError((Object e) => log('[RoomListWarmer] warm failed: $e', name: 'room_nav')));
    } catch (e) {
      log('[RoomListWarmer] warm failed: $e', name: 'room_nav');
    }
  }
}

final RoomListWarmer roomListWarmer = RoomListWarmer();

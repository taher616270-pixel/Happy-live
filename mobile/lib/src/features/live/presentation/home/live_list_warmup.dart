import 'dart:async';

import 'package:flutter/foundation.dart' show visibleForTesting;
import 'package:utd_live_room_kit/utd_live_room_kit.dart' as live;

/// Warms the connection to the live engine while the list of broadcasts is on screen, so tapping a card finds it ready.
///
/// Only the kit's own call: it opens the media edge of the last join (HEAD requests, no token, no room, no presence, no sound; the kit, 4.0,
/// no longer calls a token host, so a first launch with no join behind it warms nothing), renews
/// itself while the list stays up, and lets go after 45 seconds without another call, when the app goes to the background, or on [stop].
/// It runs after the first frame and never waits, so it cannot slow the list down; a failure is the kit's to swallow.
abstract final class LiveListWarmup {
  const LiveListWarmup._();

  static void _warmKit() => unawaited(live.UTDRoomController.warmForRoomList());

  static void _releaseKit() => live.UTDRoomController.stopWarmingRoomList();

  /// The kit calls; a test replaces them.
  @visibleForTesting
  static void Function() warm = _warmKit;

  @visibleForTesting
  static void Function() release = _releaseKit;

  /// The list appeared or was refreshed: extend the warm-up.
  static void start() => warm();

  /// The list left the screen.
  static void stop() => release();

  @visibleForTesting
  static void reset() {
    warm = _warmKit;
    release = _releaseKit;
  }
}

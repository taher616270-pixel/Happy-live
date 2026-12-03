import 'dart:ui' show FrameTiming;

import 'package:flutter/foundation.dart';
import 'package:flutter/scheduler.dart';

/// The switch of the blur behind the glass of the room (a glass look of a theme): on while the phone keeps up, off for the rest of THIS stay in the room on a phone that does not. No setting for the admin or the user, and nothing is kept: every stay in the room judges again.
///
/// While a glass surface is on the screen the raster time of each frame is counted, after the first [warmUp] of the stay (entering the room is always heavy). Of every [window] frames, if [slowLimit] or more took longer than [slowFrame] to draw the window is a slow
/// one; two slow windows one after the other turn the blur off (the fill and the line of the glass stay), a good window in between starts the count again. The last glass surface leaving the screen ends the stay.
abstract final class RoomGlassBlur {
  /// A frame that took longer than this to raster is a slow one (a 60 Hz frame is 16.7 ms).
  static const Duration slowFrame = Duration(milliseconds: 20);

  /// How long after the stay begins the frames are not counted.
  static const Duration warmUp = Duration(seconds: 3);

  /// How many frames make one judgement, and how many of them may be slow (a third).
  static const int window = 90;
  static const int slowLimit = 30;

  /// How many slow windows in a row turn the blur off.
  static const int slowWindowsToOff = 2;

  static final ValueNotifier<bool> enabled = ValueNotifier<bool>(true);

  static final Stopwatch _stay = Stopwatch();
  static int _seen = 0;
  static int _slow = 0;
  static int _slowWindows = 0;
  static int _surfaces = 0;
  static bool _skipWarmUp = false;

  /// A glass surface came on screen: the first one begins a stay (the blur is on, the clock of the warm-up starts, the frames are counted).
  static void mount() {
    if (_surfaces++ == 0) {
      enabled.value = true;
      _seen = 0;
      _slow = 0;
      _slowWindows = 0;
      _stay
        ..reset()
        ..start();
      SchedulerBinding.instance.addTimingsCallback(_onTimings);
    }
  }

  /// A glass surface left the screen: the last one ends the stay.
  static void unmount() {
    if (_surfaces > 0 && --_surfaces == 0) {
      SchedulerBinding.instance.removeTimingsCallback(_onTimings);
      _stay.stop();
    }
  }

  static void _onTimings(List<FrameTiming> timings) {
    for (final t in timings) {
      record(t.rasterDuration);
    }
  }

  /// One frame's raster time. Public so a test can feed the frames it wants.
  static void record(Duration raster) {
    if (!enabled.value) return;
    if (!_skipWarmUp && _stay.elapsed < warmUp) return;
    _seen++;
    if (raster > slowFrame) _slow++;
    if (_seen < window) return;
    final tooSlow = _slow >= slowLimit;
    _seen = 0;
    _slow = 0;
    _slowWindows = tooSlow ? _slowWindows + 1 : 0;
    if (_slowWindows >= slowWindowsToOff) enabled.value = false;
  }

  @visibleForTesting
  static void resetForTest({bool skipWarmUp = false}) {
    if (_surfaces > 0) SchedulerBinding.instance.removeTimingsCallback(_onTimings);
    _surfaces = 0;
    _seen = 0;
    _slow = 0;
    _slowWindows = 0;
    _stay
      ..stop()
      ..reset();
    _skipWarmUp = skipWarmUp;
    enabled.value = true;
  }
}

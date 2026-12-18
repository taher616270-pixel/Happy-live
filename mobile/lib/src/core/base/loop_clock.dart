import 'package:flutter/foundation.dart';

/// One clock for every looping decoration of the app (a colour band that slides, a shimmer): its phase is the time since the app started, modulo the cycle, so two
/// screens that draw the same loop are always on the same frame and moving between them does not jump. It runs nothing by itself: a widget that animates reads
/// [phase] from its own ticker (a ticker stops when the page is not shown, and with the system's "reduce motion" the widget does not start one).
abstract final class LoopClock {
  static final Stopwatch _since = Stopwatch()..start();

  static double? _frozen;

  /// Where in [cycle] the clock is now, from 0 (included) to 1 (excluded). A test freezes it with [freeze] so a picture is the same on every run.
  static double phase(Duration cycle) {
    final frozen = _frozen;
    if (frozen != null) return frozen;
    return phaseAt(_since.elapsed, cycle);
  }

  /// [phase] at a given time since the start: the arithmetic alone, so a test names the instant instead of waiting for it.
  @visibleForTesting
  static double phaseAt(Duration elapsed, Duration cycle) {
    final span = cycle.inMicroseconds;
    return (elapsed.inMicroseconds % span) / span;
  }

  /// Whether the clock is held on one phase (the widgets then draw it and start no ticker, so a test that settles does not wait for a loop that never ends).
  static bool get isFrozen => _frozen != null;

  @visibleForTesting
  static void freeze(double? phase) => _frozen = phase;
}

import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/image_draw_probe.dart';
import 'package:general/src/core/base/join_timeline_switch.dart';
import 'package:general/src/core/network/swallowed.dart';

/// The stage names of a screen entry. A feature stamps its own stage with `JoinTimeline.mark(JoinStage.x)`; the base stamps the rest.
abstract final class JoinStage {
  const JoinStage._();

  /// The screen's first frame is built after the route was pushed (stamped by the timeline itself, one frame after [navigate]).
  static const String screen = 'screen';
  static const String navigate = 'navigate';

  /// The first seat that has a person on it (see [JoinTimeline.seatsFilled]); stamped by whoever draws the seats.
  static const String seatsPeople = 'seatsPeople';

  /// The LAST picture that became ready after [navigate] and before the first [seatsPeople] or [comments] (at most
  /// [JoinTimeline.imagesWindow] after [navigate]); [imagesNet] and [imagesDisk] count how many needed the network or not.
  static const String images = 'images';
  static const String imagesNet = 'imagesNet';
  static const String imagesDisk = 'imagesDisk';

  /// The first chat line shown on the screen, whether it is history or live (see [JoinTimeline.commentShown]).
  static const String comments = 'comments';

  static const String enterReq = 'enterReq';
  static const String enterResp = 'enterResp';
  static const String tokenReq = 'tokenReq';
  static const String tokenResp = 'tokenResp';
  static const String connected = 'connected';
  static const String firstAudio = 'firstAudio';
}

/// Tap-to-audio stamps of one entry, written as ONE log line per entry:
///
/// `[JOIN_TT] id=3 tap=0 navigate=312 screen=330 enterReq=315 tokenReq=316 tokenResp=640 seatsPeople=700 enterResp=410 images=900 imagesNet=2 imagesDisk=14 comments=950 connected=2900 firstAudio=3100`
///
/// Stages are in the order they were reached (a stage that never happened is simply absent: a missing `connected` is a
/// join that never connected). Values are milliseconds since the tap, except `imagesNet` and `imagesDisk`, which are counts.
/// The line goes out on `firstAudio`, five seconds after `connected`, when the next
/// entry starts, or after [flushAfter] without either, so an entry that never connects still leaves its partial line.
///
/// On in debug builds, with `--dart-define=JOIN_TIMELINE=true`, or when the panel switch [JoinTimelineSwitch] is on. Off, every
/// call is a cheap no-op.
class JoinTimeline {
  JoinTimeline._();

  static const bool _defined = bool.fromEnvironment('JOIN_TIMELINE');

  /// Debug mode, injectable so the release case (flag off, no define) can be tested from a debug test binary.
  @visibleForTesting
  static bool debugMode = kDebugMode;

  static bool get enabled => debugMode || _defined || JoinTimelineSwitch.on;

  static const Duration flushAfter = Duration(seconds: 20);

  /// Where the line goes (logcat as `flutter` by default); tests read it here.
  @visibleForTesting
  static void Function(String line) sink = debugPrint;

  static Stopwatch? _watch;

  /// How long the entry has been running, in ms. A test sets its own clock here so no stage depends on how fast the machine is.
  @visibleForTesting
  static int Function(Stopwatch watch) elapsedMs = _realElapsed;

  static int _realElapsed(Stopwatch watch) => watch.elapsedMilliseconds;
  static String _id = '';
  static final Map<String, int> _stages = <String, int>{};
  static Timer? _flush;

  /// Stamp the tap (call at the very start of the navigation).
  static void start(String id) {
    if (!enabled) return;
    _emit();
    _id = id;
    _stages.clear();
    _watch = Stopwatch()..start();
    _stages['tap'] = 0;
    _flush = Timer(flushAfter, _emit);
    ImageDrawProbe.listener = _onImage;
  }

  /// Stamp a stage relative to the last [start]. The first stamp of a stage wins.
  static void mark(String stage) {
    if (!enabled) return;
    final watch = _watch;
    if (watch == null) return;
    _stages.putIfAbsent(stage, () => elapsedMs(watch));
    if (stage == JoinStage.navigate) _stampScreenNextFrame(watch);
    if (stage == JoinStage.firstAudio) _emit();
    if (stage == JoinStage.connected) {
      // firstAudio follows within moments; the line still goes out if it never comes.
      _flush?.cancel();
      _flush = Timer(const Duration(seconds: 5), _emit);
    }
  }

  /// The route was pushed: the frame after it is the one that builds the screen, so that frame's end is when the screen is up.
  static void _stampScreenNextFrame(Stopwatch entry) {
    try {
      final binding = WidgetsBinding.instance;
      binding.addPostFrameCallback((_) {
        // Only for the entry that asked: a newer tap started its own stopwatch.
        if (!identical(entry, _watch)) return;
        mark(JoinStage.screen);
      });
      // asks for the next draw when none is coming (the same call setState makes)
      binding.ensureVisualUpdate();
    } catch (swallowedError, swallowedStack) {
      // No binding (a plain unit test): there is no frame to wait for.
      logSwallowed(swallowedError, swallowedStack, 'JoinTimeline._stampScreenNextFrame');
    }
  }

  /// Stamp a stage that keeps moving: the LAST stamp wins (the last picture drawn, the last seat filled).
  static void markLast(String stage) {
    if (!enabled) return;
    final watch = _watch;
    if (watch == null) return;
    _stages[stage] = elapsedMs(watch);
  }

  /// Count one more of [counter] for the entry in progress.
  static void bump(String counter) {
    if (!enabled || _watch == null) return;
    _stages[counter] = (_stages[counter] ?? 0) + 1;
  }

  /// Whoever draws the seats calls this on every seat change with the user id on each seat (null or empty = empty seat): the first
  /// call with a person on it stamps [JoinStage.seatsPeople].
  static void seatsFilled(Iterable<String?> occupantIds) {
    if (!enabled || _watch == null) return;
    if (occupantIds.any((id) => id != null && id.isNotEmpty)) mark(JoinStage.seatsPeople);
  }

  /// Whoever shows the chat calls this when a line is shown (history or live): the first one stamps [JoinStage.comments].
  static void commentShown() => mark(JoinStage.comments);

  /// How long after `navigate` a picture still counts as part of the opening.
  @visibleForTesting
  static Duration imagesWindow = defaultImagesWindow;

  static const Duration defaultImagesWindow = Duration(seconds: 8);

  /// Pictures only count between `navigate` and the first of: a person on a seat, a chat line, [imagesWindow] after `navigate`. The
  /// ones of the page the user left are not the screen's, and the ones that come later (a scroll, a gift) are not the opening.
  static void _onImage({required bool fromNetwork}) {
    final navigated = _stages[JoinStage.navigate];
    final watch = _watch;
    if (navigated == null || watch == null) return;
    if (_stages.containsKey(JoinStage.seatsPeople) || _stages.containsKey(JoinStage.comments)) return;
    if (elapsedMs(watch) - navigated > imagesWindow.inMilliseconds) return;
    markLast(JoinStage.images);
    bump(fromNetwork ? JoinStage.imagesNet : JoinStage.imagesDisk);
  }

  /// Writes the line of the entry in progress (if any) and forgets it.
  static void _emit() {
    _flush?.cancel();
    _flush = null;
    if (identical(ImageDrawProbe.listener, _onImage)) ImageDrawProbe.listener = null;
    if (_watch == null) return;
    final parts = _stages.entries.map((e) => '${e.key}=${e.value}').join(' ');
    sink('[JOIN_TT] id=$_id $parts');
    _watch = null;
    _stages.clear();
  }

  @visibleForTesting
  static void resetForTest() {
    _flush?.cancel();
    _flush = null;
    _watch = null;
    _stages.clear();
    if (identical(ImageDrawProbe.listener, _onImage)) ImageDrawProbe.listener = null;
    imagesWindow = defaultImagesWindow;
    elapsedMs = _realElapsed;
    sink = debugPrint;
    debugMode = kDebugMode;
  }
}

import 'package:flutter/foundation.dart';

/// Where the time goes between "the user tapped a room" and "audio flows".
///
/// Join latency was only measurable in a debug build (`[JOIN_TT]` went through
/// [utdLog], compiled out of release), so a slow join on a real phone left no
/// numbers behind. This timeline prints in release too, behind a flag, as ONE
/// summary line per join, in the same `[JOIN_TT]` family the host app stamps:
///
///     [JOIN_TT] summary room=r1 tokenReq=3ms tokenResp=210ms dial1=212ms
///               dial1Failed=4219ms dial2=5230ms connected=6890ms firstAudio=7102ms
///
/// Stages are milliseconds from [begin]. `dialN` is the start of connect
/// attempt N, `dialNFailed` its failure, `connected` the moment the session is
/// up (signal socket + join response + ICE all done: the media client does not
/// expose those three apart), `firstAudio` the first audible speaker.
///
/// Off by default in release ([enabled] follows [kDebugMode]); set
/// `UTDJoinTimeline.enabled = true` once at startup to collect numbers from a
/// field build. It costs a few string appends per join and never throws.
class UTDJoinTimeline {
  UTDJoinTimeline._();

  /// Whether the timeline records and prints. Defaults to debug builds only.
  static bool enabled = kDebugMode;

  /// Where the lines go. Defaults to [debugPrint] (visible in `adb logcat` on a
  /// release build). Tests and apps may redirect it.
  static void Function(String line) sink = _print;

  static void _print(String line) => debugPrint(line);

  static Stopwatch? _watch;
  static String _room = '';
  static final List<MapEntry<String, int>> _stages = [];
  static bool _printed = false;

  /// Starts a join. Flushes an unfinished previous one first, so a join that
  /// never reached audio still leaves its line.
  static void begin(String room) {
    if (!enabled) return;
    flush();
    _room = room;
    _stages.clear();
    _printed = false;
    _watch = Stopwatch()..start();
  }

  /// Stamps [stage] relative to [begin]. A repeated stage name is kept once
  /// (first stamp wins) except `dialN` names, which are distinct by number.
  static void mark(String stage) {
    if (!enabled) return;
    final watch = _watch;
    if (watch == null || _printed) return;
    if (_stages.any((e) => e.key == stage)) return;
    _stages.add(MapEntry(stage, watch.elapsedMilliseconds));
  }

  /// Prints the summary line for the join in progress, once.
  static void flush() {
    if (!enabled) return;
    if (_watch == null || _printed || _stages.isEmpty) return;
    _printed = true;
    final parts = _stages.map((e) => '${e.key}=${e.value}ms').join(' ');
    try {
      sink('[JOIN_TT] summary room=$_room $parts');
    } catch (_) {}
  }

  /// Marks `firstAudio` and prints: the join reached its end.
  static void finish() {
    mark('firstAudio');
    flush();
  }

  @visibleForTesting
  static void reset() {
    _watch = null;
    _room = '';
    _stages.clear();
    _printed = false;
    enabled = kDebugMode;
    sink = _print;
  }
}

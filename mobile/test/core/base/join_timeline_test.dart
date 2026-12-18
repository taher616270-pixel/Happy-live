import 'package:fake_async/fake_async.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/join_timeline.dart';
import 'package:general/src/core/base/join_timeline_switch.dart';

void main() {
  late List<String> lines;

  setUp(() {
    lines = [];
    JoinTimeline.resetForTest();
    JoinTimeline.sink = lines.add;
  });
  tearDown(() {
    JoinTimeline.resetForTest();
    JoinTimelineSwitch.on = false;
  });

  test('one entry is ONE line with every stage in the order it was reached', () {
    JoinTimeline.start('3');
    for (final s in ['navigate', 'tokenReq', 'tokenResp', 'connected', 'firstAudio']) {
      JoinTimeline.mark(s);
    }

    expect(lines, hasLength(1));
    final line = lines.single;
    expect(line, startsWith('[JOIN_TT] id=3 tap=0 '));
    final order = ['tap', 'navigate', 'tokenReq', 'tokenResp', 'connected', 'firstAudio'];
    final at = [for (final s in order) line.indexOf('$s=')];
    expect(at.every((i) => i >= 0), isTrue, reason: line);
    expect(List.of(at)..sort(), at, reason: 'the order of the stages');
  });

  test('a stage stamped twice keeps the first time', () {
    fakeAsync((async) {
      JoinTimeline.start('3');
      JoinTimeline.mark('tokenReq');
      final first = lines.isEmpty;
      JoinTimeline.mark('tokenReq');
      JoinTimeline.mark('firstAudio');
      expect(first, isTrue);
      expect('tokenReq='.allMatches(lines.single).length, 1);
    });
  });

  test('the second stamp of a stage does not move its time', () {
    var clock = 0;
    JoinTimeline.elapsedMs = (_) => clock;
    JoinTimeline.start('3');
    clock = 5;
    JoinTimeline.mark('tokenReq');
    clock = 35;
    JoinTimeline.mark('tokenReq');
    JoinTimeline.mark('firstAudio');
    final at = int.parse(RegExp(r'tokenReq=(\d+)').firstMatch(lines.single)!.group(1)!);
    expect(at, 5, reason: lines.single);
  });

  test('an entry that never connects still leaves its partial line, after the wait', () {
    fakeAsync((async) {
      JoinTimeline.start('3');
      JoinTimeline.mark('navigate');
      expect(lines, isEmpty);

      async.elapse(JoinTimeline.flushAfter + const Duration(seconds: 1));

      expect(lines, hasLength(1));
      expect(lines.single, contains('navigate='));
      expect(lines.single, isNot(contains('connected=')));
    });
  });

  test('connected without firstAudio is written five seconds later', () {
    fakeAsync((async) {
      JoinTimeline.start('3');
      JoinTimeline.mark('connected');
      async.elapse(const Duration(seconds: 4));
      expect(lines, isEmpty);

      async.elapse(const Duration(seconds: 2));

      expect(lines.single, contains('connected='));
    });
  });

  test('the next entry closes the one before it, once', () {
    JoinTimeline.start('3');
    JoinTimeline.mark('navigate');
    JoinTimeline.start('4');
    JoinTimeline.mark('firstAudio');

    expect(lines, hasLength(2));
    expect(lines.first, startsWith('[JOIN_TT] id=3 '));
    expect(lines.last, startsWith('[JOIN_TT] id=4 '));
  });

  test('the panel switch drives it (a release build has only this)', () {
    // The test binary is a debug one, so only the switch's own value is pinned here.
    JoinTimelineSwitch.apply(true);
    expect(JoinTimelineSwitch.on, isTrue);
    JoinTimelineSwitch.apply(null);
    expect(JoinTimelineSwitch.on, isFalse, reason: 'an answer without the key is off');
  });

  test('a release build with no define and the switch off logs nothing', () {
    JoinTimeline.debugMode = false;
    JoinTimelineSwitch.on = false;
    expect(JoinTimeline.enabled, isFalse);
    JoinTimeline.start('3');
    JoinTimeline.mark('firstAudio');
    expect(lines, isEmpty);
  });

  test('a release build with the switch on logs', () {
    JoinTimeline.debugMode = false;
    JoinTimelineSwitch.on = true;
    expect(JoinTimeline.enabled, isTrue);
    JoinTimeline.start('3');
    JoinTimeline.mark('firstAudio');
    expect(lines, hasLength(1));
  });

  test('the reset puts the debug flag back (the release tests above must not leak)', () {
    JoinTimeline.debugMode = false;
    JoinTimeline.resetForTest();
    expect(JoinTimeline.debugMode, isTrue, reason: 'this test binary is a debug one');
  });
}

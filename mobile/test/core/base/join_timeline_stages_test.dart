import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/join_timeline.dart';
import 'package:general/src/core/base/image_draw_probe.dart';
import 'package:general/src/core/base/join_timeline_switch.dart';
import 'package:general/src/core/base/payload_keys.dart';

/// The stages added to the timeline: `screen` (the first frame after the route was pushed), `seatsPeople`, `images`, `comments`.
void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  late List<String> lines;
  var clock = 0;

  setUp(() {
    lines = [];
    JoinTimeline.resetForTest();
    JoinTimeline.sink = lines.add;
    clock = 0;
    JoinTimeline.elapsedMs = (_) => clock;
  });
  tearDown(() {
    JoinTimeline.resetForTest();
    JoinTimelineSwitch.on = false;
    PayloadKeys.clear();
  });

  void frame() {
    WidgetsBinding.instance.handleBeginFrame(Duration.zero);
    WidgetsBinding.instance.handleDrawFrame();
  }

  // the timeline's clock moves only here: no stage depends on how busy the runner is
  void wait(int ms) => clock += ms;

  int at(String line, String stage) => int.parse(RegExp('$stage=(\\d+)').firstMatch(line)!.group(1)!);

  test('screen is stamped by the first frame after navigate, never before', () {
    JoinTimeline.start('3');
    JoinTimeline.mark(JoinStage.navigate);
    JoinTimeline.mark(JoinStage.firstAudio);
    expect(lines.single, isNot(contains('screen=')), reason: 'no frame has been drawn yet');

    lines.clear();
    JoinTimeline.start('4');
    JoinTimeline.mark(JoinStage.navigate);
    frame();
    JoinTimeline.mark(JoinStage.firstAudio);
    final line = lines.single;
    expect(line, contains('screen='), reason: line);
    expect(line.indexOf('navigate='), lessThan(line.indexOf('screen=')));
  });

  test('a frame that comes after a NEWER tap does not stamp the older entry onto it', () {
    JoinTimeline.start('3');
    JoinTimeline.mark(JoinStage.navigate);
    JoinTimeline.start('4');
    frame();
    JoinTimeline.mark(JoinStage.firstAudio);
    expect(lines, hasLength(2));
    expect(lines.last, startsWith('[JOIN_TT] id=4 '));
    expect(lines.last, isNot(contains('screen=')));
  });

  test('images: only pictures after navigate count, the last one is the time, net and disk are counted apart', () {
    JoinTimeline.start('3');
    ImageDrawProbe.ready(fromNetwork: true); // the page the user left
    JoinTimeline.mark(JoinStage.navigate);
    ImageDrawProbe.ready(fromNetwork: true);
    ImageDrawProbe.ready(fromNetwork: false);
    ImageDrawProbe.ready(fromNetwork: false);
    wait(20);
    ImageDrawProbe.ready(fromNetwork: false);
    JoinTimeline.mark(JoinStage.firstAudio);
    final line = lines.single;
    expect(line, contains('imagesNet=1 '), reason: line);
    expect(line, contains('imagesDisk=3'), reason: line);
    expect(at(line, 'images') - at(line, 'navigate'), 20,
        reason: 'the LAST picture, not the first: $line');
  });

  test('the image listener is only installed while an entry is in progress', () {
    expect(ImageDrawProbe.listener, isNull);
    JoinTimeline.start('3');
    expect(ImageDrawProbe.listener, isNotNull);
    JoinTimeline.mark(JoinStage.firstAudio);
    expect(ImageDrawProbe.listener, isNull);
  });

  test('a release build with the timeline off installs no image listener', () {
    JoinTimeline.debugMode = false;
    JoinTimelineSwitch.on = false;
    JoinTimeline.start('3');
    expect(ImageDrawProbe.listener, isNull);
  });

  test('seatsPeople: seats with nobody on them never stamp it', () {
    JoinTimeline.start('3');
    JoinTimeline.seatsFilled([null, '', null]);
    JoinTimeline.seatsFilled(const []);
    JoinTimeline.mark(JoinStage.firstAudio);
    expect(lines.single, isNot(contains('seatsPeople=')), reason: lines.single);
  });

  test('seatsPeople: the first person stamps it, once', () {
    JoinTimeline.start('3');
    JoinTimeline.seatsFilled([null, '', null]);
    JoinTimeline.seatsFilled(const []);
    JoinTimeline.mark(JoinStage.navigate);
    JoinTimeline.seatsFilled([null, '42']);
    wait(20);
    JoinTimeline.seatsFilled(['42', '43']);
    JoinTimeline.mark(JoinStage.firstAudio);
    final line = lines.single;
    expect('seatsPeople='.allMatches(line).length, 1, reason: line);
    expect(at(line, 'seatsPeople'), 0, reason: 'the first call with a person, not the later one: $line');
  });

  test('comments: the first line shown wins', () {
    JoinTimeline.start('3');
    JoinTimeline.commentShown();
    wait(20);
    JoinTimeline.commentShown();
    JoinTimeline.mark(JoinStage.firstAudio);
    expect(at(lines.single, 'comments'), 0, reason: lines.single);
  });

  test('the panel answer under `join_timeline` turns the switch on and off (the key the app listens to)', () {
    JoinTimelineSwitch.on = false;
    JoinTimelineSwitch.register();
    PayloadKeys.deliver({'join_timeline': true});
    expect(JoinTimelineSwitch.on, isTrue);
    PayloadKeys.deliver({'join_timeline': false});
    expect(JoinTimelineSwitch.on, isFalse);
    JoinTimelineSwitch.on = false;
    PayloadKeys.deliver({'room_join_timeline': true});
    expect(JoinTimelineSwitch.on, isFalse, reason: 'any other name is not this switch');
  });

  test('images: the first person on a seat closes the window', () {
    JoinTimeline.start('3');
    JoinTimeline.mark(JoinStage.navigate);
    ImageDrawProbe.ready(fromNetwork: false);
    JoinTimeline.mark(JoinStage.seatsPeople);
    ImageDrawProbe.ready(fromNetwork: true);
    ImageDrawProbe.ready(fromNetwork: false);
    JoinTimeline.mark(JoinStage.firstAudio);
    final line = lines.single;
    expect(line, contains('imagesDisk=1'), reason: line);
    expect(line, isNot(contains('imagesNet=')), reason: line);
  });

  test('images: the first chat line closes the window', () {
    JoinTimeline.start('3');
    JoinTimeline.mark(JoinStage.navigate);
    ImageDrawProbe.ready(fromNetwork: true);
    JoinTimeline.commentShown();
    ImageDrawProbe.ready(fromNetwork: true);
    JoinTimeline.mark(JoinStage.firstAudio);
    expect(lines.single, contains('imagesNet=1 '), reason: lines.single);
  });

  test('images: a picture later than the window after navigate is not the opening', () {
    JoinTimeline.imagesWindow = const Duration(milliseconds: 30);
    JoinTimeline.start('3');
    JoinTimeline.mark(JoinStage.navigate);
    ImageDrawProbe.ready(fromNetwork: false);
    wait(60);
    ImageDrawProbe.ready(fromNetwork: true);
    JoinTimeline.mark(JoinStage.firstAudio);
    final line = lines.single;
    expect(line, contains('imagesDisk=1'), reason: line);
    expect(line, isNot(contains('imagesNet=')), reason: line);
  });

  test('the window is 8 seconds by default', () {
    expect(JoinTimeline.defaultImagesWindow, const Duration(seconds: 8));
    expect(JoinTimeline.imagesWindow, JoinTimeline.defaultImagesWindow);
  });
}

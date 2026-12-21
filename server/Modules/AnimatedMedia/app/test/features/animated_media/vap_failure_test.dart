import 'dart:async';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:flutter_vap2/flutter_vap.dart';
import 'package:general/src/features/animated_media/widgets/cache_vap_widget.dart';
import 'package:general/src/features/animated_media/widgets/cache_video_widget.dart';
import 'package:general/src/features/animated_media/widgets/vap_frame_with_fallback.dart';
import 'package:hive/hive.dart';
import 'package:visibility_detector/visibility_detector.dart';

/// A ware declared `vap` whose file is a plain mp4 (Mice king on Nuo, 11-24): the native answers the play call with `{"status":"failure"}`. The widget used
/// to ignore that answer (and a looping frame read it as the end of the clip), so its owner never learned and the card stayed transparent.
void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  late File clip;
  setUpAll(() {
    VisibilityDetectorController.instance.updateInterval = Duration.zero;
    Hive.init(Directory.systemTemp.createTempSync('vap_failure_hive').path);
    clip = File('${Directory.systemTemp.createTempSync('vap_failure').path}/c.bin')..writeAsBytesSync([1, 2, 3]);
  });
  tearDown(() {
    VapView.debugViewBuilder = null;
    CachedVapWidget.fileResolver = null;
    CacheVideoWidget.fileResolver = null;
  });

  void native(Map<String, String> answer) {
    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger.setMockMethodCallHandler(const MethodChannel('flutter_vap_view_7'), (call) async {
      if (call.method == 'playPath') return answer;
      return true;
    });
    VapView.debugViewBuilder = (p, onCreated) {
      WidgetsBinding.instance.addPostFrameCallback((_) => onCreated(7));
      return const SizedBox(key: ValueKey('vap-native'));
    };
    CachedVapWidget.fileResolver = (_) async => clip;
  }

  Future<void> wait(WidgetTester tester) async {
    for (var i = 0; i < 6; i++) {
      await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 60)));
      await tester.pump();
    }
  }

  Widget host(Widget child) => Directionality(textDirection: TextDirection.ltr, child: Center(child: child));

  testWidgets('a looping frame the native cannot play tells its owner once and draws nothing', (tester) async {
    native({'status': 'failure', 'errorMsg': 'not a vap file'});
    var errors = 0;
    await tester.pumpWidget(host(CachedVapWidget(url: 'https://t/a.mp4', isLoop: true, pauseWhenHidden: true, detectError: () => errors++)));
    await wait(tester);
    expect(errors, 1);
    expect(find.byKey(const ValueKey('vap-native')), findsNothing);
  });

  for (final why in ['superseded', 'disposed']) {
    testWidgets('a play that was $why is not a failed clip: the owner is not told', (tester) async {
      native({'status': 'failure', 'errorMsg': why});
      var errors = 0;
      await tester.pumpWidget(host(CachedVapWidget(url: 'https://t/a.mp4', isLoop: true, pauseWhenHidden: true, detectError: () => errors++)));
      await wait(tester);
      expect(errors, 0);
    });
  }

  testWidgets('a frame that plays is left alone', (tester) async {
    final never = Completer<Map<String, String>>();
    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger.setMockMethodCallHandler(const MethodChannel('flutter_vap_view_7'), (call) async {
      if (call.method == 'playPath') return never.future;
      return true;
    });
    VapView.debugViewBuilder = (p, onCreated) {
      WidgetsBinding.instance.addPostFrameCallback((_) => onCreated(7));
      return const SizedBox(key: ValueKey('vap-native'));
    };
    CachedVapWidget.fileResolver = (_) async => clip;
    var errors = 0;
    await tester.pumpWidget(host(CachedVapWidget(url: 'https://t/a.mp4', isLoop: true, pauseWhenHidden: true, detectError: () => errors++)));
    await wait(tester);
    expect(errors, 0);
    expect(find.byKey(const ValueKey('vap-native')), findsOneWidget);
  });

  testWidgets('the frame with a fallback: a file the VAP player cannot play goes to the plain video player', (tester) async {
    native({'status': 'failure', 'errorMsg': 'not a vap file'});
    await tester.pumpWidget(host(VapFrameWithFallback(url: 'https://t/a.mp4', width: 200, onNoFrame: () {})));
    expect(find.byType(CachedVapWidget), findsOneWidget);
    await wait(tester);
    expect(find.byType(CachedVapWidget), findsNothing);
    expect(find.byType(CacheVideoWidget), findsOneWidget);
  });

  testWidgets('a player that reports twice, or after it is gone, does not move the frame again: the video had its turn, the still stays', (tester) async {
    native({'status': 'failure', 'errorMsg': 'not a vap file'});
    CacheVideoWidget.fileResolver = (_) async => null; // the video has no file: it fails too
    await tester.pumpWidget(host(VapFrameWithFallback(url: 'https://t/a.mp4', width: 200, stillUrl: 'https://t/still.png', onNoFrame: () {})));
    await wait(tester);
    await wait(tester);
    final state = tester.state<VapFrameWithFallbackState>(find.byType(VapFrameWithFallback));
    expect(state.stage, VapFrameStage.still);
    // the VAP player, long gone, reports again (twice)
    state.reportFailure(VapFrameStage.vap);
    state.reportFailure(VapFrameStage.vap);
    // read at once: a video put back would fail again by itself (it has no file) and hide the mistake
    expect(state.stage, VapFrameStage.still, reason: 'the video must not come back over the still');
    await tester.pump();
    expect(find.byType(CacheVideoWidget), findsNothing);
  });
}

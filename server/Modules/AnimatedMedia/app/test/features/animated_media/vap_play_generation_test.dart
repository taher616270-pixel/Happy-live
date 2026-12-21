import 'dart:async';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:flutter_vap2/flutter_vap.dart';
import 'package:general/src/features/animated_media/clip_outcome_signal.dart';
import 'package:general/src/features/animated_media/widgets/cache_vap_widget.dart';
import 'package:hive/hive.dart';

/// A stopped play and the answers the app gets for it. Native as VapCallRouter + AnimView behave: `stop` is answered at once, and (vap 2.0.21)
/// the stopped decoder's onVideoComplete answers the play call still waiting; with `stopAnswersPlay: false` the play stays waiting.
/// The old play's answer must not hide the clip that follows nor tell the gift queue that the new gift ended.
class _RouterNative {
  _RouterNative(this.messenger, {required this.stopAnswersPlay});
  final TestDefaultBinaryMessenger messenger;
  final bool stopAnswersPlay;
  final List<String> calls = [];
  Completer<Map<String, String>>? pending;

  /// The clip plays to its end: the play call waiting is answered (once).
  void endClip() {
    final c = pending;
    pending = null;
    c?.complete({'status': 'complete'});
  }

  void channel(String name) {
    messenger.setMockMethodCallHandler(MethodChannel(name), (call) async {
      calls.add(call.method);
      if (call.method == 'playPath') {
        final c = Completer<Map<String, String>>();
        pending = c;
        return c.future;
      }
      if (call.method == 'stop' && stopAnswersPlay) {
        final c = pending;
        pending = null;
        // AnimView: stopPlay -> release -> onVideoComplete, a moment later.
        scheduleMicrotask(() => c?.complete({'status': 'complete'}));
      }
      return true;
    });
  }
}

class _Handler implements ClipOutcomeHandler {
  int vapCompleted = 0;
  final List<String?> clips = [];
  @override
  void onVapCompleted({String? clip}) {
    vapCompleted++;
    clips.add(clip);
  }
  @override
  void onAlphaLoadFailed({required bool Function() isStale}) {}
  @override
  void onAlphaCompleted({required bool Function() isStale}) {}
  @override
  void onSvgaFinished() {}
  @override
  void onVapLoadFailed() {}
  @override
  void onVideoFileMissing() {}
  @override
  void onVideoLoadFailed() {}
  @override
  void onVideoEnded() {}
}

Future<void> _wait(WidgetTester tester) async {
  for (var i = 0; i < 6; i++) {
    await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 60)));
    await tester.pump();
  }
}

Widget _host(Widget child) => Directionality(textDirection: TextDirection.ltr, child: Center(child: child));

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  late File clip;
  setUpAll(() {
    Hive.init(Directory.systemTemp.createTempSync('vap_gen_hive').path);
    clip = File('${Directory.systemTemp.createTempSync('vap_gen').path}/c.bin')..writeAsBytesSync([1, 2, 3]);
  });
  tearDown(() {
    VapView.debugViewBuilder = null;
    CachedVapWidget.fileResolver = null;
    ClipOutcomeSignal.handler = null;
  });

  for (final stopAnswersPlay in [false, true]) {
    testWidgets('url changes mid-play (stopAnswersPlay=$stopAnswersPlay): the new gift still shows and has not ended', (tester) async {
      final native = _RouterNative(TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger, stopAnswersPlay: stopAnswersPlay);
      native.channel('flutter_vap_view_7');
      VapView.debugViewBuilder = (p, onCreated) {
        WidgetsBinding.instance.addPostFrameCallback((_) => onCreated(7));
        return const SizedBox(key: ValueKey('vap-native'));
      };
      CachedVapWidget.fileResolver = (_) async => clip;
      final handler = _Handler();
      ClipOutcomeSignal.handler = handler;

      await tester.pumpWidget(_host(const CachedVapWidget(url: 'https://t/a.mp4', ownsGiftQueue: true)));
      await _wait(tester);
      expect(native.calls, ['playPath']);

      await tester.pumpWidget(_host(const CachedVapWidget(url: 'https://t/b.mp4', ownsGiftQueue: true)));
      await _wait(tester);

      expect(find.byKey(const ValueKey('vap-native')), findsOneWidget, reason: 'gift b is on screen');
      expect(handler.vapCompleted, 0, reason: 'gift b has not ended');
    });
  }

  testWidgets('the clip that really ends still reports once, after a url change', (tester) async {
    final native = _RouterNative(TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger, stopAnswersPlay: true);
    native.channel('flutter_vap_view_7');
    VapView.debugViewBuilder = (p, onCreated) {
      WidgetsBinding.instance.addPostFrameCallback((_) => onCreated(7));
      return const SizedBox(key: ValueKey('vap-native'));
    };
    CachedVapWidget.fileResolver = (_) async => clip;
    final handler = _Handler();
    ClipOutcomeSignal.handler = handler;

    await tester.pumpWidget(_host(const CachedVapWidget(url: 'https://t/a.mp4', ownsGiftQueue: true)));
    await _wait(tester);
    await tester.pumpWidget(_host(const CachedVapWidget(url: 'https://t/b.mp4', ownsGiftQueue: true)));
    await _wait(tester);
    native.endClip();
    await _wait(tester);

    expect(handler.vapCompleted, 1, reason: 'gift b ended once');
    expect(handler.clips, ['https://t/b.mp4'], reason: 'the end names the clip it is the end of');
    expect(find.byKey(const ValueKey('vap-native')), findsNothing, reason: 'the finished clip is hidden');
  });

  testWidgets('a clip that ends after the widget is gone still reaches the queue (owner decision 11-17: dispose does not move the generation)', (tester) async {
    final native = _RouterNative(TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger, stopAnswersPlay: false);
    native.channel('flutter_vap_view_7');
    VapView.debugViewBuilder = (p, onCreated) {
      WidgetsBinding.instance.addPostFrameCallback((_) => onCreated(7));
      return const SizedBox(key: ValueKey('vap-native'));
    };
    CachedVapWidget.fileResolver = (_) async => clip;
    final handler = _Handler();
    ClipOutcomeSignal.handler = handler;

    await tester.pumpWidget(_host(const CachedVapWidget(url: 'https://t/a.mp4', ownsGiftQueue: true)));
    await _wait(tester);
    await tester.pumpWidget(_host(const SizedBox()));
    native.endClip();
    await _wait(tester);

    expect(handler.vapCompleted, 1);
  });
}

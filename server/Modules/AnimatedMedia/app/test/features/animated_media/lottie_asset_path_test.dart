import 'dart:convert';
import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/animated_asset_renderers.dart';
import 'package:general/src/core/utils/app_lifecycle_signal.dart';
import 'package:general/src/features/animated_media/animation_player_module.dart';
import 'package:general/src/features/animated_media/widgets/lottie_widget.dart';
import 'package:get_it/get_it.dart';
import 'package:lottie/lottie.dart';

const String _lottie = '{"v":"5.7.4","fr":30,"ip":0,"op":30,"w":100,"h":50,"nm":"t","ddd":0,"assets":[],"layers":[{"ddd":0,"ind":1,"ty":4,"nm":"s","sr":1,'
    '"ks":{"o":{"a":0,"k":100},"r":{"a":0,"k":0},"p":{"a":0,"k":[50,25,0]},"a":{"a":0,"k":[0,0,0]},"s":{"a":0,"k":[100,100,100]}},"ao":0,'
    '"shapes":[{"ty":"gr","it":[{"ty":"rc","d":1,"s":{"a":0,"k":[100,50]},"p":{"a":0,"k":[0,0]},"r":{"a":0,"k":0}},{"ty":"fl","c":{"a":0,"k":[1,0,0,1]},'
    '"o":{"a":0,"k":100},"r":1},{"ty":"tr","p":{"a":0,"k":[0,0]},"a":{"a":0,"k":[0,0]},"s":{"a":0,"k":[100,100]},"r":{"a":0,"k":0},"o":{"a":0,"k":100}}]}],'
    '"ip":0,"op":30,"st":0,"bm":0}]}';

class _Bundle extends CachingAssetBundle {
  final List<String> asked = [];

  @override
  Future<ByteData> load(String key) async {
    asked.add(key);
    if (key.contains('missing')) throw FlutterError('no such file');
    final bytes = Uint8List.fromList(utf8.encode(_lottie));
    return ByteData.view(bytes.buffer);
  }
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  setUp(() => AppLifecycleSignal.isForeground.value = true);
  tearDown(() => AppLifecycleSignal.isForeground.value = true);

  Future<void> loaded(WidgetTester tester) async {
    await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 100)));
    await tester.pump();
  }

  Widget host(Widget child, {bool tickers = true}) => MaterialApp(home: TickerMode(enabled: tickers, child: SizedBox(width: 200, height: 100, child: child)));

  testWidgets('a file of the app is read from the bundle and played (no address needed)', (tester) async {
    final bundle = _Bundle();
    await tester.pumpWidget(host(CacheLottieWidget(assetPath: 'lib/x/mico_header.json', bundle: bundle)));
    await loaded(tester);
    expect(bundle.asked, ['lib/x/mico_header.json']);
    expect(find.byType(Lottie), findsOneWidget);
    final state = tester.state<CacheLottieWidgetState>(find.byType(CacheLottieWidget));
    expect(state.controller.isAnimating, isTrue);
    await tester.pumpWidget(const SizedBox());
  });

  testWidgets('out of the ticker mode the animation does not move, and it moves when the ticker is back', (tester) async {
    final bundle = _Bundle();
    final key = GlobalKey<CacheLottieWidgetState>();
    Widget app({required bool tickers}) => host(CacheLottieWidget(key: key, assetPath: 'a.json', bundle: bundle), tickers: tickers);

    await tester.pumpWidget(app(tickers: false));
    await loaded(tester);
    await tester.pump(const Duration(milliseconds: 400));
    expect(key.currentState!.controller.value, 0, reason: 'a page that is not shown holds the picture');

    await tester.pumpWidget(app(tickers: true));
    await tester.pump(const Duration(milliseconds: 100));
    await tester.pump(const Duration(milliseconds: 400));
    expect(key.currentState!.controller.value, greaterThan(0), reason: 'shown again: it moves');
    await tester.pumpWidget(const SizedBox());
  });

  testWidgets('with pauseInBackground the app in the background holds it and the foreground goes on; without it nothing holds it', (tester) async {
    final bundle = _Bundle();
    final held = GlobalKey<CacheLottieWidgetState>();
    await tester.pumpWidget(host(CacheLottieWidget(key: held, assetPath: 'a.json', bundle: bundle, pauseInBackground: true)));
    await loaded(tester);
    expect(held.currentState!.controller.isAnimating, isTrue);
    AppLifecycleSignal.isForeground.value = false;
    await tester.pump();
    expect(held.currentState!.controller.isAnimating, isFalse, reason: 'held in the background');
    AppLifecycleSignal.isForeground.value = true;
    await tester.pump();
    expect(held.currentState!.controller.isAnimating, isTrue, reason: 'back in the foreground');
    await tester.pumpWidget(const SizedBox());

    final free = GlobalKey<CacheLottieWidgetState>();
    await tester.pumpWidget(host(CacheLottieWidget(key: free, assetPath: 'a.json', bundle: bundle)));
    await loaded(tester);
    AppLifecycleSignal.isForeground.value = false;
    await tester.pump();
    expect(free.currentState!.controller.isAnimating, isTrue, reason: 'the default does not touch the animation');
    await tester.pumpWidget(const SizedBox());
  });

  testWidgets('loop false plays once and stops at the end', (tester) async {
    final key = GlobalKey<CacheLottieWidgetState>();
    await tester.pumpWidget(host(CacheLottieWidget(key: key, assetPath: 'a.json', bundle: _Bundle(), loop: false)));
    await loaded(tester);
    await tester.pump(const Duration(seconds: 2));
    expect(key.currentState!.controller.status, AnimationStatus.completed);
    await tester.pumpWidget(const SizedBox());
  });

  testWidgets('a file that cannot be read draws nothing and says so', (tester) async {
    var errors = 0;
    await tester.pumpWidget(host(CacheLottieWidget(assetPath: 'missing.json', bundle: _Bundle(), detectError: () => errors++)));
    await loaded(tester);
    expect(errors, greaterThan(0));
    expect(find.byType(Lottie), findsNothing);
    await tester.pumpWidget(const SizedBox());
  });

  test('the Lottie renderer hands the file of the app (assetPath) and pauseWhenHidden to the widget', () {
    animatedAssetRenderers.clear();
    AnimationPlayerModule().registerDependencies(GetIt.asNewInstance());
    final r = animatedRendererForRequest(const AnimatedAssetRequest(assetPath: 'lib/x/mico_header.json', pauseWhenHidden: true))!;
    expect(r.id, 'animation_player.lottie');
    final w = r.build(_NoContext(), const AnimatedAssetRequest(assetPath: 'lib/x/mico_header.json', pauseWhenHidden: true)) as CacheLottieWidget;
    expect(w.assetPath, 'lib/x/mico_header.json');
    expect(w.url, isNull);
    expect(w.pauseInBackground, isTrue);
    animatedAssetRenderers.clear();
  });
}

class _NoContext extends Fake implements BuildContext {}

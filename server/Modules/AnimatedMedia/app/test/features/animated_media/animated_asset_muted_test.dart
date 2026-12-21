import 'dart:io';
import 'dart:typed_data';

import 'package:alpha_player_plugin/alpha_player_view.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_svga/flutter_svga.dart';
import 'package:flutter_svga/src/proto/svga.pb.dart' as pb;
import 'package:flutter_test/flutter_test.dart';
import 'package:flutter_vap2/flutter_vap.dart';
import 'package:general/src/core/base/animated_asset_renderers.dart';
import 'package:general/src/features/animated_media/animated_kind.dart';
import 'package:general/src/features/animated_media/animation_player_module.dart';
import 'package:general/src/features/animated_media/cache/svga_movie_cache.dart';
import 'package:general/src/features/animated_media/widgets/cache_alpha_widget.dart';
import 'package:general/src/features/animated_media/widgets/cache_svga_widget.dart';
import 'package:general/src/features/animated_media/widgets/cache_vap_widget.dart';
import 'package:general/src/features/animated_media/widgets/cache_video_widget.dart';
import 'package:general/src/features/animated_media/widgets/show_svga.dart';
import 'package:hive/hive.dart';
import 'package:get_it/get_it.dart';

/// A one-second SVGA with no layers: enough for the real player to run, and the
/// player's own `muted` is what decides whether its audio tracks make a sound.
Uint8List _svgaBytes() {
  final movie = pb.MovieEntity()
    ..params = (pb.MovieParams()
      ..viewBoxWidth = 10
      ..viewBoxHeight = 10
      ..fps = 20
      ..frames = 20);
  return Uint8List.fromList(ZLibCodec().encode(movie.writeToBuffer()));
}

const _svgaUrl = 'https://cdn.test/medal.svga';

/// Puts the clip into the in-memory cache under [_svgaUrl]: the widget reads it
/// from there, with no network.
Future<void> _seedSvga(WidgetTester tester) async {
  final bytes = _svgaBytes();
  TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger.setMockMessageHandler('flutter/assets', (message) async {
    return ByteData.sublistView(bytes);
  });
  await tester.runAsync(() => SvgaMovieCache.instance.loadFromAsset(_svgaUrl));
}

Future<void> _settle(WidgetTester tester) async {
  for (var i = 0; i < 20; i++) {
    await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 100)));
    await tester.pump();
    final svga = find.byType(CacheSvgaWidget);
    if (svga.evaluate().isNotEmpty && tester.state<CacheSvgaWidgetState>(svga).debugController != null) break;
    final show = find.byType(ShowSVGA);
    if (show.evaluate().isNotEmpty && tester.state<ShowSVGAState>(show).animationController.videoItem != null) break;
  }
}

Widget _host(Widget child) => Directionality(textDirection: TextDirection.ltr, child: Center(child: child));

/// A channel the test owns, answering like the native VAP view does.
class _VapChannel {
  _VapChannel(this.name) {
    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger.setMockMethodCallHandler(MethodChannel(name), (call) async {
      switch (call.method) {
        case 'playPath':
          calls.add('playPath');
          return {'status': 'complete'};
        case 'setMute':
          calls.add('setMute:${(call.arguments as Map)['muted']}');
        case 'setLoop':
          calls.add('setLoop:${(call.arguments as Map)['loop']}');
        case 'stop':
          calls.add('stop');
      }
      return true;
    });
  }
  final String name;
  final List<String> calls = [];
  VapViewController get controller => VapViewController.forChannel(MethodChannel(name));
  void close() => TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger.setMockMethodCallHandler(MethodChannel(name), null);
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  setUpAll(() => Hive.init(Directory.systemTemp.createTempSync('muted_hive').path));

  setUp(() {
    animatedAssetRenderers.clear();
    AnimationPlayerModule().registerDependencies(GetIt.asNewInstance());
  });
  tearDown(() {
    animatedAssetRenderers.clear();
    SvgaMovieCache.instance.clear();
    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger.setMockMessageHandler('flutter/assets', null);
  });

  Widget build(String kind, AnimatedAssetRequest r) => animatedRendererFor(kind)!.build(_FakeContext(), r);

  group('the base passes muted / soundOnce to every kind that carries sound', () {
    const sound = AnimatedAssetRequest(url: 'https://c/x', muted: true, soundOnce: true);

    test('svga', () {
      final w = build(AnimatedKind.svga, sound) as CacheSvgaWidget;
      expect([w.muted, w.soundOnce], [true, true]);
    });
    test('svga (local file player)', () {
      final w = build(AnimatedKind.svgaPlayer, AnimatedAssetRequest(file: File('a.svga'), muted: true, soundOnce: true)) as ShowSVGA;
      expect([w.muted, w.soundOnce], [true, true]);
    });
    test('vap', () {
      final w = build(AnimatedKind.vap, sound) as CachedVapWidget;
      expect([w.muted, w.soundOnce], [true, true]);
    });
    test('alpha', () {
      final w = build(AnimatedKind.alpha, sound) as CacheAlphaWidget;
      expect([w.muted, w.soundOnce], [true, true]);
    });
    test('mp4', () {
      final w = build(AnimatedKind.mp4, sound) as CacheVideoWidget;
      expect([w.muted, w.soundOnce], [true, true]);
    });
    test('the default stays loud: the entrance and the gifts keep their sound', () {
      const plain = AnimatedAssetRequest(url: 'https://c/x');
      expect((build(AnimatedKind.svga, plain) as CacheSvgaWidget).muted, isFalse);
      expect((build(AnimatedKind.vap, plain) as CachedVapWidget).muted, isFalse);
      expect((build(AnimatedKind.alpha, plain) as CacheAlphaWidget).muted, isFalse);
      expect((build(AnimatedKind.mp4, plain) as CacheVideoWidget).muted, isFalse);
      expect((build(AnimatedKind.svga, plain) as CacheSvgaWidget).soundOnce, isFalse);
      expect(plain.soundOnce, isFalse);
    });
    test('AnimatedAsset.auto carries both flags into the request', () {
      final w = AnimatedAsset.auto(url: 'a', muted: true, soundOnce: true);
      expect([w.request.muted, w.request.soundOnce], [true, true]);
    });
  });

  group('svga: the real controller is told', () {
    testWidgets('muted: true silences the controller of the url player', (tester) async {
      await _seedSvga(tester);
      await tester.pumpWidget(_host(AnimatedAsset.auto(url: _svgaUrl, kind: AnimatedKind.svga, size: 40, muted: true)));
      await _settle(tester);
      final state = tester.state<CacheSvgaWidgetState>(find.byType(CacheSvgaWidget));
      expect(state.debugController, isNotNull);
      expect(state.debugController!.muted, isTrue);
      expect(state.debugController!.isAnimating, isTrue);
      await tester.pumpWidget(const SizedBox());
    });

    testWidgets('by default the controller is not muted', (tester) async {
      await _seedSvga(tester);
      await tester.pumpWidget(_host(AnimatedAsset.auto(url: _svgaUrl, kind: AnimatedKind.svga, size: 40)));
      await _settle(tester);
      final state = tester.state<CacheSvgaWidgetState>(find.byType(CacheSvgaWidget));
      expect(state.debugController!.muted, isFalse);
      await tester.pumpWidget(const SizedBox());
    });

    testWidgets('soundOnce: audible on the first pass, muted after it, still moving', (tester) async {
      await _seedSvga(tester);
      await tester.pumpWidget(_host(AnimatedAsset.auto(url: _svgaUrl, kind: AnimatedKind.svga, size: 40, soundOnce: true)));
      await _settle(tester);
      final state = tester.state<CacheSvgaWidgetState>(find.byType(CacheSvgaWidget));
      final c = state.debugController!;
      expect(c.muted, isFalse, reason: 'first pass has its sound');
      await tester.pump(const Duration(milliseconds: 400));
      expect(c.muted, isFalse, reason: 'still inside the first pass');
      await tester.pump(const Duration(milliseconds: 800));
      await tester.pump(const Duration(milliseconds: 100));
      expect(c.muted, isTrue, reason: 'the first pass ended');
      expect(c.isAnimating, isTrue, reason: 'the picture keeps looping');
      await tester.pumpWidget(const SizedBox());
    });

    testWidgets('muted wins over soundOnce: never audible', (tester) async {
      await _seedSvga(tester);
      await tester.pumpWidget(_host(AnimatedAsset.auto(url: _svgaUrl, kind: AnimatedKind.svga, size: 40, muted: true, soundOnce: true)));
      await _settle(tester);
      final c = tester.state<CacheSvgaWidgetState>(find.byType(CacheSvgaWidget)).debugController!;
      expect(c.muted, isTrue);
      await tester.pump(const Duration(milliseconds: 1500));
      expect(c.muted, isTrue);
      await tester.pumpWidget(const SizedBox());
    });
  });

  group('svga (file player)', () {
    late File file;
    setUp(() {
      file = File('${Directory.systemTemp.createTempSync('muted_svga').path}/m.svga')..writeAsBytesSync(_svgaBytes());
    });

    testWidgets('muted: true silences the controller', (tester) async {
      await tester.pumpWidget(_host(AnimatedAsset.auto(file: file, size: 40, muted: true)));
      await _settle(tester);
      final state = tester.state<ShowSVGAState>(find.byType(ShowSVGA));
      expect(state.animationController.videoItem, isNotNull);
      expect(state.animationController.muted, isTrue);
      await tester.pumpWidget(const SizedBox());
    });

    testWidgets('by default the controller is not muted', (tester) async {
      await tester.pumpWidget(_host(AnimatedAsset.auto(file: file, size: 40)));
      await _settle(tester);
      expect(tester.state<ShowSVGAState>(find.byType(ShowSVGA)).animationController.muted, isFalse);
      await tester.pumpWidget(const SizedBox());
    });

    testWidgets('soundOnce: muted once the first pass has ended, still moving', (tester) async {
      await tester.pumpWidget(_host(AnimatedAsset.auto(file: file, size: 40, soundOnce: true)));
      await _settle(tester);
      final c = tester.state<ShowSVGAState>(find.byType(ShowSVGA)).animationController;
      expect(c.muted, isFalse);
      await tester.pump(const Duration(milliseconds: 20));
      await tester.pump(const Duration(milliseconds: 1200));
      await tester.pump(const Duration(milliseconds: 100));
      expect(c.muted, isTrue);
      expect(c.isAnimating, isTrue);
      await tester.pumpWidget(const SizedBox());
    });
  });

  group('vap: the native view is told', () {
    testWidgets('soundOnce: first pass loud, then mute + loop + play again', (tester) async {
      final ch = _VapChannel('t_vap_once');
      await tester.pumpWidget(_host(const CachedVapWidget(url: '', isLoop: true, soundOnce: true, width: 10, height: 10)));
      final state = tester.state<CachedVapWidgetState>(find.byType(CachedVapWidget));
      state.attachController(ch.controller);
      await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 50)));
      expect(ch.calls, ['playPath', 'setMute:true', 'setLoop:100', 'playPath', 'stop']);
      ch.close();
    });

    testWidgets('the default plays once, with no mute call and no replay', (tester) async {
      final ch = _VapChannel('t_vap_plain');
      await tester.pumpWidget(_host(const CachedVapWidget(url: '', isLoop: true, width: 10, height: 10)));
      final state = tester.state<CachedVapWidgetState>(find.byType(CachedVapWidget));
      state.attachController(ch.controller);
      await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 50)));
      expect(ch.calls.where((c) => c.startsWith('setMute') || c.startsWith('setLoop')), isEmpty);
      expect(ch.calls.where((c) => c == 'playPath'), hasLength(1));
      ch.close();
    });

    testWidgets('muted: true never asks for a first loud pass', (tester) async {
      final ch = _VapChannel('t_vap_muted');
      await tester.pumpWidget(_host(const CachedVapWidget(url: '', isLoop: true, muted: true, soundOnce: true, width: 10, height: 10)));
      final state = tester.state<CachedVapWidgetState>(find.byType(CachedVapWidget));
      state.attachController(ch.controller);
      await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 50)));
      expect(ch.calls.where((c) => c == 'playPath'), hasLength(1));
      expect(ch.calls.where((c) => c.startsWith('setLoop')), isEmpty);
      ch.close();
    });

    test('the platform view asks the native side to start muted', () {
      const view = VapView(muted: true);
      expect(view.muted, isTrue);
      expect(const VapView().muted, isFalse);
    });
  });

  group('alpha: the native view is told', () {
    testWidgets('soundOnce: the first pass is the loud one, the next starts muted and looping', (tester) async {
      await tester.pumpWidget(_host(const CacheAlphaWidget(url: '', isLoop: true, soundOnce: true, width: 10, height: 10)));
      final state = tester.state<State<CacheAlphaWidget>>(find.byType(CacheAlphaWidget)) as dynamic;
      final controller = AlphaPlayerController();
      state.attachController(controller);
      expect(controller.event, isNull, reason: 'attaching starts nothing');
      state.onPassCompleted();
      expect(controller.event, AlphaPlayerEvent.start);
      expect(controller.muted, isTrue);
      expect(controller.isLooping, isTrue);
    });

    testWidgets('the end of a one-shot clip is reported and does not restart it', (tester) async {
      var done = 0;
      await tester.pumpWidget(_host(CacheAlphaWidget(url: '', isLoop: false, soundOnce: true, onPlaybackCompleted: () => done++, width: 10, height: 10)));
      final state = tester.state<State<CacheAlphaWidget>>(find.byType(CacheAlphaWidget)) as dynamic;
      final controller = AlphaPlayerController();
      state.attachController(controller);
      state.onPassCompleted();
      expect(done, 1);
      expect(controller.event, isNull);
    });

    testWidgets('a soundOnce first pass is not the end of the clip', (tester) async {
      var done = 0;
      await tester.pumpWidget(_host(CacheAlphaWidget(url: '', isLoop: true, soundOnce: true, onPlaybackCompleted: () => done++, width: 10, height: 10)));
      final state = tester.state<State<CacheAlphaWidget>>(find.byType(CacheAlphaWidget)) as dynamic;
      state.attachController(AlphaPlayerController());
      state.onPassCompleted();
      expect(done, 0);
    });

    test('the controller carries the mute to the native view', () {
      final c = AlphaPlayerController()..start('f.mp4', muted: true);
      expect(c.muted, isTrue);
      c.setMuted(false);
      expect(c.event, AlphaPlayerEvent.mute);
      expect(c.muted, isFalse);
      expect((AlphaPlayerController()..start('f.mp4')).muted, isFalse);
    });
  });

  group('mp4', () {
    test('the clip starting over is the end of the sound pass', () {
      expect(CacheVideoWidget.startedOver(const Duration(milliseconds: 900), const Duration(milliseconds: 10)), isTrue);
      expect(CacheVideoWidget.startedOver(const Duration(milliseconds: 100), const Duration(milliseconds: 200)), isFalse);
      expect(CacheVideoWidget.startedOver(const Duration(milliseconds: 100), const Duration(milliseconds: 100)), isFalse);
    });

    test('soundOnce only applies to a looping, audible clip', () {
      bool applies({bool soundOnce = true, bool muted = false, bool reels = false, bool loop = true, bool once = false}) =>
          CacheVideoWidget.soundOnceApplies(soundOnce: soundOnce, muted: muted, isReels: reels, loop: loop, playOnce: once);
      expect(applies(), isTrue);
      expect(applies(soundOnce: false), isFalse);
      expect(applies(muted: true), isFalse);
      expect(applies(loop: false), isFalse);
      expect(applies(once: true), isFalse);
      expect(applies(loop: false, reels: true), isTrue);
    });
  });

  group('native sources: the mute is wired on the platform side', () {
    String read(String p) => File(p).readAsStringSync();
    const vap = 'packages/animation_player/flutter_vap2';
    const alpha = 'packages/animation_player/alpha_player_plugin';

    test('vap android reads the creation param and answers setMute', () {
      const dir = '$vap/android/src/main/kotlin/com/nell/flutter_vap';
      expect(read('$dir/NativeVapView.kt'), contains('vapView.setMute(true)'));
      expect(read('$dir/VapCallRouter.kt'), contains('"setMute" ->'));
      expect(read('$vap/lib/vap_view.dart'), contains("'muted'"));
    });

    test('vap android library is a version that has AnimView.setMute (2.0.21+)', () {
      final m = RegExp(r'io\.github\.tencent:vap:(\d+)\.(\d+)\.(\d+)').firstMatch(read('$vap/android/build.gradle'))!;
      final v = [for (var i = 1; i <= 3; i++) int.parse(m.group(i)!)];
      expect(v[0] > 2 || (v[0] == 2 && (v[1] > 0 || v[2] >= 21)), isTrue, reason: 'setMute does not exist before 2.0.21');
    });

    test('vap ios answers setMute', () {
      final m = read('$vap/ios/Classes/NativeVapView.m');
      expect(m, contains('@"setMute"'));
      expect(m, contains('setMute:'));
    });

    test('alpha android drops the ExoPlayer volume to 0 for a muted clip', () {
      expect(read('$alpha/android/src/main/kotlin/com/example/alpha_player_plugin/ExoPlayerImpl.kt'), contains('target.volume = if (muted) 0f else 1f'));
      final v = read('$alpha/android/src/main/kotlin/com/example/alpha_player_plugin/AlphaPlayerView.kt');
      expect(v, contains('"setMute" ->'));
      expect(v, contains('call.argument<Boolean>("muted")'));
    });

    test('pag has no audio path at all (libpag draws pictures only)', () {
      final hits = Directory('packages/animation_player/pag')
          .listSync(recursive: true)
          .whereType<File>()
          .where((f) => RegExp(r'\.(dart|kt|java|mm|m)$').hasMatch(f.path))
          .where((f) => RegExp(r'AudioTrack|MediaPlayer|AVAudio|AVPlayer|ExoPlayer', caseSensitive: false).hasMatch(f.readAsStringSync()));
      expect(hits, isEmpty);
    });
  });
}

class _FakeContext extends Fake implements BuildContext {}

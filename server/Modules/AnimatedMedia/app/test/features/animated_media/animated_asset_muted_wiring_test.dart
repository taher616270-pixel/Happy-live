import 'dart:async';
import 'dart:io';

import 'package:alpha_player_plugin/alpha_player_view.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:flutter_vap2/flutter_vap.dart';
import 'package:general/src/core/base/animated_asset_renderers.dart';
import 'package:general/src/core/widgets/image_view_widget.dart';
import 'package:general/src/components/utd_stream/reversible_auto_scroll_list_widget.dart';
import 'package:general/src/features/animated_media/animation_player_module.dart';
import 'package:general/src/features/animated_media/clip_outcome_signal.dart';
import 'package:general/src/features/animated_media/widgets/cache_alpha_widget.dart';
import 'package:general/src/features/animated_media/widgets/cache_vap_widget.dart';
import 'package:general/src/features/animated_media/widgets/cache_video_widget.dart';
import 'package:get_it/get_it.dart';
import 'package:hive/hive.dart';
import 'package:video_player/video_player.dart';
import 'package:video_player_platform_interface/video_player_platform_interface.dart';

/// What the real platform views are told, caught at the two seams the plugins
/// expose: the creation params / created callback, and the method channels.
class _Native {
  _Native(this.messenger);
  final TestDefaultBinaryMessenger messenger;
  final List<String> calls = [];
  final List<Map<dynamic, dynamic>> args = [];
  Completer<void>? holdPlayPath;

  void channel(String name) {
    messenger.setMockMethodCallHandler(MethodChannel(name), (call) async {
      calls.add(call.method);
      args.add(call.arguments is Map ? call.arguments as Map : {});
      if (call.method == 'playPath') {
        await holdPlayPath?.future;
        return {'status': 'complete'};
      }
      return true;
    });
  }
}

late File _clip;

Widget _host(Widget child) => Directionality(textDirection: TextDirection.ltr, child: Center(child: child));

Future<void> _wait(WidgetTester tester) async {
  for (var i = 0; i < 4; i++) {
    await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 60)));
    await tester.pump();
  }
}

/// Answers the video platform and lets the test move the playback position.
class _VideoPlatform extends VideoPlayerPlatform {
  final List<double> volumes = [];
  Duration position = Duration.zero;
  int created = 0;
  int disposed = 0;
  int played = 0;

  @override
  Future<void> init() async {}
  @override
  Future<int?> create(DataSource dataSource) async {
    created++;
    return 1;
  }
  @override
  Future<int?> createWithOptions(VideoCreationOptions options) async {
    created++;
    return 1;
  }
  @override
  Stream<VideoEvent> videoEventsFor(int playerId) =>
      Stream.value(VideoEvent(eventType: VideoEventType.initialized, duration: const Duration(seconds: 1), size: const Size(10, 10)));
  @override
  Future<void> setLooping(int playerId, bool looping) async {}
  @override
  Future<void> setVolume(int playerId, double volume) async => volumes.add(volume);
  @override
  Future<Duration> getPosition(int playerId) async => position;
  @override
  Future<void> seekTo(int playerId, Duration position) async {}
  @override
  Future<void> setPlaybackSpeed(int playerId, double speed) async {}
  @override
  Future<void> play(int playerId) async => played++;
  @override
  Future<void> pause(int playerId) async {}
  @override
  Future<void> dispose(int playerId) async => disposed++;
  @override
  Widget buildView(int playerId) => const SizedBox();
}

class _Handler implements ClipOutcomeHandler {
  int vapCompleted = 0;
  int videoEnded = 0;
  @override
  void onVapCompleted({String? clip}) => vapCompleted++;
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
  void onVideoEnded() => videoEnded++;
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  late _Native native;

  setUpAll(() {
    Hive.init(Directory.systemTemp.createTempSync('muted_wire_hive').path);
    _clip = File('${Directory.systemTemp.createTempSync('muted_wire').path}/c.bin')..writeAsBytesSync([1, 2, 3]);
  });
  setUp(() {
    animatedAssetRenderers.clear();
    AnimationPlayerModule().registerDependencies(GetIt.asNewInstance());
    native = _Native(TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger);
    CachedVapWidget.fileResolver = (_) async => _clip;
    CacheAlphaWidget.fileResolver = (_) async => _clip;
    CacheVideoWidget.fileResolver = (_) async => _clip;
  });
  tearDown(() {
    animatedAssetRenderers.clear();
    VapView.debugViewBuilder = null;
    AlphaPlayerView.debugViewBuilder = null;
    CachedVapWidget.fileResolver = null;
    CacheAlphaWidget.fileResolver = null;
    CacheVideoWidget.fileResolver = null;
    ClipOutcomeSignal.handler = null;
  });

  group('vap: the platform view gets the mute', () {
    late List<Map<String, dynamic>> params;
    setUp(() {
      params = [];
      native.channel('flutter_vap_view_7');
      VapView.debugViewBuilder = (p, onCreated) {
        params.add(p);
        WidgetsBinding.instance.addPostFrameCallback((_) => onCreated(7));
        return const SizedBox();
      };
    });

    testWidgets('muted: true reaches the creation params', (tester) async {
      await tester.pumpWidget(_host(const CachedVapWidget(url: 'https://t/a.mp4', isLoop: true, muted: true)));
      await _wait(tester);
      expect(params.single['muted'], isTrue);
      expect(native.calls, contains('playPath'));
    });

    testWidgets('by default nothing asks for silence', (tester) async {
      await tester.pumpWidget(_host(const CachedVapWidget(url: 'https://t/a.mp4', isLoop: true)));
      await _wait(tester);
      expect(params.single.containsKey('muted'), isFalse);
      expect(native.calls, isNot(contains('setMute')));
    });

    testWidgets('soundOnce: created loud and one-shot, then muted + looping', (tester) async {
      await tester.pumpWidget(_host(const CachedVapWidget(url: 'https://t/a.mp4', isLoop: true, soundOnce: true)));
      await _wait(tester);
      expect(params.single.containsKey('muted'), isFalse);
      expect(params.single['playLoop'], 0);
      final i = native.calls.indexOf('setMute');
      expect(i, greaterThan(0));
      expect(native.args[i]['muted'], isTrue);
      expect(native.args[native.calls.indexOf('setLoop')]['loop'], 100);
      expect(native.calls.where((c) => c == 'playPath'), hasLength(2));
    });

    testWidgets('a clip that ends after the widget went away still reaches the gift queue', (tester) async {
      final handler = _Handler();
      ClipOutcomeSignal.handler = handler;
      var completed = 0;
      native.holdPlayPath = Completer<void>();
      await tester.pumpWidget(_host(CachedVapWidget(url: 'https://t/a.mp4', ownsGiftQueue: true, onPlaybackCompleted: () => completed++)));
      await _wait(tester);
      await tester.pumpWidget(const SizedBox());
      native.holdPlayPath!.complete();
      await _wait(tester);
      expect(completed, 1);
      expect(handler.vapCompleted, 1);
    });
  });

  group('alpha: the start call carries the mute', () {
    setUp(() {
      native.channel('alpha_player_plugin_5');
      AlphaPlayerView.debugViewBuilder = (onCreated) {
        WidgetsBinding.instance.addPostFrameCallback((_) => onCreated(5));
        return const SizedBox();
      };
    });

    Future<void> playEnd(WidgetTester tester) async {
      await tester.binding.defaultBinaryMessenger.handlePlatformMessage(
        'alpha_player_plugin_5',
        const StandardMethodCodec().encodeMethodCall(const MethodCall('playEnd', {'filePath': 'f'})),
        (_) {},
      );
      await tester.pump();
    }

    testWidgets('muted: true is sent on start', (tester) async {
      await tester.pumpWidget(_host(const CacheAlphaWidget(url: 'https://t/a.mp4', isLoop: true, muted: true, width: 10, height: 10)));
      await _wait(tester);
      final i = native.calls.indexOf('start');
      expect(i, greaterThanOrEqualTo(0));
      expect(native.args[i]['muted'], isTrue);
    });

    testWidgets('by default start is not muted', (tester) async {
      await tester.pumpWidget(_host(const CacheAlphaWidget(url: 'https://t/a.mp4', isLoop: true, width: 10, height: 10)));
      await _wait(tester);
      expect(native.args[native.calls.indexOf('start')]['muted'], isFalse);
      expect(native.calls.where((c) => c == 'start'), hasLength(1), reason: 'first play starts once');
    });

    testWidgets('soundOnce: a loud one-shot first, then the same clip muted and looping', (tester) async {
      await tester.pumpWidget(_host(const CacheAlphaWidget(url: 'https://t/a.mp4', isLoop: true, soundOnce: true, width: 10, height: 10)));
      await _wait(tester);
      final first = native.calls.indexOf('start');
      expect(native.args[first]['muted'], isFalse);
      expect(native.args[first]['isLooping'], isFalse);
      await playEnd(tester);
      final second = native.calls.lastIndexOf('start');
      expect(second, greaterThan(first));
      expect(native.args[second]['muted'], isTrue);
      expect(native.args[second]['isLooping'], isTrue);
    });
  });

  group('mp4: soundOnce silences the player when the clip starts over', () {
    late _VideoPlatform platform;
    setUp(() {
      platform = _VideoPlatform();
      VideoPlayerPlatform.instance = platform;
    });

    Future<void> mount(WidgetTester tester, {bool soundOnce = false, bool muted = false}) async {
      await tester.pumpWidget(_host(CacheVideoWidget(videoUrl: 'https://t/a.mp4', loop: true, soundOnce: soundOnce, muted: muted, width: 10, height: 10)));
      await _wait(tester);
    }

    testWidgets('audible through the first pass, volume 0 after the wrap', (tester) async {
      await mount(tester, soundOnce: true);
      platform.position = const Duration(milliseconds: 900);
      await tester.pump(const Duration(milliseconds: 600));
      await tester.pump();
      expect(platform.volumes, isNot(contains(0.0)));
      platform.position = const Duration(milliseconds: 20);
      await tester.pump(const Duration(milliseconds: 600));
      await tester.pump();
      expect(platform.volumes, contains(0.0));
      await tester.pumpWidget(const SizedBox());
    });

    testWidgets('without soundOnce the wrap leaves the volume alone', (tester) async {
      await mount(tester);
      platform.position = const Duration(milliseconds: 900);
      await tester.pump(const Duration(milliseconds: 600));
      await tester.pump();
      platform.position = const Duration(milliseconds: 20);
      await tester.pump(const Duration(milliseconds: 600));
      await tester.pump();
      expect(platform.volumes, isNot(contains(0.0)));
      await tester.pumpWidget(const SizedBox());
    });

    testWidgets('a gift clip (play once, owns the queue) first play: one player, one play, nothing disposed in the first seconds', (tester) async {
      final handler = _Handler();
      ClipOutcomeSignal.handler = handler;
      await tester.pumpWidget(_host(const CacheVideoWidget(videoUrl: 'https://t/gift.mp4', playOnce: true, ownsGiftQueue: true, width: 10, height: 10)));
      await _wait(tester);
      for (var i = 0; i < 6; i++) {
        platform.position = Duration(milliseconds: 100 + i * 100);
        await tester.pump(const Duration(milliseconds: 500));
      }
      expect(platform.created, 1);
      expect(platform.played, 1);
      expect(platform.disposed, 0);
      expect(handler.videoEnded, 0);
      expect(platform.volumes, isNot(contains(0.0)), reason: 'a gift keeps its sound');
      await tester.pumpWidget(const SizedBox());
    });

    testWidgets('muted: true is silent from the start', (tester) async {
      await mount(tester, muted: true);
      expect(platform.volumes, contains(0.0));
      await tester.pumpWidget(const SizedBox());
    });
  });

  group('a picture never makes a sound', () {
    testWidgets('ImageViewWidget: an svga url becomes a muted request', (tester) async {
      AnimatedAssetRequest? seen;
      animatedAssetRenderers.clear();
      animatedAssetRenderers.register(AnimatedAssetRenderer(
        id: 'probe.svga',
        kind: 'svga',
        extensions: const {'svga'},
        build: (context, r) {
          seen = r;
          return const SizedBox();
        },
      ));
      await tester.pumpWidget(_host(const ImageViewWidget(url: 'https://c/medal.svga', width: 20, height: 20)));
      await tester.pump();
      expect(seen, isNotNull);
      expect(seen!.muted, isTrue);
    });

    testWidgets('the medal strip of the card draws its items muted', (tester) async {
      final seen = <AnimatedAssetRequest>[];
      animatedAssetRenderers.clear();
      animatedAssetRenderers.register(AnimatedAssetRenderer(
        id: 'probe.svga',
        kind: 'svga',
        extensions: const {'svga'},
        matches: (r) => true,
        build: (context, r) {
          seen.add(r);
          return const SizedBox();
        },
      ));
      await tester.pumpWidget(ScreenUtilInit(
        designSize: const Size(360, 690),
        builder: (_, __) => _host(const SizedBox(
          width: 200,
          height: 50,
          child: ReversibleAutoScrollListWidget(items: ['https://c/a.svga', 'https://c/b.svga']),
        )),
      ));
      await tester.pump();
      expect(seen, isNotEmpty);
      expect(seen.every((r) => r.muted), isTrue);
    });
  });
}

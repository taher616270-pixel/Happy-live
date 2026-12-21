import 'dart:async';
import 'dart:io';

import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/features/animated_media/widgets/cache_video_widget.dart';
import 'package:video_player/video_player.dart';
import 'package:video_player_platform_interface/video_player_platform_interface.dart';

/// A platform that plays nothing and writes down what the controller asked of it.
class _RecordingPlatform extends VideoPlayerPlatform {
  final List<bool> looping = [];
  final List<double> volumes = [];

  @override
  Future<void> init() async {}

  @override
  Future<int?> create(DataSource dataSource) async => 1;

  @override
  Future<int?> createWithOptions(VideoCreationOptions options) async => 1;

  @override
  Stream<VideoEvent> videoEventsFor(int playerId) => Stream.value(VideoEvent(
        eventType: VideoEventType.initialized,
        duration: const Duration(seconds: 1),
        size: const Size(10, 10),
      ));

  @override
  Future<void> setLooping(int playerId, bool looping) async => this.looping.add(looping);

  @override
  Future<void> setVolume(int playerId, double volume) async => volumes.add(volume);

  @override
  Future<void> seekTo(int playerId, Duration position) async {}

  @override
  Future<void> play(int playerId) async {}

  @override
  Future<void> pause(int playerId) async {}

  @override
  Future<void> dispose(int playerId) async {}

  @override
  Widget buildView(int playerId) => const SizedBox();
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  late _RecordingPlatform platform;
  late VideoPlayerController controller;

  setUp(() async {
    platform = _RecordingPlatform();
    VideoPlayerPlatform.instance = platform;
    controller = VideoPlayerController.file(File('x.mp4'));
    await controller.initialize();
    platform.looping.clear();
    platform.volumes.clear();
  });
  tearDown(() => controller.dispose());

  Future<void> apply({bool isReels = false, bool loop = false, bool playOnce = false, bool muted = false}) async {
    CacheVideoWidget.applyPlaybackSettings(controller, isReels: isReels, loop: loop, playOnce: playOnce, muted: muted);
    await Future<void>.delayed(Duration.zero);
  }

  test('loop: true sets the controller to loop', () async {
    await apply(loop: true);
    expect(platform.looping, contains(true));
  });

  test('loop: false leaves the controller alone', () async {
    await apply(loop: false);
    expect(platform.looping, isNot(contains(true)));
  });

  test('a clip that plays once never loops, even when loop is true', () async {
    await apply(loop: true, playOnce: true);
    expect(platform.looping, isNot(contains(true)));
  });

  test('a reel always loops', () async {
    await apply(isReels: true);
    expect(platform.looping, contains(true));
  });

  test('muted sets the volume to zero', () async {
    await apply(muted: true);
    expect(platform.volumes, contains(0.0));
  });
}

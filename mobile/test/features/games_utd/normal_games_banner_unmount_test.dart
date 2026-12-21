import 'dart:async';
import 'dart:io';
import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_svga/flutter_svga.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/games_utd/banner/normal_games_banner.dart';
import 'package:hive/hive.dart';

/// The win banner is taken off the screen while it is still loading: nothing it was waiting for may touch the
/// disposed controller or the next banner of the queue. Each wait is held here and released after the banner is gone.
void main() {
  late Uint8List svga;
  late int dismissed;
  late List<String> asked;
  late List<String> printed;
  late Directory dir;

  setUpAll(() {
    svga = File('lib/src/features/games_utd/assets/images/banner_game_win_screen.svga').readAsBytesSync();
    dir = Directory.systemTemp.createTempSync('games_banner_unmount');
    Hive.init(dir.path);
  });

  setUp(() {
    dismissed = 0;
    asked = [];
    printed = [];
    Places.register('strip.queue', PlaceEntry(id: 'gift', feature: 'gift', data: {'dismiss': () => dismissed++}));
  });

  tearDown(() {
    NormalGamesBanner.animationLoader = null;
    NormalGamesBanner.pictureLoader = null;
    Places.clear();
  });

  /// A picture file that is not there: reading it fails, and the banner names it in its log.
  String missing(String name) => '${dir.path}/$name.png';

  Future<MovieEntity> movie(WidgetTester tester) async =>
      (await tester.runAsync(() => SVGAParser.shared.decodeFromBuffer(svga)))!;

  /// The waits of the banner that the test releases: [animation] for the animation, [pictures] for each picture path.
  void hold({required Future<MovieEntity?> animation, Map<String, Completer<String>> pictures = const {}}) {
    NormalGamesBanner.animationLoader = (_) => animation;
    NormalGamesBanner.pictureLoader = (path) {
      asked.add(path);
      return pictures[path]!.future;
    };
  }

  Future<void> show(WidgetTester tester, {String gameImage = '', String userImage = ''}) => tester.pumpWidget(ScreenUtilInit(
        designSize: const Size(375, 812),
        builder: (_, __) => MaterialApp(
          home: NormalGamesBanner(
            userImage: userImage,
            username: 'u',
            coins: '5',
            gameImage: gameImage,
            speed: 'normal',
          ),
        ),
      ));

  Future<void> takeOff(WidgetTester tester) => tester.pumpWidget(const SizedBox());

  /// Lets a real file read finish and the banner go on.
  Future<void> settle(WidgetTester tester) async {
    for (var i = 0; i < 3; i++) {
      await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 50)));
      await tester.pump();
    }
  }

  /// Runs [body] with the banner's log kept in [printed].
  Future<void> logged(Future<void> Function() body) async {
    final old = debugPrint;
    debugPrint = (String? m, {int? wrapWidth}) => printed.add(m ?? '');
    try {
      await body();
    } finally {
      debugPrint = old;
    }
  }

  group('a banner that stays up', () {
    testWidgets('plays and hands the queue on once when it ends', (tester) async {
      final m = await movie(tester);
      hold(animation: Future.value(m));
      await show(tester);
      await tester.pump();
      await tester.pump(const Duration(seconds: 30));
      expect(tester.takeException(), isNull);
      expect(dismissed, 1);
      await takeOff(tester);
    });

    testWidgets('with no animation, hands the queue on at once', (tester) async {
      hold(animation: Future.value(null));
      await show(tester);
      await tester.pump();
      expect(dismissed, 1);
      await takeOff(tester);
    });
  });

  group('taken off while', () {
    testWidgets('the animation loads: the animation that comes after is not put on the disposed controller', (tester) async {
      final animation = Completer<MovieEntity?>();
      hold(animation: animation.future);
      await show(tester);
      await takeOff(tester);
      animation.complete(await movie(tester));
      await tester.pump();
      await tester.pump(const Duration(seconds: 30));
      expect(tester.takeException(), isNull);
      expect(dismissed, 0);
    });

    testWidgets('the animation loads and none comes: the next banner of the queue is not dismissed', (tester) async {
      final animation = Completer<MovieEntity?>();
      hold(animation: animation.future);
      await show(tester);
      await takeOff(tester);
      animation.complete(null);
      await tester.pump();
      expect(tester.takeException(), isNull);
      expect(dismissed, 0);
    });

    testWidgets('the game picture loads: the user picture is not asked for', (tester) async {
      final game = Completer<String>(), user = Completer<String>();
      hold(animation: Future.value(await movie(tester)), pictures: {'g': game, 'u': user});
      await show(tester, gameImage: 'g', userImage: 'u');
      await tester.pump();
      expect(asked, ['g']);
      await takeOff(tester);
      game.complete(missing('game'));
      await tester.pump();
      expect(asked, ['g']);
      expect(tester.takeException(), isNull);
      expect(dismissed, 0);
    });

    testWidgets('the user picture loads: the game picture is not read', (tester) async {
      final game = Completer<String>(), user = Completer<String>();
      hold(animation: Future.value(await movie(tester)), pictures: {'g': game, 'u': user});
      await logged(() async {
        await show(tester, gameImage: 'g', userImage: 'u');
        await tester.pump();
        game.complete(missing('game'));
        await tester.pump();
        expect(asked, ['g', 'u']);
        await takeOff(tester);
        user.complete(missing('user'));
        await settle(tester);
      });
      expect(printed.where((l) => l.contains('game image')), isEmpty);
      expect(tester.takeException(), isNull);
      expect(dismissed, 0);
    });

    testWidgets('the game picture is read: the user picture is not read', (tester) async {
      final game = Completer<String>(), user = Completer<String>();
      hold(animation: Future.value(await movie(tester)), pictures: {'g': game, 'u': user});
      await logged(() async {
        await show(tester, gameImage: 'g', userImage: 'u');
        await tester.pump();
        game.complete(missing('game'));
        await tester.pump();
        user.complete(missing('user'));
        await tester.pump();
        await takeOff(tester);
        await settle(tester);
      });
      expect(printed.where((l) => l.contains('cached game image')), hasLength(1), reason: 'the read that was under way');
      expect(printed.where((l) => l.contains('user image')), isEmpty);
      expect(tester.takeException(), isNull);
      expect(dismissed, 0);
    });

    testWidgets('the user picture is read: the texts and the animation do not start on the gone banner', (tester) async {
      final user = Completer<String>();
      hold(animation: Future.value(await movie(tester)), pictures: {'u': user});
      await logged(() async {
        await show(tester, userImage: 'u');
        await tester.pump();
        user.complete(missing('user'));
        await tester.pump();
        await takeOff(tester);
        await settle(tester);
        await tester.pump(const Duration(seconds: 30));
      });
      expect(printed.where((l) => l.contains('cached user image')), hasLength(1), reason: 'the read that was under way');
      expect(tester.takeException(), isNull);
      expect(dismissed, 0);
    });
  });
}

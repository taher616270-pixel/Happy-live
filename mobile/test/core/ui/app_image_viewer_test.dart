import 'dart:io';
import 'dart:typed_data';
import 'dart:ui' as ui;

import 'package:flutter/material.dart';
import 'package:hive/hive.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/cache/image_cache_manager.dart';
import 'package:general/src/core/index.dart' show EndPoints;
import 'package:general/src/core/ui/app_image_viewer.dart';

Widget _host() => ScreenUtilInit(
  designSize: const Size(375, 812),
  builder:
      (_, __) => MaterialApp(
        home: Builder(
          builder:
              (context) => Scaffold(
                body: Center(
                  child: TextButton(
                    onPressed: () => AppImageViewer.show(context, url: ''),
                    child: const Text('open'),
                  ),
                ),
              ),
        ),
      ),
);

Widget _hostWithViewer({List<String>? urls, int index = 0}) => ScreenUtilInit(
  designSize: const Size(375, 812),
  builder:
      (_, __) => MaterialApp(
        home: Builder(
          builder:
              (context) => Scaffold(
                body: Center(
                  child: TextButton(
                    onPressed:
                        () => AppImageViewer.show(
                          context,
                          url:
                              urls == null ? 'http://localhost/none.png' : null,
                          urls: urls,
                          initialIndex: index,
                        ),
                    child: const Text('open'),
                  ),
                ),
              ),
        ),
      ),
);

/// Puts the cached file's decoded picture into Flutter's image cache (real I/O, so outside the fake clock), where the viewer's
/// `FileImage` finds it at once and takes its size.
Future<void> _seed(WidgetTester t, File file) async {
  await t.runAsync(() async {
    final codec = await ui.instantiateImageCodec(file.readAsBytesSync());
    final frame = await codec.getNextFrame();
    PaintingBinding.instance.imageCache.putIfAbsent(
      FileImage(file),
      () => OneFrameImageStreamCompleter(
        Future.value(ImageInfo(image: frame.image)),
      ),
    );
  });
}

Future<void> _open(WidgetTester t, {List<String>? urls, int index = 0}) async {
  await t.pumpWidget(_hostWithViewer(urls: urls, index: index));
  await t.tap(find.text('open'));
  await t.pump();
  await t.pump(const Duration(milliseconds: 400));
  expect(find.byType(AppImageViewer), findsOneWidget);
}

void main() {
  late Directory tmp;
  setUpAll(() async {
    tmp = await Directory.systemTemp.createTemp('appgo_image_viewer_test');
    Hive.init(tmp.path);
  });
  tearDownAll(() async {
    await Hive.close();
    try {
      tmp.deleteSync(recursive: true);
    } on FileSystemException {
      // Windows may still hold the box file for a moment.
    }
  });

  testWidgets('an empty url opens nothing', (t) async {
    await t.pumpWidget(_host());
    await t.tap(find.text('open'));
    await t.pump(const Duration(milliseconds: 400));
    expect(find.byType(AppImageViewer), findsNothing);
  });

  testWidgets('a tap on the empty area closes it', (t) async {
    await _open(t);
    await t.tapAt(const Offset(5, 5));
    await t.pump();
    await t.pump(const Duration(milliseconds: 400));
    expect(find.byType(AppImageViewer), findsNothing);
  });

  testWidgets('it draws no close button and no bar', (t) async {
    await _open(t);
    expect(find.byType(IconButton), findsNothing);
    expect(find.byType(AppBar), findsNothing);
    expect(find.byKey(const ValueKey('app_image_viewer_dots')), findsNothing);
  });

  testWidgets(
    'a set shows dots, opens at the tapped one and still closes by a tap outside',
    (t) async {
      final urls = [
        'http://localhost/a.png',
        'http://localhost/b.png',
        'http://localhost/c.png',
      ];
      await _open(t, urls: urls, index: 1);
      final dots = find.descendant(
        of: find.byKey(const ValueKey('app_image_viewer_dots')),
        matching: find.byType(Container),
      );
      expect(dots, findsNWidgets(3));
      Color? colorOf(int i) =>
          ((t.widget<Container>(dots.at(i))).decoration as BoxDecoration).color;
      expect(colorOf(1)!.a, 1);
      expect(colorOf(0)!.a, lessThan(1));
      await t.fling(find.byType(PageView), const Offset(-700, 0), 2000);
      await t.pump(const Duration(milliseconds: 600));
      expect(colorOf(2)!.a, 1);
      await t.pump(const Duration(seconds: 2));
      await t.tapAt(const Offset(5, 5));
      await t.pump();
      await t.pump(const Duration(milliseconds: 400));
      expect(find.byType(AppImageViewer), findsNothing);
    },
  );

  testWidgets('a fast swipe down closes it when not zoomed', (t) async {
    await _open(t);
    await t.fling(
      find.byType(InteractiveViewer).first,
      const Offset(0, 300),
      2000,
    );
    await t.pump();
    await t.pump(const Duration(milliseconds: 400));
    expect(find.byType(AppImageViewer), findsNothing);
  });

  group('a wide 16:9 cover (black bands above and below it)', () {
    // The picture goes the normal way: a real file in the picture cache, which the viewer's image widget finds before any download.
    late File cached;
    tearDown(() => PaintingBinding.instance.imageCache.clear());
    setUp(() async {
      EndPoints.androidPath = tmp.path;
      EndPoints.iosPath = tmp.path;
      final png = (await _widePng())!;
      final cache = AssetCacheManager();
      final file =
          cached = File(
            '${cache.getCachePath()}/${cache.extractRelativePath(EndPoints.getImage('wide.png'))}',
          );
      file.parent.createSync(recursive: true);
      file.writeAsBytesSync(png);
    });

    // Test screen 800x600: the box is 800x480 at y 60..540; a 16:9 picture fits it as 800x450 at y 75..525.
    testWidgets('a tap on the black band above the picture closes it', (
      t,
    ) async {
      await _seed(t, cached);
      await _open(t, urls: ['wide.png']);
      await t.pump();
      await t.tapAt(const Offset(400, 68));
      await t.pump();
      await t.pump(const Duration(milliseconds: 400));
      expect(find.byType(AppImageViewer), findsNothing);
    });

    testWidgets('a tap on the black band below the picture closes it', (
      t,
    ) async {
      await _seed(t, cached);
      await _open(t, urls: ['wide.png']);
      await t.pump();
      await t.tapAt(const Offset(400, 532));
      await t.pump();
      await t.pump(const Duration(milliseconds: 400));
      expect(find.byType(AppImageViewer), findsNothing);
    });

    testWidgets('a tap on the picture itself does not close it', (t) async {
      await _seed(t, cached);
      await _open(t, urls: ['wide.png']);
      await t.pump();
      await t.tapAt(const Offset(400, 300));
      await t.pump();
      await t.pump(const Duration(milliseconds: 400));
      expect(find.byType(AppImageViewer), findsOneWidget);
      await t.tapAt(const Offset(400, 80)); // just inside its top edge
      await t.pump();
      await t.pump(const Duration(milliseconds: 400));
      expect(find.byType(AppImageViewer), findsOneWidget);
    });
  });
  testWidgets(
    'while the picture loads there is nothing to protect: a tap on the middle closes',
    (t) async {
      await _open(t, urls: ['not_cached_yet.png']);
      await t.tapAt(const Offset(400, 300));
      await t.pump();
      await t.pump(const Duration(milliseconds: 400));
      expect(find.byType(AppImageViewer), findsNothing);
    },
  );

  group(
    'an svg has no decodable size, its whole box counts as the picture',
    () {
      testWidgets('a tap on it does not close', (t) async {
        await _open(t, urls: ['logo.svg']);
        await t.tapAt(const Offset(400, 300));
        await t.pump();
        await t.pump(const Duration(milliseconds: 400));
        expect(find.byType(AppImageViewer), findsOneWidget);
      });

      testWidgets('a tap above its box closes', (t) async {
        await _open(t, urls: ['logo.svg']);
        await t.tapAt(const Offset(400, 20));
        await t.pump();
        await t.pump(const Duration(milliseconds: 400));
        expect(find.byType(AppImageViewer), findsNothing);
      });
    },
  );

  testWidgets(
    'empty urls before the tapped picture do not move the picture that opens',
    (t) async {
      await t.pumpWidget(
        ScreenUtilInit(
          designSize: const Size(375, 812),
          builder:
              (_, __) => MaterialApp(
                home: Builder(
                  builder:
                      (context) => TextButton(
                        onPressed:
                            () => AppImageViewer.show(
                              context,
                              urls: ['', 'a.png', '', 'b.png', 'c.png'],
                              initialIndex: 3,
                            ),
                        child: const Text('open'),
                      ),
                ),
              ),
        ),
      );
      await t.tap(find.text('open'));
      await t.pump();
      await t.pump(const Duration(milliseconds: 400));
      final viewer = t.widget<AppImageViewer>(find.byType(AppImageViewer));
      expect(viewer.urls, ['a.png', 'b.png', 'c.png']);
      expect(viewer.urls[viewer.initialIndex], 'b.png');
    },
  );
}

/// A 160x90 (16:9) picture, so the viewer has real dimensions to fit.
Future<Uint8List?> _widePng() async {
  final recorder = ui.PictureRecorder();
  Canvas(recorder).drawRect(
    const Rect.fromLTWH(0, 0, 160, 90),
    Paint()..color = const Color(0xFFCC3366),
  );
  final image = await recorder.endRecording().toImage(160, 90);
  final data = await image.toByteData(format: ui.ImageByteFormat.png);
  return data?.buffer.asUint8List();
}

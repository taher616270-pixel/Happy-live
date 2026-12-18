import 'dart:io';

import 'package:dio/dio.dart';

import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/image_draw_probe.dart';
import 'package:general/src/core/cache/image_cache_manager.dart';
import 'package:general/src/core/constants/end_points.dart';
import 'package:general/src/core/services/dependency_injection_service.dart';
import 'package:general/src/core/widgets/cache/cache_image_widget.dart';
import 'package:hive/hive.dart';

/// The shared image widget tells the join timeline whether a picture came off the disk: a picture already on the phone
/// is a `disk` one, whether the widget found it on its first build or after its url changed.
void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  late Directory root;
  final seen = <bool>[];

  final storageBefore = EndPoints.storageURL;
  HttpServer? server;
  var served = 0;

  setUpAll(() async {
    // The test binding answers every http request with a 400; the loopback server below needs the real client.
    HttpOverrides.global = null;
    Hive.init(Directory.systemTemp.createTempSync('probe_hive').path);
    di.registerSingleton<Dio>(Dio(), instanceName: 'downloadDio');
    // The cache's index box opens in the real zone: opened first from a widget test it never completes.
    await AssetCacheManager().ensureInitialized();
  });

  tearDownAll(() async {
    await di.reset();
  });

  setUp(() {
    root = Directory.systemTemp.createTempSync('probe_cache');
    EndPoints.androidPath = root.path;
    EndPoints.iosPath = root.path;
    seen.clear();
    ImageDrawProbe.listener = ({required bool fromNetwork}) => seen.add(fromNetwork);
  });
  tearDown(() async {
    ImageDrawProbe.listener = null;
    EndPoints.setStorageBaseUrl(storageBefore.isEmpty ? 'https://cdn.example/' : storageBefore);
    await server?.close(force: true);
    server = null;
    root.deleteSync(recursive: true);
  });

  String put(String name) {
    final dir = AssetCacheManager().getCachePath();
    File('$dir/$name')
      ..createSync(recursive: true)
      ..writeAsBytesSync(List.filled(16, 1));
    return '${EndPoints.storageURL}$name';
  }

  Future<void> pump(WidgetTester t, String url) async {
    t.view.physicalSize = const Size(390 * 3, 844 * 3);
    t.view.devicePixelRatio = 3.0;
    addTearDown(t.view.reset);
    await t.pumpWidget(ScreenUtilInit(
      designSize: const Size(390, 844),
      builder: (_, __) => MaterialApp(
        home: Scaffold(body: CacheImageWidget(url: url, width: 40, height: 40)),
      ),
    ));
    await t.pump();
  }

  testWidgets('a picture already on the disk reports a disk draw on the first build', (t) async {
    await pump(t, put('probe/a.png'));
    expect(seen, [false]);
  });

  testWidgets('a picture already on the disk reports a disk draw when the url changes', (t) async {
    final a = put('probe/a.png');
    final b = put('probe/b.png');
    await pump(t, a);
    seen.clear();
    await pump(t, b);
    await t.pump(const Duration(milliseconds: 50));
    expect(seen, [false]);
  });

  testWidgets('a picture that is not on the disk is downloaded and reports a network draw, once', (t) async {
    served = 0;
    // Bound and listened to in the real zone: a listener made inside the widget test's fake zone only runs when a frame is pumped.
    await t.runAsync(() async {
      final bound = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
      server = bound;
      bound.listen((req) async {
        served++;
        req.response.headers.contentType = ContentType('image', 'png');
        req.response.add(List.filled(32, 7));
        await req.response.close();
      });
    });
    EndPoints.setStorageBaseUrl('http://127.0.0.1:${server!.port}/');
    final cached = AssetCacheManager().cachedFileSync('${EndPoints.storageURL}probe/net.png');
    expect(cached, isNull, reason: 'the file must not be on the disk before the draw');

    // Built in the real zone: the widget's download is real file and socket work, and a future made inside the fake zone only
    // moves when a frame is pumped.
    await t.runAsync(() async {
      await pump(t, '${EndPoints.storageURL}probe/net.png');
      for (var i = 0; i < 100 && seen.isEmpty; i++) {
        await Future<void>.delayed(const Duration(milliseconds: 40));
      }
    });
    expect(served, 1);
    expect(seen, [true]);
  });
}

import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/cache/image_cache_manager.dart';
import 'package:general/src/core/constants/end_points.dart';
import 'package:general/src/core/widgets/image_view_widget.dart';
import 'package:hive/hive.dart';

// A 1x1 PNG.
final _png = base64Decode(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  late Directory tmp;
  late AssetCacheManager cache;
  const loaded = 'https://cdn.example/files/hide/loaded.png';

  setUpAll(() async {
    tmp = await Directory.systemTemp.createTemp('image_hide_states');
    Hive.init('${tmp.path}/hive');
    EndPoints.androidPath = tmp.path;
    EndPoints.iosPath = tmp.path;
    EndPoints.setStorageBaseUrl('https://cdn.example/files/');
    cache = AssetCacheManager();
    await cache.keepLocalFile(
        loaded, File('${tmp.path}/src.png')..writeAsBytesSync(_png));
  });

  Future<void> show(WidgetTester t, String url, {required bool hide}) async {
    await t.pumpWidget(ScreenUtilInit(
      designSize: const Size(390, 844),
      builder: (_, __) => MaterialApp(
        home: Scaffold(
          body: ImageViewWidget(
              url: url,
              width: 40,
              height: 40,
              hideStates: hide,
              fallbackBuilder: (_) => const SizedBox(key: _errorLook)),
        ),
      ),
    ));
    await t.pump();
  }

  Finder picture() => find.byWidgetPredicate((w) =>
      w is DecoratedBox &&
      w.decoration is BoxDecoration &&
      (w.decoration as BoxDecoration).image != null);

  testWidgets('a loaded picture is drawn with hideStates on', (t) async {
    await show(t, loaded, hide: true);
    expect(picture(), findsOneWidget);
  });

  testWidgets('the same picture is drawn with hideStates off', (t) async {
    await show(t, loaded, hide: false);
    expect(picture(), findsOneWidget);
  });

  testWidgets('a failed picture draws no error look with hideStates on',
      (t) async {
    await show(t, '  ', hide: true);
    expect(picture(), findsNothing);
    expect(find.byKey(_errorLook), findsNothing);
  });

  testWidgets('a failed picture still shows its error look with hideStates off',
      (t) async {
    await show(t, '  ', hide: false);
    expect(find.byKey(_errorLook), findsOneWidget);
  });

  testWidgets('a picture still loading draws no shimmer with hideStates on',
      (t) async {
    await show(t, 'https://cdn.example/files/hide/never.png', hide: true);
    expect(find.byType(Container), findsNothing);
    expect(picture(), findsNothing);
    await t.pumpWidget(const SizedBox());
  });
}

const _errorLook = ValueKey('error-look');

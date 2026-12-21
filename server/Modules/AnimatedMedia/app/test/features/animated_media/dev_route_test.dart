import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/animated_asset_renderers.dart';
import 'package:general/src/features/animated_media/animated_media_routes.dart';
import 'package:general/src/features/animated_media/animation_player_module.dart';
import 'package:general/src/features/animated_media/dev/animated_media_dev_page.dart';

void main() {
  test('the module serves the dev route in a debug build and no other', () {
    final m = AnimationPlayerModule();
    expect(m.generateRoute(const RouteSettings(name: AnimatedMediaRoutes.dev)), isA<MaterialPageRoute>());
    expect(m.generateRoute(const RouteSettings(name: '/dev/other')), isNull);
  });

  testWidgets('the page lists a tile for each of the six formats', (t) async {
    animatedAssetRenderers.clear();
    animatedAssetRenderers.register(AnimatedAssetRenderer(
      id: 't.all',
      kind: 't',
      matches: (r) => true,
      build: (c, r) => const SizedBox(),
    ));
    t.view.physicalSize = const Size(900, 3000);
    t.view.devicePixelRatio = 1;
    addTearDown(t.view.reset);
    await t.pumpWidget(ScreenUtilInit(
      designSize: const Size(390, 844),
      builder: (_, __) => const MaterialApp(home: AnimatedMediaDevPage()),
    ));
    for (final k in ['svga', 'mp4', 'alpha', 'vap', 'pag', 'lottie']) {
      expect(find.byKey(ValueKey('dev_$k')), findsOneWidget, reason: k);
    }
  });
}

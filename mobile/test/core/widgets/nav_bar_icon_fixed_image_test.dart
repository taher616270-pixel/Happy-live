import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:hive/hive.dart';

import 'package:general/src/core/ui/color_manager.dart';
import 'package:general/src/core/widgets/cache/cache_image_widget.dart';
import 'package:general/src/core/widgets/nav_bar_icon.dart';

const _asset = 'assets/images/app_icon.png';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  setUpAll(() {
    Hive.init(Directory.systemTemp.createTempSync('nav_fixed_image').path);
  });

  late List<NavIconUrls> orig;
  setUp(() => orig = ColorManager.navIcons);
  tearDown(() => ColorManager.navIcons = orig);

  Future<void> pump(WidgetTester t, Widget child) async {
    t.view.physicalSize = const Size(390 * 3, 844 * 3);
    t.view.devicePixelRatio = 3.0;
    addTearDown(t.view.reset);
    await t.pumpWidget(ScreenUtilInit(
      designSize: const Size(390, 844),
      builder: (_, __) => MaterialApp(home: Scaffold(body: Center(child: child))),
    ));
    await t.pump();
  }

  NavBarIcon icon({required bool selected, double size = 30}) => NavBarIcon(
        tabIndex: 0,
        isSelected: selected,
        size: size,
        fixedImageAsset: _asset,
      );

  double opacityOf(WidgetTester t) => t.widget<Opacity>(find.descendant(
      of: find.byType(NavBarIcon), matching: find.byType(Opacity))).opacity;

  double scaleOf(WidgetTester t) {
    final m = t
        .widget<Transform>(find.descendant(
            of: find.byType(NavBarIcon), matching: find.byType(Transform)))
        .transform;
    return m.storage[0];
  }

  testWidgets('fixed image is never tinted', (t) async {
    ColorManager.navIcons = const [];
    for (final sel in [true, false]) {
      await pump(t, icon(selected: sel));
      final img = t.widget<Image>(find.byType(Image));
      expect(img.color, isNull);
      expect(img.colorBlendMode, isNull);
    }
  });

  testWidgets('NavBarIconStyle colours do not reach it, its size does',
      (t) async {
    ColorManager.navIcons = const [];
    await pump(
      t,
      NavBarIconStyle(
        size: 40,
        activeColor: Colors.red,
        inactiveColor: Colors.green,
        child: icon(selected: true),
      ),
    );
    final img = t.widget<Image>(find.byType(Image));
    expect(img.color, isNull);
    expect(img.width, 40);
    expect(img.height, 40);
  });

  testWidgets('selected and unselected differ, same for every tab',
      (t) async {
    ColorManager.navIcons = const [];
    await pump(t, icon(selected: true));
    final selOpacity = opacityOf(t);
    final selScale = scaleOf(t);
    await pump(t, icon(selected: false));
    expect(opacityOf(t), lessThan(selOpacity));
    expect(scaleOf(t), lessThan(selScale));
    expect(opacityOf(t), NavBarIcon.fixedUnselectedOpacity);
    // another tab index, same look
    await pump(
      t,
      const NavBarIcon(
          tabIndex: 3, isSelected: false, size: 30, fixedImageAsset: _asset),
    );
    expect(opacityOf(t), NavBarIcon.fixedUnselectedOpacity);
    expect(scaleOf(t), closeTo(NavBarIcon.fixedUnselectedScale, 1e-6));
  });

  testWidgets('a panel URL still wins over the fixed image', (t) async {
    ColorManager.navIcons = const [
      NavIconUrls(
        active: 'https://cdn.example.com/a.png',
        inactive: 'https://cdn.example.com/i.png',
      ),
    ];
    await pump(t, icon(selected: true));
    expect(find.byType(CacheImageWidget), findsOneWidget);
    // Under the upload while it loads, so the bar is never blank; AppFeatureIcon takes it away once the upload is on screen.
    expect(find.descendant(of: find.byType(Visibility), matching: find.byType(Image)), findsOneWidget);
  });

  testWidgets('the tinted fallback path still tints', (t) async {
    ColorManager.navIcons = const [];
    await pump(
      t,
      const NavBarIcon(
          tabIndex: 0,
          isSelected: true,
          size: 30,
          fallbackAsset: _asset,
          activeColor: Colors.red),
    );
    expect(t.widget<Image>(find.byType(Image)).color, Colors.red);
  });

  testWidgets('unselected stays readable on a light bar (opacity 0.65)',
      (t) async {
    ColorManager.navIcons = const [];
    await pump(t, icon(selected: false));
    expect(opacityOf(t), 0.65);
  });
}

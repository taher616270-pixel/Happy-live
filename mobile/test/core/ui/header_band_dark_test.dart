import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

/// The wide header band in the dark look is the night ramp (`backdrop_top` -> `backdrop_bottom` -> page) for every identity.
void main() {
  tearDown(() => AppThemeMode.setForTest(null));

  Future<void> pumpBand(WidgetTester tester) async {
    tester.view.physicalSize = const Size(375, 812);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(MaterialApp(
      home: Builder(builder: (context) {
        ScreenUtil.init(context, designSize: const Size(375, 812));
        return const BackgroundImgWidget(child: SizedBox.expand());
      }),
    ));
    await tester.pump();
  }

  LinearGradient bandGradient(WidgetTester tester) {
    final containers = tester.widgetList<Container>(find.byType(Container)).toList();
    final box = containers
        .map((c) => c.decoration)
        .whereType<BoxDecoration>()
        .firstWhere((d) => d.gradient is LinearGradient);
    return box.gradient! as LinearGradient;
  }

  group('dark look with the shipped colours', () {
    test('the band is not a chosen one: the ramp and the inks are the ones from before the panel', () {
      AppThemeMode.setForTest(ThemeChoice.dark);
      expect(ColorManager.barColorsAreExplicit, isFalse);
      expect(BackgroundImgWidget.hasChosenHeaderBand, isFalse);
      const own = Color(0xFFFF00FF);
      expect(ColorManager.inkOverHeaderBand(own), own);
    });

    testWidgets('paints backdrop_top, backdrop_bottom, page', (tester) async {
      AppThemeMode.setForTest(ThemeChoice.dark);
      await pumpBand(tester);
      final g = bandGradient(tester);
      final dark = PanelColors.of(Brightness.dark);
      expect(g.colors, [dark.backdropTop, dark.backdropBottom, dark.background]);
      expect(g.stops, [0.0, 0.55, 1.0]);
    });
  });

  group('light look', () {
    testWidgets('the band is always chosen, flat header_band into the page', (tester) async {
      AppThemeMode.setForTest(ThemeChoice.light);
      expect(BackgroundImgWidget.hasChosenHeaderBand, isTrue);
      await pumpBand(tester);
      final g = bandGradient(tester);
      expect(g.colors, [PanelColors.of(Brightness.light).headerBand, PanelColors.of(Brightness.light).background]);
    });
  });

  // With the shipped colours the dark bar paints its own gradient; only the light look makes it flat.
  group('the bottom bar in the dark look', () {
    tearDown(() => AppThemeMode.setForTest(null));

    test('dark: no flat region, the bar keeps its own gradient', () {
      AppThemeMode.setForTest(ThemeChoice.dark);
      expect(ColorManager.navRegion, isNull);
      expect(ColorManager.bottomNavColor, PanelColors.of(Brightness.dark).navBackground);
    });

    test('light: the nav_background role painted flat', () {
      AppThemeMode.setForTest(ThemeChoice.light);
      expect(ColorManager.navRegion?.colors, ['#FFFFFF']);
    });
  });
}

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

/// The primary button is the `primary` role, flat: no second colour from outside the six.
void main() {
  for (final look in [ThemeChoice.light, ThemeChoice.dark]) {
    testWidgets('primary is flat $look', (tester) async {
      PanelColors.install({
        'version': 't',
        'light': {'primary': '#DC2626', 'secondary': '#1D4ED8'},
        'dark': {'primary': '#E76C6C', 'secondary': '#819EEE'},
      });
      AppThemeMode.setForTest(look);
      addTearDown(() => AppThemeMode.setForTest(null));
      await tester.pumpWidget(ScreenUtilInit(
        designSize: const Size(375, 812),
        builder: (_, __) => MaterialApp(home: Scaffold(body: AppButton(label: 'Go', onPressed: () {}))),
      ));
      final material = tester.widget<Material>(find
          .descendant(of: find.byType(AppButton), matching: find.byType(Material))
          .first);
      expect(material.color, AppRole.accent);
      for (final ink in tester.widgetList<Ink>(find.descendant(of: find.byType(AppButton), matching: find.byType(Ink)))) {
        expect((ink.decoration as BoxDecoration).gradient, isNull);
      }
      expect(AppRole.accent, ColorManager.primary);
    });
  }
}

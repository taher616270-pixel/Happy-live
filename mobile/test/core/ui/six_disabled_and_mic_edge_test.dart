import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

Future<void> _pump(WidgetTester tester, ThemeChoice look, Widget child) async {
  PanelColors.install({
    'version': 't',
    'light': {'primary': '#F5C400', 'secondary': '#1D4ED8'},
    'dark': {'primary': '#E7C76C', 'secondary': '#819EEE'},
  });
  AppThemeMode.setForTest(look);
  addTearDown(() => AppThemeMode.setForTest(null));
  await tester.pumpWidget(ScreenUtilInit(
    designSize: const Size(375, 812),
    builder: (_, __) => MaterialApp(home: Scaffold(body: Center(child: child))),
  ));
}

void main() {
  for (final look in [ThemeChoice.light, ThemeChoice.dark]) {
    testWidgets('disabled primary is neutral ink, not faded primary $look', (tester) async {
      await _pump(tester, look, const AppButton(label: 'Go', onPressed: null));
      final material = tester.widget<Material>(
          find.descendant(of: find.byType(AppButton), matching: find.byType(Material)).first);
      expect(material.color, AppRole.textPrimary.withValues(alpha: 0.12));
      final text = tester.widget<Text>(find.descendant(of: find.byType(AppButton), matching: find.byType(Text)));
      expect(text.style!.color, AppRole.textPrimary.withValues(alpha: 0.38));
      for (final o in tester.widgetList<Opacity>(find.descendant(of: find.byType(AppButton), matching: find.byType(Opacity)))) {
        expect(o.opacity, 1);
      }
    });

    testWidgets('record mic and send carry the primary edge $look', (tester) async {
      await _pump(tester, look, const AppRecordMicButton(held: false, dragOffset: Offset.zero, semanticLabel: 'mic'));
      final box = tester.widget<Container>(find.descendant(of: find.byType(AppRecordMicButton), matching: find.byType(Container)));
      final d = box.decoration as BoxDecoration;
      expect((d.border as Border).top.color, AppRole.primaryEdge);
    });
  }
}

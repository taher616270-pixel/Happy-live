import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

const _g = LinearGradient(colors: [Color(0xFFDB2777), Color(0xFF2563EB)]);

Widget _host(Widget child) => ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(home: Scaffold(body: Center(child: child))),
    );

Gradient? _gradient(WidgetTester t) => t
    .widgetList<Ink>(find.descendant(of: find.byType(AppButton), matching: find.byType(Ink)))
    .map((i) => (i.decoration as BoxDecoration).gradient)
    .firstWhere((g) => g != null, orElse: () => null);

void main() {
  for (final look in [ThemeChoice.light, ThemeChoice.dark]) {
    group('$look', () {
      setUp(() => AppThemeMode.setForTest(look));
      tearDown(() => AppThemeMode.setForTest(null));

      testWidgets('gradient paints the background, ink is onDark, size and tap area are the primary ones', (tester) async {
        tester.view.physicalSize = const Size(375, 812);
        tester.view.devicePixelRatio = 1;
        addTearDown(tester.view.reset);
        var taps = 0;
        await tester.pumpWidget(_host(AppButton(label: 'Go', size: AppButtonSize.sm, expand: false, gradient: _g, onPressed: () => taps++)));
        expect(_gradient(tester), _g);
        final material = tester.widget<Material>(find.descendant(of: find.byType(AppButton), matching: find.byType(Material)).first);
        expect(material.color, ColorManager.transparent);
        expect(tester.widget<Text>(find.text('Go')).style!.color, AppRole.onDark);
        expect(tester.getSize(find.byType(AppButton)).height, 48);
        await tester.tap(find.byType(AppButton));
        expect(taps, 1);
      });

      testWidgets('xs with a gradient keeps the 48 dp tap area', (tester) async {
        tester.view.physicalSize = const Size(375, 812);
        tester.view.devicePixelRatio = 1;
        addTearDown(tester.view.reset);
        var taps = 0;
        await tester.pumpWidget(_host(AppButton(label: 'Go', size: AppButtonSize.xs, expand: false, gradient: _g, onPressed: () => taps++)));
        final visible = tester.getSize(find.descendant(of: find.byType(AppButton), matching: find.byType(Material)).first);
        expect(visible.height, 28);
        expect(tester.getSize(find.byType(AppButton)).height, 48);
        await tester.tapAt(tester.getCenter(find.byType(AppButton)) + const Offset(0, 20));
        expect(taps, 1);
      });

      testWidgets('disabled drops to the neutral disabled look; loading keeps the gradient and blocks the tap', (tester) async {
        await tester.pumpWidget(_host(const AppButton(label: 'Go', gradient: _g, onPressed: null)));
        expect(_gradient(tester), isNull);
        var taps = 0;
        await tester.pumpWidget(_host(AppButton(label: 'Go', gradient: _g, isLoading: true, onPressed: () => taps++)));
        expect(_gradient(tester), _g);
        await tester.tap(find.byType(AppButton));
        expect(taps, 0);
      });

      testWidgets('without a gradient the primary stays flat', (tester) async {
        await tester.pumpWidget(_host(AppButton(label: 'Go', onPressed: () {})));
        expect(_gradient(tester), isNull);
      });
    });
  }

  test('a gradient on a non-primary variant is refused', () {
    expect(() => AppButton(label: 'x', variant: AppButtonVariant.secondary, gradient: _g, onPressed: () {}), throwsAssertionError);
  });
}

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

Widget _host(Widget child) => ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(home: Scaffold(body: Center(child: child))),
    );

void main() {
  for (final look in [ThemeChoice.light, ThemeChoice.dark]) {
    group('$look', () {
      setUp(() => AppThemeMode.setForTest(look));
      tearDown(() => AppThemeMode.setForTest(null));

      testWidgets('AppIconButton onCover: round 40 dp, black 45% scrim, white 16% edge, white ink', (tester) async {
        var taps = 0;
        await tester.pumpWidget(_host(AppIconButton(
          icon: Icons.mic,
          onCover: true,
          onPressed: () => taps++,
          semanticLabel: 'mic',
        )));
        final material = tester.widget<Material>(find.descendant(of: find.byType(AppIconButton), matching: find.byType(Material)).first);
        expect(material.color, AppRole.coverScrim);
        expect((material.shape as RoundedRectangleBorder).side, const BorderSide(color: AppRole.coverScrimBorder));
        expect((material.shape as RoundedRectangleBorder).side.color, AppRole.coverScrimBorder);
        expect((material.shape as RoundedRectangleBorder).side.width, 1);
        expect(tester.widget<Icon>(find.byIcon(Icons.mic)).color, AppRole.onCover);
        expect(tester.getSize(find.byType(AppIconButton)), const Size(48, 48));
        await tester.tap(find.byType(AppIconButton));
        expect(taps, 1);
      });

      testWidgets('AppIconButton onCover badge shows a count, none for 0', (tester) async {
        await tester.pumpWidget(_host(AppIconButton(icon: Icons.more_horiz, onCover: true, count: 3, onPressed: () {}, semanticLabel: 'more')));
        expect(find.text('3'), findsOneWidget);
        await tester.pumpWidget(_host(AppIconButton(icon: Icons.more_horiz, onCover: true, count: 0, onPressed: () {}, semanticLabel: 'more')));
        expect(find.byType(AppCountDot), findsNothing);
      });

      testWidgets('AppIconButton takes a widget in place of the icon', (tester) async {
        var taps = 0;
        await tester.pumpWidget(_host(AppIconButton(
          onPressed: () => taps++,
          semanticLabel: 'gift',
          child: const SizedBox(key: ValueKey('anim'), width: 24, height: 24),
        )));
        expect(find.byKey(const ValueKey('anim')), findsOneWidget);
        expect(find.byType(Icon), findsNothing);
        await tester.tap(find.byType(AppIconButton));
        expect(taps, 1);
      });

      testWidgets('AppButton xs is 28 dp with a 48 dp tap area', (tester) async {
        tester.view.physicalSize = const Size(375, 812);
        tester.view.devicePixelRatio = 1;
        addTearDown(tester.view.reset);
        var taps = 0;
        await tester.pumpWidget(_host(AppButton(label: 'Follow', size: AppButtonSize.xs, expand: false, onPressed: () => taps++)));
        final visible = tester.getSize(find.descendant(of: find.byType(AppButton), matching: find.byType(Material)).first);
        expect(visible.height, 28);
        expect(tester.getSize(find.byType(AppButton)).height, 48);
        await tester.tapAt(tester.getCenter(find.byType(AppButton)) + const Offset(0, 20));
        expect(taps, 1);
      });

      testWidgets('two xs buttons side by side keep their own 48 dp tap areas', (tester) async {
        tester.view.physicalSize = const Size(375, 812);
        tester.view.devicePixelRatio = 1;
        addTearDown(tester.view.reset);
        var a = 0, b = 0;
        await tester.pumpWidget(_host(Row(mainAxisSize: MainAxisSize.min, children: [
          AppButton(key: const ValueKey('a'), label: 'A', size: AppButtonSize.xs, expand: false, onPressed: () => a++),
          AppButton(key: const ValueKey('b'), label: 'B', size: AppButtonSize.xs, expand: false, onPressed: () => b++),
        ])));
        final ra = tester.getRect(find.byKey(const ValueKey('a')));
        final rb = tester.getRect(find.byKey(const ValueKey('b')));
        expect(ra.height, 48);
        expect(ra.overlaps(rb), isFalse);
        await tester.tapAt(Offset(ra.right - 1, ra.center.dy + 18));
        await tester.tapAt(Offset(rb.left + 1, rb.center.dy - 18));
        expect((a, b), (1, 1));
      });

      test('white ink on the cover scrim reads over a white photo (icon 3:1, chip text 4.5:1)', () {
        Color over(Color scrim) => Color.alphaBlend(scrim, const Color(0xFFFFFFFF));
        expect(ColorManager.contrastRatio(const Color(0xFFFFFFFF), over(AppRole.coverScrim)), greaterThanOrEqualTo(3.0));
        expect(ColorManager.contrastRatio(const Color(0xFFFFFFFF), over(AppRole.coverScrimStrong)), greaterThanOrEqualTo(4.5));
      });

      testWidgets('AppButton with an image leading is the follow button with a picture', (tester) async {
        await tester.pumpWidget(_host(AppButton(
          label: 'Follow',
          size: AppButtonSize.xs,
          expand: false,
          leading: const SizedBox(key: ValueKey('pic'), width: 20, height: 20),
          onPressed: () {},
        )));
        expect(find.byKey(const ValueKey('pic')), findsOneWidget);
        expect(find.text('Follow'), findsOneWidget);
      });

      testWidgets('AppChip.child holds widgets with the tone ink', (tester) async {
        await tester.pumpWidget(_host(const AppChip.child(
          tone: AppChipTone.onCover,
          child: Row(mainAxisSize: MainAxisSize.min, children: [Icon(Icons.star, key: ValueKey('i')), Text('Top 3')]),
        )));
        expect(find.text('Top 3'), findsOneWidget);
        final deco = tester.widget<DecoratedBox>(find.descendant(of: find.byType(AppChip), matching: find.byType(DecoratedBox)).first);
        expect((deco.decoration as BoxDecoration).color, AppRole.coverScrimStrong);
        expect((deco.decoration as BoxDecoration).border, Border.all(color: AppRole.coverScrimBorder));
        expect(tester.widget<Text>(find.text('Top 3')).style, isNull);
        expect(DefaultTextStyle.of(tester.element(find.text('Top 3'))).style.color, AppRole.onDark);
        expect(IconTheme.of(tester.element(find.byKey(const ValueKey('i')))).color, AppRole.onDark);
      });
    });
  }

  test('AppIconButton asserts icon xor child', () {
    expect(() => AppIconButton(onPressed: null, semanticLabel: 'x'), throwsAssertionError);
  });
}

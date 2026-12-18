import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';
import 'identity_roles.dart';

/// What was left of the kit's colour round: the actions of a dialog, the ring of a focused button and the caret of the composer, and the skeleton
/// avatar on a screen that is not the design's proportions.
void main() {
  Widget onCard(Widget child) => ScreenUtilInit(
        designSize: const Size(375, 812),
        builder: (_, __) => MaterialApp(
          theme: LightTheme.theme,
          home: Scaffold(
            backgroundColor: ColorManager.scaffoldBg,
            body: Align(
              alignment: Alignment.topCenter,
              child: Container(width: 300, padding: const EdgeInsets.all(16), color: AppRole.surface, child: child),
            ),
          ),
        ),
      );

  group('the actions of a dialog', () {
    forEveryIdentity('a Material TextButton reads 4.5:1 on the card and on the page, and is the colour the buyer chose where that already reads', (tester, identity, look) async {
      await tester.pumpWidget(onCard(TextButton(onPressed: () {}, child: const Text('OK'))));
      final ink = DefaultTextStyle.of(tester.element(find.text('OK'))).style.color!;
      final where = '($identity, ${look.name}): ${ink.toARGB32().toRadixString(16)}';
      expect(ink, AppRole.actionInk, reason: 'the theme gives a TextButton the ink of a text action $where');
      expect(contrast(ink, AppRole.surface), greaterThanOrEqualTo(4.5), reason: 'on the card $where');
      expect(contrast(ink, ColorManager.scaffoldBg), greaterThanOrEqualTo(4.5), reason: 'on the page $where');
      final accentReads = contrast(AppRole.accent, AppRole.surface) >= 4.5 && contrast(AppRole.accent, ColorManager.scaffoldBg) >= 4.5;
      if (accentReads) {
        expect(ink, AppRole.accent, reason: 'the accent already reads, so the button keeps the colour the buyer chose $where');
      } else {
        expect(ink, isNot(AppRole.accent), reason: 'the accent does not read on a pale card, so the button is deeper $where');
        // A mix with the text ink drifts toward the hue of the ink (a navy): 1 degree for the yellows, 12 for the pastel green. The same colour, deeper.
        final hue = (HSLColor.fromColor(ink).hue - HSLColor.fromColor(AppRole.accent).hue).abs();
        if (HSLColor.fromColor(AppRole.accent).saturation > 0.2) expect(hue < 20 || hue > 340, isTrue, reason: 'and it is the same colour, not another $where: $hue');
      }
    });

    forEveryIdentity('the accent as text reads 4.5:1 on the card and on the page in every identity, a white brand colour included', (tester, identity, look) async {
      final ink = AppRole.accentText;
      expect(contrast(ink, AppRole.surface), greaterThanOrEqualTo(4.5), reason: 'on the card ($identity, ${look.name})');
      expect(contrast(ink, ColorManager.scaffoldBg), greaterThanOrEqualTo(4.5), reason: 'on the page ($identity, ${look.name})');
    });

    testWidgets('where the 45% mix already reads the accent text is the same as it was (the own green of the app)', (tester) async {
      addTearDown(() => AppThemeMode.setForTest(null));
      AppThemeMode.setForTest(ThemeChoice.light);
      expect(AppRole.accentText, Color.lerp(AppRole.textPrimary, AppRole.accent, 0.45));
    });
  });

  group('focus on a button and in the composer', () {
    forEveryIdentity('a focused AppButton draws AppRole.focusRing, 3:1 on the card, not the accent as it is', (tester, identity, look) async {
      await tester.pumpWidget(onCard(AppButton(label: 'Go', onPressed: () {})));
      await tester.sendKeyEvent(LogicalKeyboardKey.tab);
      await tester.pump();
      Finder ringOf(Color color) => find.byWidgetPredicate((w) {
            if (w is! DecoratedBox || w.decoration is! BoxDecoration) return false;
            final border = (w.decoration as BoxDecoration).border;
            return border is Border && border.top.width == 2 && border.top.color == color;
          });
      expect(ringOf(AppRole.focusRing), findsOneWidget, reason: 'the ring of a focused button ($identity, ${look.name})');
      expect(contrast(AppRole.focusRing, AppRole.surface), greaterThanOrEqualTo(3.0));
      if (AppRole.accent != AppRole.focusRing) expect(ringOf(AppRole.accent), findsNothing, reason: 'the accent as it is does not show on a pale surface');
    });

    forEveryIdentity('the drop under the caret (the selection handle) is AppRole.focusRing, 3:1 on the card, like the caret', (tester, identity, look) async {
      final theme = LightTheme.theme.textSelectionTheme;
      expect(theme.cursorColor, AppRole.focusRing, reason: '($identity, ${look.name})');
      expect(theme.selectionHandleColor, AppRole.focusRing, reason: 'the handle was the accent as it is: a yellow drop on a cream card ($identity, ${look.name})');
      expect(contrast(theme.selectionHandleColor!, AppRole.surface), greaterThanOrEqualTo(3.0));
    });

    forEveryIdentity('the caret of the composer is AppRole.focusRing', (tester, identity, look) async {
      await tester.pumpWidget(onCard(AppComposerBar(controller: TextEditingController(), onSend: () {})));
      final field = tester.widget<TextField>(find.byType(TextField));
      expect(field.cursorColor, AppRole.focusRing, reason: '($identity, ${look.name})');
      expect(contrast(field.cursorColor!, AppRole.surface), greaterThanOrEqualTo(3.0));
    });
  });

  group('AppSkeleton.circle', () {
    for (final size in const [Size(375, 812), Size(400, 900), Size(360, 640), Size(768, 1024)]) {
      testWidgets('is round on a ${size.width.toInt()} x ${size.height.toInt()} screen', (tester) async {
        addTearDown(() => AppThemeMode.setForTest(null));
        AppThemeMode.setForTest(ThemeChoice.light);
        tester.view.physicalSize = size;
        tester.view.devicePixelRatio = 1;
        addTearDown(tester.view.reset);
        await tester.pumpWidget(ScreenUtilInit(
          designSize: const Size(375, 812),
          builder: (_, __) => const MaterialApp(home: Scaffold(body: Align(alignment: Alignment.topLeft, child: AppSkeleton.circle(size: 40)))),
        ));
        final box = tester.getSize(find.byType(AppSkeleton));
        expect(box.width, closeTo(box.height, 0.01), reason: 'a circle: ${box.width} x ${box.height}');
        expect(box.width, closeTo(40.r, 0.01), reason: 'scaled as a whole by the smaller of the two factors');
      });
    }

    testWidgets('a block still scales its width by the width of the screen and its height by the height', (tester) async {
      addTearDown(() => AppThemeMode.setForTest(null));
      AppThemeMode.setForTest(ThemeChoice.light);
      tester.view.physicalSize = const Size(360, 640);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      await tester.pumpWidget(ScreenUtilInit(
        designSize: const Size(375, 812),
        builder: (_, __) => const MaterialApp(home: Scaffold(body: Align(alignment: Alignment.topLeft, child: AppSkeleton(width: 100, height: 20)))),
      ));
      final box = tester.getSize(find.byType(AppSkeleton));
      expect(box.width, closeTo(100.w, 0.01));
      expect(box.height, closeTo(20.h, 0.01));
    });
  });
}

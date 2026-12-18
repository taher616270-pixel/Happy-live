import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';

Future<void> _phone(WidgetTester tester, Size size) async {
  tester.view.physicalSize = size;
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
}

void main() {
  tearDown(() => AppThemeMode.setForTest(null));

  for (final look in [ThemeChoice.light, ThemeChoice.dark]) {
    testWidgets('link card inside my bubble: every ink reads over the card at 4.5:1 ($look)', (tester) async {
      AppThemeMode.setForTest(look);
      await _phone(tester, const Size(375, 812));
      await tester.pumpWidget(kitHost(const Align(
        alignment: Alignment.topLeft,
        child: AppLinkCard(title: 'T', description: 'D', domain: 'example.com', mine: true),
      )));
      final mat = tester.widget<Material>(find.descendant(of: find.byType(AppLinkCard), matching: find.byType(Material)).first);
      // The bubble is the accent; the card is a layer over it.
      final Color card = Color.alphaBlend(mat.color!, AppRole.accent);
      for (final k in ['link_card_title', 'link_card_description', 'link_card_domain']) {
        final Color ink = tester.widget<Text>(find.byKey(ValueKey(k))).style!.color!;
        expect(contrast(Color.alphaBlend(ink, card), card), greaterThanOrEqualTo(4.5), reason: k);
      }
    });
  }

  testWidgets('the theme paints the cursor, the selection and its handle from the accent role', (tester) async {
    AppThemeMode.setForTest(ThemeChoice.light);
    await tester.pumpWidget(kitHost(const SizedBox()));
    final sel = LightTheme.theme.textSelectionTheme;
    expect(sel.cursorColor, AppRole.accent);
    expect(sel.selectionHandleColor, AppRole.accent);
    expect(sel.selectionColor, AppRole.accent.withValues(alpha: 0.3));
    AppThemeMode.setForTest(ThemeChoice.dark);
    expect(LightTheme.theme.textSelectionTheme.selectionHandleColor, AppRole.accent);
  });

  testWidgets('AppButton md and lg are at least 48 dp on a short phone (not scaled down by the screen height)', (tester) async {
    await _phone(tester, const Size(360, 640));
    for (final size in [AppButtonSize.md, AppButtonSize.lg]) {
      await tester.pumpWidget(kitHost(Align(
        alignment: Alignment.topCenter,
        child: AppButton(key: const ValueKey('b'), label: 'Save Changes', onPressed: () {}, size: size),
      )));
      expect(tester.getSize(find.byKey(const ValueKey('b'))).height, greaterThanOrEqualTo(48), reason: '$size');
    }
  });

  testWidgets('AppButton sm keeps a 48 dp tap area on a short phone', (tester) async {
    await _phone(tester, const Size(360, 640));
    var taps = 0;
    await tester.pumpWidget(kitHost(Align(
      alignment: Alignment.topCenter,
      child: AppButton(key: const ValueKey('b'), label: 'Go', onPressed: () => taps++, size: AppButtonSize.sm, expand: false),
    )));
    expect(tester.getSize(find.byKey(const ValueKey('b'))).height, greaterThanOrEqualTo(48));
    final c = tester.getCenter(find.byKey(const ValueKey('b')));
    await tester.tapAt(c + const Offset(0, 22));
    expect(taps, 1);
  });

  testWidgets('a tab pill answers a tap 22 dp above and below its centre (48 dp tap area)', (tester) async {
    await _phone(tester, const Size(375, 812));
    late TabController c;
    await tester.pumpWidget(kitHost(
      DefaultTabController(
        length: 3,
        child: Builder(builder: (ctx) {
          c = DefaultTabController.of(ctx);
          return const AppScaffold(
            appBar: AppTabsAppBar(tabs: [AppHeaderTab(label: 'All'), AppHeaderTab(label: 'Groups'), AppHeaderTab(label: 'Channels')]),
            body: SizedBox(),
          );
        }),
      ),
      scaffold: false,
    ));
    final centre = tester.getCenter(find.text('Groups'));
    await tester.tapAt(centre + const Offset(0, 22));
    await tester.pumpAndSettle();
    expect(c.index, 1);
    await tester.tapAt(tester.getCenter(find.text('Channels')) - const Offset(0, 22));
    await tester.pumpAndSettle();
    expect(c.index, 2);
  });
}

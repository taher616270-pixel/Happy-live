import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';
import 'identity_roles.dart';

/// The tabs of a header tab bar that are not the selected one are the ink at half strength: 3.52:1 on the light page, under the 4.5:1 a text needs
/// (the VIP tabs read 3.59:1). At 60% the same ink reads 4.87:1 there, but 60% is not a number that holds for
/// every ink the bar is given: the white of a purple header is 3.48:1 on its purple even at 60%, and a text colour the buyer made lighter than the app's
/// own (a grey 555555) is 2.85:1 on the white page. So the idle ink is 60% where that reads, and the least stronger where it does not, on every surface
/// the ink can be laid on (the page, a card, the bar, the band behind it). Held here for eight identities in both looks, for the ink of the page and for
/// the ink of the header, and for an ink the app never shipped. The inks above are 60% on every surface anyway, or fall in the same 5-point step on the
/// page as on the card, so none of them tells one surface from another: a sweep of every grey, from black to white, does, on the four surfaces read from
/// the roles (not from [AppRole.inkSurfaces], which is the list under test).
void main() {
  Widget bar(Color ink) => kitHost(DefaultTabController(
        length: 2,
        child: AppHeaderTabBar(color: ink, tabs: const [AppHeaderTab(label: 'first'), AppHeaderTab(label: 'second')]),
      ));
  Color idleOf(WidgetTester tester) => tester.widget<TabBar>(find.byType(TabBar)).unselectedLabelStyle!.color!;

  forEveryIdentity('the tabs that are not selected read 4.5:1 on the page and on the card', (tester, identity, look) async {
    await tester.pumpWidget(bar(AppRole.textPrimary));
    final idle = idleOf(tester);
    for (final (name, under) in [('page', ColorManager.scaffoldBg), ('card', AppRole.surface)]) {
      expect(contrast(Color.alphaBlend(idle, under), under), greaterThanOrEqualTo(4.5), reason: 'idle tab on the $name ($identity, ${look.name})');
    }
  });

  forEveryIdentity('the tabs of a header, in the header\'s own ink, read 4.5:1 on the bar and on the band behind it', (tester, identity, look) async {
    await tester.pumpWidget(bar(ColorManager.headerColor));
    final idle = idleOf(tester);
    for (final (name, under) in [('bar', AppRole.bar), ('band', ColorManager.headerBg)]) {
      expect(contrast(Color.alphaBlend(idle, under), under), greaterThanOrEqualTo(4.5), reason: 'idle tab on the $name ($identity, ${look.name}): ink ${ColorManager.headerColor}, bar $under');
    }
  });

  testWidgets('an ink the panel chose lighter than the app\'s own still reads 4.5:1 when it is not selected', (tester) async {
    addTearDown(() => AppThemeMode.setForTest(null));
    AppThemeMode.setForTest(ThemeChoice.light);
    PanelColors.install({'light': {'text': '#555555'}});
    await tester.pumpWidget(bar(AppRole.textPrimary));
    final idle = idleOf(tester);
    for (final (name, under) in [('page', ColorManager.scaffoldBg), ('card', AppRole.surface)]) {
      expect(contrast(Color.alphaBlend(idle, under), under), greaterThanOrEqualTo(4.5), reason: 'a grey 555555 text, idle tab on the $name');
    }
  });

  testWidgets('an ink that reads easily is kept at 60%, so the tab that is not selected still looks quieter than the one that is', (tester) async {
    addTearDown(() => AppThemeMode.setForTest(null));
    AppThemeMode.setForTest(ThemeChoice.light);
    await tester.pumpWidget(bar(AppRole.textPrimary));
    expect(idleOf(tester).a, closeTo(0.6, 0.001));
    expect(idleOf(tester).toARGB32() & 0xFFFFFF, AppRole.textPrimary.toARGB32() & 0xFFFFFF, reason: 'the same ink, only weaker');
  });

  testWidgets('the selected tab is the ink itself', (tester) async {
    await tester.pumpWidget(bar(AppRole.textPrimary));
    expect(tester.widget<TabBar>(find.byType(TabBar)).labelStyle!.color, AppRole.textPrimary);
  });

  // The bar and the band are the same colour in every palette the server derives (header_band = header), so no test can tell one from the other
  // and none is asked for; the page and the card are different colours, and each of them is held here.
  forEveryIdentity('whatever the ink, the tabs that are not selected read 4.5:1 on every surface the ink reads on in full', (tester, identity, look) async {
    final roles = ColorManager.role;
    final surfaces = {'page': roles.background, 'card': roles.card, 'bar': roles.header, 'band': roles.headerBand};
    final unread = <String>[];
    for (var v = 0; v <= 255; v++) {
      final ink = Color.fromARGB(255, v, v, v);
      final idle = ColorManager.fadedInk(ink, over: AppRole.inkSurfaces);
      for (final s in surfaces.entries) {
        if (ColorManager.contrastRatio(ink, s.value) < 4.5) continue;
        final seen = ColorManager.contrastRatio(Color.alphaBlend(idle, s.value), s.value);
        if (seen < 4.5) unread.add('grey $v on the ${s.key}: ${seen.toStringAsFixed(2)}:1 at ${(idle.a * 100).round()}%');
      }
    }
    expect(unread, isEmpty, reason: '$identity, ${look.name}: ${unread.take(5).join('; ')} (${unread.length} in all)');
  });
}

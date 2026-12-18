import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';
import 'identity_roles.dart';

/// Every tab that is not selected, in each of the kit's tab bars, reads 4.5:1 on the surface it is on, for eight identities in both looks:
/// the underline [AppTabBar] on the card and the page, the header tab bar in the header's ink on the bar and the band behind it
/// (`app_header_tab_bar_idle_test.dart` holds the sweep of every grey), and the pill strip, whose plain pill is the bar ink itself.
void main() {
  forEveryIdentity('the underline tab bar: the label that is not selected reads 4.5:1 on the card and on the page', (tester, identity, look) async {
    await tester.pumpWidget(kitHost(const DefaultTabController(length: 2, child: AppTabBar(labels: ['first', 'second']))));
    final idle = tester.widget<TabBar>(find.byType(TabBar)).unselectedLabelColor!;
    expect(idle.a, 1, reason: 'the colour of a tab is the ink itself, not the ink at some alpha ($identity, ${look.name})');
    for (final (name, under) in [('page', ColorManager.scaffoldBg), ('card', AppRole.surface)]) {
      expect(contrast(Color.alphaBlend(idle, under), under), greaterThanOrEqualTo(4.5), reason: 'underline tab on the $name ($identity, ${look.name})');
    }
  });

  forEveryIdentity('the header tab bar: the label that is not selected, in the page ink and in the header ink, reads 4.5:1 on every surface', (tester, identity, look) async {
    final worst = <String>[];
    for (final ink in [AppRole.textPrimary, ColorManager.headerColor, AppRole.onBar]) {
      await tester.pumpWidget(kitHost(DefaultTabController(
        length: 2,
        child: AppHeaderTabBar(color: ink, tabs: const [AppHeaderTab(label: 'first'), AppHeaderTab(label: 'second')]),
      )));
      final idle = tester.widget<TabBar>(find.byType(TabBar)).unselectedLabelStyle!.color!;
      final roles = ColorManager.role;
      for (final (name, under) in [('page', roles.background), ('card', roles.card), ('bar', roles.header), ('band', roles.headerBand)]) {
        if (ColorManager.contrastRatio(ink, under) < 4.5) continue; // an ink is only ever laid on a surface it reads on in full
        final seen = contrast(Color.alphaBlend(idle, under), under);
        if (seen < 4.5) worst.add('$ink on the $name: ${seen.toStringAsFixed(2)}:1');
      }
    }
    expect(worst, isEmpty, reason: '$identity, ${look.name}: ${worst.join('; ')}');
  });

  forEveryIdentity('the pill strip: the plain pill\'s label is the bar ink and reads 4.5:1 on the bar (or on the page when the bar is transparent)', (tester, identity, look) async {
    for (final onPage in [false, true]) {
      final c = AppTabPillColors.current(onPage: onPage);
      expect(contrast(c.ink, c.background), greaterThanOrEqualTo(4.5), reason: 'plain pill, onPage=$onPage ($identity, ${look.name})');
    }
  });
}

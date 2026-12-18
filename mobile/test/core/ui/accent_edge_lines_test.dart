import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';
import 'identity_roles.dart';

/// A line, an indicator, a ring, an arc or a mark that is not text and has no ink on it has to read 3:1 on the surface it is on (WCAG 1.4.11). The brand
/// colour is whatever the buyer typed: a yellow is 1.43:1 on a card and a white 1.0:1, so the underline under the selected tab, the ring of a status not
/// seen, the dot of a radio, a progress bar, a spinner, a dashed frame, the unread mark of a notification were lines that were not there. They are
/// [AppRole.accentEdge] (the panel's `primary_edge`, held at 3:1 on the card and the page). Held here for eight identities in both looks, on the card and
/// on the page, one widget at a time, from the colour the widget really drew.
void main() {
  void reads(Color c, String what, String identity, ThemeChoice look) {
    for (final (name, under) in [('card', AppRole.surface), ('page', ColorManager.scaffoldBg)]) {
      expect(contrast(Color.alphaBlend(c, under), under), greaterThanOrEqualTo(3), reason: '$what on the $name ($identity, ${look.name}): $c on $under');
    }
  }

  Future<void> show(WidgetTester tester, Widget w) => tester.pumpWidget(kitHost(w));

  forEveryIdentity('the colour itself reads 3:1 on the card and on the page', (tester, identity, look) async {
    reads(AppRole.accentEdge, 'accentEdge', identity, look);
  });

  // The panel can send a brand colour with no `primary_edge`: with nothing in force the role is filled from `primary` (PanelRoles.nearest). Every look above
  // carries its own `primary_edge`, which already reads 3:1 on the card, so the page was never what held `accentEdge`; with the brand colour itself as the edge the
  // card passes and the page does not (#C2A3A3 on the light default page is 2.85:1 with the card alone as the surface).
  for (final brand in ['#C2A3A3', '#E0D1D1', '#F5F0F0', '#FFD400']) {
    testWidgets('a brand colour sent with no primary_edge ($brand) still reads 3:1 on the page as well as on the card', (tester) async {
      final noteWas = PanelColors.noteTo;
      addTearDown(() {
        PanelColors.noteTo = noteWas;
        AppThemeMode.setForTest(null);
      });
      PanelColors.noteTo = (_) {};
      final roles = loadIdentities()['default']!;
      final light = {...(roles['light']! as Map<String, Object?>), 'primary': brand}..remove('primary_edge');
      PanelColors.resetForTest();
      PanelColors.install({'light': light, 'dark': roles['dark']});
      AppThemeMode.setForTest(ThemeChoice.light);
      expect(AppRole.primaryEdge.toARGB32(), AppRole.accent.toARGB32(), reason: 'the edge was filled from the brand colour');
      reads(AppRole.accentEdge, 'accentEdge', 'default with primary $brand and no primary_edge', ThemeChoice.light);
    });
  }

  forEveryIdentity('the underline under the selected tab', (tester, identity, look) async {
    await show(tester, const DefaultTabController(length: 2, child: AppTabBar(labels: ['one', 'two'])));
    reads(tester.widget<TabBar>(find.byType(TabBar)).indicatorColor!, 'underline', identity, look);
  });

  forEveryIdentity('the pill under the selected tab reads 3:1 and its label reads 4.5:1 on it', (tester, identity, look) async {
    await show(tester, const DefaultTabController(length: 2, child: AppTabBar(variant: AppTabBarVariant.pill, labels: ['one', 'two'])));
    final bar = tester.widget<TabBar>(find.byType(TabBar));
    final pill = (bar.indicator! as BoxDecoration).color!;
    reads(pill, 'pill', identity, look);
    expect(contrast(bar.labelColor!, pill), greaterThanOrEqualTo(4.5), reason: 'label on the pill ($identity, ${look.name})');
  });

  forEveryIdentity('the ring of a status not seen', (tester, identity, look) async {
    reads(AppAvatarRing.colorOf(AppRingState.unseen)!, 'ring', identity, look);
  });

  forEveryIdentity('the mark of the radio that is selected', (tester, identity, look) async {
    await show(tester, AppRadioRow(label: 'a', selected: true, onTap: () {}));
    reads(tester.widget<Icon>(find.byType(Icon).first).color!, 'radio', identity, look);
  });

  forEveryIdentity('the bar and the arc of a progress', (tester, identity, look) async {
    await show(tester, const Column(children: [AppProgress.linear(value: 0.5), AppProgress.circular(value: 0.5)]));
    reads(tester.widget<LinearProgressIndicator>(find.byType(LinearProgressIndicator)).color!, 'bar', identity, look);
    reads(tester.widget<CircularProgressIndicator>(find.byType(CircularProgressIndicator)).color!, 'arc', identity, look);
  });

  forEveryIdentity('the spinner', (tester, identity, look) async {
    await tester.pumpWidget(kitHost(const AppLoading()));
    await tester.pump();
    final spinner = tester.widget<CircularProgressIndicator>(find.byType(CircularProgressIndicator));
    reads(spinner.valueColor!.value!, 'spinner', identity, look);
  });

  forEveryIdentity('the dashed frame', (tester, identity, look) async {
    await show(tester, const AppDashedBox(width: 100, height: 60));
    final paint = tester.widget<CustomPaint>(find.descendant(of: find.byType(AppDashedBox), matching: find.byType(CustomPaint)).first);
    reads((paint.painter! as dynamic).color as Color, 'dashed frame', identity, look);
  });

  forEveryIdentity('the icon and the mark of an unread notification', (tester, identity, look) async {
    await show(tester, const AppNotificationTile(title: 't', time: 'now', unread: true));
    reads(tester.widget<Icon>(find.byType(Icon).first).color!, 'unread icon', identity, look);
    final mark = tester.widget<Container>(find.byKey(const ValueKey('notification_unread_mark')));
    reads((mark.decoration! as BoxDecoration).color!, 'unread mark', identity, look);
  });

  forEveryIdentity('the border of a reaction that is mine', (tester, identity, look) async {
    await show(tester, const AppReactionChips(reactions: [AppReaction(emoji: 'x', count: 2, mine: true)]));
    final chip = tester.widget<Container>(find.descendant(of: find.byKey(const ValueKey('reaction_x')), matching: find.byType(Container)).first);
    reads(((chip.decoration! as BoxDecoration).border! as Border).top.color, 'reaction border', identity, look);
  });

  forEveryIdentity('the bar of a quoted reply', (tester, identity, look) async {
    await show(tester, const AppMessageReply(text: 'quoted', author: 'a'));
    final bar = tester.widget<Container>(find.byWidgetPredicate((w) => w is Container && w.color != null && w.constraints?.maxWidth == 3));
    reads(bar.color!, 'reply bar', identity, look);
  });

  forEveryIdentity('the part of a voice message that is played', (tester, identity, look) async {
    await show(tester, AppVoicePlayer(playing: false, position: Duration.zero, duration: const Duration(seconds: 10), onToggle: () {}));
    final wave = tester.widget<CustomPaint>(find.descendant(of: find.byKey(const ValueKey('voice_wave')), matching: find.byType(CustomPaint)).first);
    reads((wave.painter! as dynamic).played as Color, 'played wave', identity, look);
  });
}

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';
import 'identity_roles.dart';

/// AppTabKind.onMedia: tabs over a video. No band behind them (onPicture paints a 72% scrim), the dark look's text with a soft shadow, the selected tab
/// bold with a line under it, the rest faded, every colour a role.
const _two = [AppHeaderTab(label: 'first'), AppHeaderTab(label: 'second')];

bool _hasBackground(WidgetTester t) => find.descendant(of: find.byType(DefaultTabController), matching: find.byType(DecoratedBox)).evaluate().any((e) {
      final d = (e.widget as DecoratedBox).decoration;
      return d is BoxDecoration && d.color != null && d.color!.a > 0;
    });

void _expectLine(Decoration d) {
  final line = d as AppTabIndicator;
  expect(line.indicatorWidth, 20.w);
  expect(line.indicatorHeight, 3.h);
  expect(line.radius, 3.h / 2);
  expect(line.indicatorColor, AppRole.fixedDarkText);
  expect(line.shadows!.single.blurRadius, 6);
  expect(line.shadows!.single.offset, const Offset(0, 1));
  expect(line.shadows!.single.color, AppRole.shadow(0.55));
}

void main() {
  testWidgets('onMedia: a soft scrim gradient 120 tall from the top (45% to 0), no solid box, and the shadow is blur 6 offset (0,1) in the scrim role', (tester) async {
    tester.view.physicalSize = const Size(375, 812);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(kitHost(const DefaultTabController(length: 2, child: AppTabBar(kind: AppTabKind.onMedia, labels: ['first', 'second']))));
    final fade = tester.widget<AppTabMediaFade>(find.byType(AppTabMediaFade));
    expect(fade.colors.first, AppRole.shadow(0.45));
    expect(fade.colors.last.a, 0);
    for (var i = 1; i < fade.colors.length; i++) {
      expect(fade.colors[i].a, lessThan(fade.colors[i - 1].a), reason: 'it only gets lighter, so there is no edge');
      expect(fade.colors[i - 1].a - fade.colors[i].a, lessThanOrEqualTo(0.13), reason: 'no step bigger than 13% of the scrim');
    }
    expect(fade.height, 120.h);
    expect(fade.width, 375);
    expect(find.byKey(appTabScrimKey), findsNothing);
    final style = tester.widget<TabBar>(find.byType(TabBar)).labelStyle!;
    expect(style.shadows!.single.blurRadius, 6);
    expect(style.shadows!.single.offset, const Offset(0, 1));
    expect(style.shadows!.single.color, AppRole.shadow(0.55));
  });

  testWidgets('onMedia: the gradient is painted across the whole screen from its top, even when the bar is narrow and low on the page', (tester) async {
    tester.view.physicalSize = const Size(375, 812);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(kitHost(const Padding(
      padding: EdgeInsets.only(top: 300, left: 100, right: 100),
      child: DefaultTabController(length: 2, child: AppTabBar(kind: AppTabKind.onMedia, labels: ['a', 'b'])),
    )));
    // Drawn in the bar's own coordinates: the bar sits at (100, 300), so the screen's top-left corner is (-100, -300) from it.
    final box = tester.renderObject(find.byType(AppTabMediaFade));
    expect(box, paints..rect()..rect(rect: Rect.fromLTWH(-100, -300, 375, 120.h)), reason: "the first rect is the bar own scrim band, then the screen-top gradient");
    expect(tester.getSize(find.byType(AppTabMediaFade)).height, lessThan(60), reason: 'it takes no room of its own: it is the bar');
  });

  testWidgets('onMedia: the line is 4 under the word whatever the tab (a word, an Arabic word, a header tab with a tag)', (tester) async {
    for (final dir in [TextDirection.ltr, TextDirection.rtl]) {
      await tester.pumpWidget(kitHost(const DefaultTabController(length: 2, child: AppTabBar(kind: AppTabKind.onMedia, labels: ['first', 'أتابعهم'])), dir: dir));
      for (final t in tester.widgetList<Tab>(find.byType(Tab))) {
        expect(t.height, closeTo(14.sp * 1.2 + 4.h + 3.h, 0.01), reason: 'word + gap + line, so the line painted at the bottom of the tab is 4 under the word');
      }
    }
    await tester.pumpWidget(kitHost(const DefaultTabController(length: 2, child: AppHeaderTabBar(kind: AppTabKind.onMedia, tabs: [AppHeaderTab(label: 'a', tag: 'New'), AppHeaderTab(label: 'second')]))));
    for (final t in tester.widgetList<Tab>(find.byType(Tab))) {
      expect(t.height, closeTo(18.sp * 1.2 + 4.h + 3.h, 0.01));
    }
  });

  forEveryIdentity('onMedia (AppTabBar): no band, fixed dark text with a shadow, bold selected tab with a line, faded rest', (tester, identity, look) async {
    await tester.pumpWidget(kitHost(const DefaultTabController(length: 2, child: AppTabBar(kind: AppTabKind.onMedia, labels: ['first', 'second']))));
    final bar = tester.widget<TabBar>(find.byType(TabBar));
    expect(find.byKey(appTabScrimKey), findsNothing);
    expect(_hasBackground(tester), isFalse, reason: 'nothing is painted behind the tabs');
    expect(bar.labelColor, AppRole.fixedDarkText, reason: '$identity ${look.name}');
    expect(bar.unselectedLabelColor, AppRole.fixedDarkText.withValues(alpha: 0.9));
    _expectLine(bar.indicator!);
    expect(bar.dividerHeight, 0);
    expect(bar.labelStyle!.fontWeight!.value, greaterThanOrEqualTo(700));
    expect(bar.unselectedLabelStyle!.fontWeight!.value, lessThan(bar.labelStyle!.fontWeight!.value));
    expect(bar.labelStyle!.shadows, isNotEmpty);
    expect(bar.unselectedLabelStyle!.shadows, isNotEmpty);
    for (final s in [...bar.labelStyle!.shadows!, ...bar.unselectedLabelStyle!.shadows!]) {
      expect(s.color.a, lessThan(1), reason: 'a soft shadow, drawn from the scrim role');
    }
  });

  forEveryIdentity('onMedia (AppHeaderTabBar): same, at the page title scale', (tester, identity, look) async {
    await tester.pumpWidget(kitHost(const DefaultTabController(length: 2, child: AppHeaderTabBar(kind: AppTabKind.onMedia, tabs: _two))));
    final bar = tester.widget<TabBar>(find.byType(TabBar));
    expect(find.byKey(appTabScrimKey), findsNothing);
    expect(bar.labelStyle!.color, AppRole.fixedDarkText);
    expect(bar.unselectedLabelStyle!.color, AppRole.fixedDarkText.withValues(alpha: 0.9));
    _expectLine(bar.indicator!);
    expect(bar.labelStyle!.fontWeight!.value, greaterThanOrEqualTo(700));
    expect(bar.labelStyle!.shadows, isNotEmpty);
    expect(_hasBackground(tester), isFalse);
  });

  testWidgets('onPicture is unchanged: it still paints its band', (tester) async {
    await tester.pumpWidget(kitHost(const DefaultTabController(length: 2, child: AppTabBar(kind: AppTabKind.onPicture, labels: ['first', 'second']))));
    expect(find.byKey(appTabScrimKey), findsOneWidget);
  });
}

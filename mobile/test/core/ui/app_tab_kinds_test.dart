import 'package:flutter/rendering.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';
import 'identity_roles.dart';

/// One tab system. Each kind of tab bar has one look, in the panel's primary colour in the form that reads on the surface, for every identity in both looks:
///  - underline: the selected tab is `accentText` (4.5:1 on the page and the card), its line is `accentEdge` (3:1), the rest are `textSecondary` (4.5:1);
///  - pill: the pill is `accentEdge`, the selected label reads on it;
///  - onPicture: the dark look's text for the selected tab and its line, its secondary text for the rest, on a dark photo.
/// The header tab bar is the same underline at the scale of a page title. A bar handed no colour takes none of the screen's.
const _two = [AppHeaderTab(label: 'first'), AppHeaderTab(label: 'second')];

Color _selected(WidgetTester t) => t.widget<TabBar>(find.byType(TabBar)).labelColor!;
Color _idle(WidgetTester t) => t.widget<TabBar>(find.byType(TabBar)).unselectedLabelColor!;

void main() {
  forEveryIdentity('underline: the selected tab and its line are the panel colour, and the rest is secondary', (tester, identity, look) async {
    await tester.pumpWidget(kitHost(const DefaultTabController(length: 2, child: AppTabBar(labels: ['first', 'second']))));
    final bar = tester.widget<TabBar>(find.byType(TabBar));
    expect(bar.labelColor, AppRole.accentText, reason: '$identity ${look.name}');
    expect(bar.indicatorColor, AppRole.accentEdge, reason: '$identity ${look.name}');
    expect(bar.unselectedLabelColor, AppRole.textSecondary);
    final roles = ColorManager.role;
    for (final (name, under) in [('page', roles.background), ('card', roles.card)]) {
      expect(contrast(bar.indicatorColor!, under), greaterThanOrEqualTo(3.0), reason: 'the line on the $name ($identity ${look.name})');
      expect(contrast(bar.labelColor!, under), greaterThanOrEqualTo(4.5), reason: 'the selected tab on the $name ($identity ${look.name})');
      expect(contrast(bar.unselectedLabelColor!, under), greaterThanOrEqualTo(4.5), reason: 'the idle tab on the $name ($identity ${look.name})');
    }
  });

  forEveryIdentity('header: the same colours as the underline, at the size of a page title', (tester, identity, look) async {
    await tester.pumpWidget(kitHost(const DefaultTabController(length: 2, child: AppHeaderTabBar(tabs: _two))));
    final bar = tester.widget<TabBar>(find.byType(TabBar));
    expect(bar.labelStyle!.color, AppRole.accentText, reason: '$identity ${look.name}');
    expect(bar.labelColor, AppRole.accentText, reason: 'what the tab paints, not only its style');
    expect(bar.unselectedLabelStyle!.color, AppRole.textSecondary);
    expect((bar.indicator! as AppTabIndicator).indicatorColor, AppRole.accentEdge);
    expect(bar.labelStyle!.fontSize, 18);
  });

  forEveryIdentity('pill: the pill is the line colour and the selected label reads on it', (tester, identity, look) async {
    await tester.pumpWidget(kitHost(const DefaultTabController(length: 2, child: AppTabBar(kind: AppTabKind.pill, labels: ['first', 'second']))));
    final bar = tester.widget<TabBar>(find.byType(TabBar));
    expect((bar.indicator! as BoxDecoration).color, AppRole.accentEdge, reason: '$identity ${look.name}');
    expect(contrast(bar.labelColor!, AppRole.accentEdge), greaterThanOrEqualTo(3.0), reason: 'the selected label on the pill ($identity ${look.name})');
  });

  forEveryIdentity('onPicture: the dark look text for every label and the line, on the bar own dark band', (tester, identity, look) async {
    await tester.pumpWidget(kitHost(const DefaultTabController(length: 2, child: AppTabBar(kind: AppTabKind.onPicture, labels: ['first', 'second']))));
    final bar = tester.widget<TabBar>(find.byType(TabBar));
    expect(find.byKey(appTabScrimKey), findsOneWidget);
    expect(bar.labelColor, AppRole.fixedDarkText, reason: '$identity ${look.name}');
    expect(bar.indicatorColor, AppRole.fixedDarkText);
    expect(bar.unselectedLabelColor, AppRole.fixedDarkText);
    await tester.pumpWidget(kitHost(const DefaultTabController(length: 2, child: AppHeaderTabBar(kind: AppTabKind.onPicture, tabs: _two))));
    final header = tester.widget<TabBar>(find.byType(TabBar));
    expect(header.labelStyle!.color, AppRole.fixedDarkText);
    expect((header.indicator! as AppTabIndicator).indicatorColor, AppRole.fixedDarkText);
  });

  testWidgets('the old arguments still paint (until the screens that pass them drop them), and the default is the kit\'s without them', (tester) async {
    addTearDown(() => AppThemeMode.setForTest(null));
    AppThemeMode.setForTest(ThemeChoice.light);
    const red = Color(0xFFFF0000);
    // ignore: deprecated_member_use_from_same_package
    await tester.pumpWidget(kitHost(const DefaultTabController(length: 2, child: AppTabBar(labels: ['a', 'b'], activeColor: red, indicatorColor: red))));
    expect(_selected(tester), red);
    await tester.pumpWidget(kitHost(const DefaultTabController(length: 2, child: AppTabBar(labels: ['a', 'b']))));
    expect(_selected(tester), isNot(red));
    expect(_idle(tester), AppRole.textSecondary);
  });

  group('pill never cuts a word', () {
    const english = ['Hourly', 'Daily', 'Weekly', 'Monthly'];
    const arabic = ['كل ساعة', 'يومي', 'أسبوعي', 'شهري'];
    for (final scale in [1.0, 1.6]) {
      for (final (name, words) in [('en', english), ('ar', arabic)]) {
        testWidgets('four pills in 335 dp, $name, text scale $scale', (tester) async {
          addTearDown(() => AppThemeMode.setForTest(null));
          AppThemeMode.setForTest(ThemeChoice.light);
          tester.view.physicalSize = const Size(375, 812);
          tester.view.devicePixelRatio = 1;
          addTearDown(tester.view.reset);
          await tester.pumpWidget(kitHost(MediaQuery(
            data: MediaQueryData(size: const Size(375, 812), textScaler: TextScaler.linear(scale)),
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: 20),
              child: DefaultTabController(length: 4, child: AppTabBar(kind: AppTabKind.pill, labels: words)),
            ),
          )));
          await tester.pump(const Duration(milliseconds: 300));
          final bar = tester.getRect(find.byType(TabBar));
          for (final w in words) {
            final f = find.text(w);
            expect(f, findsOneWidget);
            final p = tester.renderObject<RenderParagraph>(f);
            expect(p.size.width, greaterThanOrEqualTo(p.getMaxIntrinsicWidth(double.infinity) - 0.5), reason: '"$w" is laid out narrower than its own width: its end is cut');
            final r = tester.getRect(f);
            expect(r.left, greaterThanOrEqualTo(bar.left - 0.5), reason: '"$w" starts inside the bar');
            expect(r.right, lessThanOrEqualTo(bar.right + 0.5), reason: '"$w" ends inside the bar');
          }
        });
      }
    }
  });

  group('onPicture reads over any picture', () {
    const scrimKey = ValueKey('tab_on_picture_scrim');
    Color backdrop(WidgetTester t, Color photo) {
      final f = find.byKey(scrimKey);
      if (f.evaluate().isEmpty) return photo;
      final box = t.widget<DecoratedBox>(f);
      return Color.alphaBlend((box.decoration as BoxDecoration).color!, photo);
    }

    for (final (name, photo) in [('white', const Color(0xFFFFFFFF)), ('light grey', const Color(0xFFD0D0D0)), ('pale yellow', const Color(0xFFFFF3B0)), ('black', const Color(0xFF000000))]) {
      forEveryIdentity('AppTabBar over a $name picture: selected 4.5:1, idle 4.5:1, line 3:1', (tester, identity, look) async {
        await tester.pumpWidget(kitHost(ColoredBox(color: photo, child: const DefaultTabController(length: 2, child: AppTabBar(kind: AppTabKind.onPicture, labels: ['a', 'b']))), scaffold: false));
        final bar = tester.widget<TabBar>(find.byType(TabBar));
        final seen = backdrop(tester, photo);
        expect(contrast(bar.labelColor!, seen), greaterThanOrEqualTo(4.5), reason: 'selected ($identity ${look.name})');
        expect(contrast(Color.alphaBlend(bar.unselectedLabelColor!, seen), seen), greaterThanOrEqualTo(4.5), reason: 'idle ($identity ${look.name})');
        expect(contrast(bar.indicatorColor!, seen), greaterThanOrEqualTo(3.0), reason: 'line ($identity ${look.name})');
      });

      forEveryIdentity('AppHeaderTabBar over a $name picture: selected, idle, line', (tester, identity, look) async {
        await tester.pumpWidget(kitHost(ColoredBox(color: photo, child: const DefaultTabController(length: 2, child: AppHeaderTabBar(kind: AppTabKind.onPicture, tabs: _two))), scaffold: false));
        final bar = tester.widget<TabBar>(find.byType(TabBar));
        final seen = backdrop(tester, photo);
        expect(contrast(bar.labelColor!, seen), greaterThanOrEqualTo(4.5), reason: 'selected ($identity ${look.name})');
        expect(contrast(Color.alphaBlend(bar.unselectedLabelColor!, seen), seen), greaterThanOrEqualTo(4.5), reason: 'idle ($identity ${look.name})');
        expect(contrast((bar.indicator! as AppTabIndicator).indicatorColor!, seen), greaterThanOrEqualTo(3.0), reason: 'line ($identity ${look.name})');
      });
    }
  });
}

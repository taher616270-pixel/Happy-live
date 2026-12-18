import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';

const _labels = ['All', 'Groups', 'Unread', 'Favourites', 'Communities', 'Archived'];

Widget _page(TextDirection dir, {TabController? controller}) => kitHost(
      DefaultTabController(
        length: _labels.length,
        child: AppScaffold(
          appBar: AppTabsAppBar(
            controller: controller,
            tabs: [for (var i = 0; i < _labels.length; i++) AppHeaderTab(label: _labels[i], count: i == 2 ? 8 : null)],
            actions: [AppHeaderAction(icon: Icons.search, onPressed: () {}, semanticLabel: 's')],
          ),
          body: const SizedBox(),
        ),
      ),
      dir: dir,
      scaffold: false,
    );

BoxDecoration _deco(WidgetTester t, String label) {
  final box = find.ancestor(of: find.text(label), matching: find.byType(Container)).first;
  return t.widget<Container>(box).decoration! as BoxDecoration;
}

void main() {
  tearDown(() => AppThemeMode.setForTest(null));

  for (final dir in TextDirection.values) {
    forEveryLook('AppTabsAppBar pills: rounded, selected filled, count shown, strip scrolls, icons at the end ($dir)', (tester, look) async {
      await tester.pumpWidget(_page(dir));
      final colors = AppTabPillColors.current();
      // pill shape and selection
      final first = _deco(tester, 'All');
      expect(first.borderRadius, BorderRadius.circular(AppRadius.full));
      expect(first.color, colors.selectedFill);
      expect(_deco(tester, 'Groups').color, ColorManager.transparent);
      // count
      expect(find.text('8'), findsOneWidget);
      // actions at the end
      final icon = tester.getCenter(find.byIcon(Icons.search)).dx;
      expect(dir == TextDirection.ltr ? icon > 200 : icon < 200, isTrue);
      // the strip does not fit: the last pill is off screen until we scroll
      expect(find.text('Archived').hitTestable(), findsNothing);
      await tester.drag(find.byKey(const ValueKey('tab_pills_scroll')), Offset(dir == TextDirection.ltr ? -3000 : 3000, 0));
      await tester.pump();
      expect(find.text('Archived').hitTestable(), findsOneWidget);
      // tapping moves the selection to that pill
      await tester.tap(find.text('Archived'));
      await tester.pumpAndSettle();
      expect(_deco(tester, 'Archived').color, colors.selectedFill);
      expect(_deco(tester, 'All').color, ColorManager.transparent);
    });

    forEveryLook('AppTabsAppBar pills: selected and plain text read 3:1 on their fill ($dir)', (tester, look) async {
      await tester.pumpWidget(_page(dir));
      final c = AppTabPillColors.current();
      expect(contrast(c.selectedInk, Color.alphaBlend(c.selectedFill, c.background)), greaterThanOrEqualTo(3.0));
      expect(contrast(c.ink, c.background), greaterThanOrEqualTo(3.0));
      // the border is a real outline in the plain pill, the accent family in the selected one
      expect(_deco(tester, 'Groups').border, isNotNull);
    });
  }
}

void onPageTests() {
  forEveryLook('AppTabsAppBar onPage: the bar is transparent over the page and the pills and title read on it', (tester, look) async {
    await tester.pumpWidget(kitHost(
      const DefaultTabController(
        length: 2,
        child: AppScaffold(
          appBar: AppTabsAppBar(onPage: true, tabs: [AppHeaderTab(label: 'All'), AppHeaderTab(label: 'Groups')]),
          body: SizedBox(),
        ),
      ),
      scaffold: false,
    ));
    expect(tester.widget<AppBar>(find.byType(AppBar)).backgroundColor!.a, 0);
    final c = AppTabPillColors.current(onPage: true);
    expect(c.ink, AppRole.textPrimary);
    expect(contrast(c.ink, c.background), greaterThanOrEqualTo(4.5));
    expect(contrast(Color.alphaBlend(c.border, c.background), c.background), greaterThanOrEqualTo(3.0));
    expect(contrast(c.selectedInk, Color.alphaBlend(c.selectedFill, c.background)), greaterThanOrEqualTo(3.0));
    final ink = tester.widget<Text>(find.text('Groups')).style!.color!;
    expect(ink, c.ink);
  });
}

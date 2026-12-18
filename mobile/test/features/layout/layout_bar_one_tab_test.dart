import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/nav_tab.dart';
import 'package:general/src/features/layout/view/layout_page.dart';

import '../../core/ui/conversation_kit_helpers.dart';

/// The base has one tab, the menu ("Me"). The bottom bar is a [BottomNavigationBar], which asserts two items at least in debug and profile, so a build
/// with the base alone crashed the shell. A bar is drawn only where there is something to switch to; a lone tab is a page that keeps clear of the
/// gesture area itself.
NavTab _tab(String id, int order) => NavTab(
      id: id,
      order: order,
      labelKey: id,
      pageBuilder: (_) => Text('page $id'),
      iconBuilder: (_, {required active}) => const Icon(Icons.circle),
    );

void main() {
  void phone(WidgetTester tester) {
    tester.view.physicalSize = const Size(375, 812);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
  }

  Widget shell(List<NavTab> tabs, {int index = 0}) => kitHost(
        LayoutShellScaffold(tabs: tabs, index: index, onTap: (_) {}, body: Align(alignment: Alignment.bottomLeft, child: Text('page ${tabs[index].id}'))),
        scaffold: false,
      );

  testWidgets('one tab: no bar, no assertion, and the page is drawn', (tester) async {
    phone(tester);
    await tester.pumpWidget(shell([_tab('menu', 0)]));
    expect(tester.takeException(), isNull);
    expect(find.byType(BottomNavigationBar), findsNothing);
    expect(find.text('page menu'), findsOneWidget);
  });

  testWidgets('one tab: the page keeps clear of the gesture area the bar used to clear', (tester) async {
    phone(tester);
    tester.view.padding = const FakeViewPadding(bottom: 40);
    addTearDown(tester.view.resetPadding);
    await tester.pumpWidget(shell([_tab('menu', 0)]));
    expect(tester.takeException(), isNull);
    final bottomOfPage = tester.getBottomLeft(find.byType(SafeArea)).dy;
    final bottomOfTheText = tester.getBottomLeft(find.text('page menu')).dy;
    expect(bottomOfTheText, lessThanOrEqualTo(bottomOfPage - 40));
  });

  testWidgets('two tabs: the bar is drawn with both, the current one selected, and a tap names the tab', (tester) async {
    phone(tester);
    NavTab? tapped;
    final tabs = [_tab('a', 0), _tab('menu', 100)];
    await tester.pumpWidget(kitHost(
      LayoutShellScaffold(tabs: tabs, index: 1, onTap: (t) => tapped = t, body: const Text('page menu')),
      scaffold: false,
    ));
    expect(tester.takeException(), isNull);
    final bar = tester.widget<BottomNavigationBar>(find.byType(BottomNavigationBar));
    expect(bar.items.length, 2);
    expect(bar.currentIndex, 1);
    await tester.tap(find.text('a'));
    expect(tapped?.id, 'a');
  });
}

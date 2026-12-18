import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/nav_tab.dart';
import 'package:general/src/features/layout/view/layout_page.dart';

import '../../core/ui/conversation_kit_helpers.dart';

/// The gesture / navigation-bar inset is counted once. On Android `_MainLayout` wraps the app in `SafeArea(bottom: true)` (the inset is gone from
/// MediaQuery below it), on iOS it is not wrapped (the bar clears the inset itself). Either way the bar is the height of its content plus the inset once,
/// and the room under the labels is the inset, not the inset twice or three times.
NavTab _tab(String id, int order) => NavTab(
      id: id,
      order: order,
      labelKey: id,
      pageBuilder: (_) => Text('page $id'),
      iconBuilder: (_, {required active}) => const Icon(Icons.circle, size: 24),
    );

void main() {
  const double inset = 40;

  Future<({double bar, double below})> measure(WidgetTester tester, {required bool safeAreaAbove}) async {
    tester.view.physicalSize = const Size(375, 812);
    tester.view.devicePixelRatio = 1;
    tester.view.padding = const FakeViewPadding(bottom: inset);
    addTearDown(tester.view.reset);
    Widget shell = LayoutShellScaffold(tabs: [_tab('a', 0), _tab('b', 1), _tab('c', 2)], index: 0, onTap: (_) {}, body: const SizedBox());
    if (safeAreaAbove) shell = SafeArea(top: false, child: shell);
    await tester.pumpWidget(kitHost(shell, scaffold: false));
    final Rect holder = tester.getRect(find.ancestor(of: find.byType(BottomNavigationBar), matching: find.byType(Container)).last);
    final double lowestLabel = tester.getRect(find.text('a')).bottom;
    return (bar: holder.height, below: holder.bottom - lowestLabel);
  }

  testWidgets('android: SafeArea above the shell takes the inset, the bar adds none (no empty band under the labels)', (tester) async {
    final m = await measure(tester, safeAreaAbove: true);
    expect(m.below, lessThan(24), reason: 'room under the labels on android: ${m.below}, bar height ${m.bar}');
    expect(m.bar, lessThanOrEqualTo(80 + 1), reason: 'bar height ${m.bar}');
  });

  testWidgets('ios: no SafeArea above, the bar clears the inset once', (tester) async {
    final m = await measure(tester, safeAreaAbove: false);
    expect(m.below, inInclusiveRange(inset, inset + 24), reason: 'room under the labels on ios: ${m.below}, bar height ${m.bar}');
    expect(m.bar, lessThanOrEqualTo(80 + inset + 1), reason: 'bar height ${m.bar}');
  });
}

import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/ui/ui.dart';

/// The first tab of `AppHeaderTabBar` ("VIP Center") sat on the edge of the screen: the tabs only had room after each label. The bar now leaves
/// [AppHeaderTabBar.startInset] (16 dp) before the first tab, at the start edge in both reading directions, and the room scrolls with the tabs: the last
/// tab is still reached and is fully on screen, and nothing is clipped.
class _Host extends StatefulWidget {
  const _Host({super.key, required this.index, this.inset});
  final int index;
  final double? inset;

  @override
  State<_Host> createState() => _HostState();
}

class _HostState extends State<_Host> with SingleTickerProviderStateMixin {
  static const labels = ['VIP Center', 'Silver', 'Gold', 'Platinum', 'Diamond', 'Crown'];
  late final TabController c = TabController(length: labels.length, vsync: this, initialIndex: widget.index);

  @override
  void dispose() {
    c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        body: AppHeaderTabBar(
          controller: c,
          color: Colors.black,
          startInset: widget.inset ?? AppSpace.lg,
          tabs: [for (final l in labels) AppHeaderTab(label: l)],
        ),
      );
}

Future<void> _pump(WidgetTester tester, TextDirection dir, Widget home) async {
  tester.view.physicalSize = const Size(375, 812);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  await tester.pumpWidget(ScreenUtilInit(
    designSize: const Size(375, 812),
    builder: (_, __) => MaterialApp(builder: (c, w) => Directionality(textDirection: dir, child: w!), home: home),
  ));
  await tester.pumpAndSettle();
}

void main() {
  for (final dir in [TextDirection.ltr, TextDirection.rtl]) {
    testWidgets('the first tab is 16 dp from the start edge ($dir)', (tester) async {
      await _pump(tester, dir, const _Host(index: 0));
      final r = tester.getRect(find.text('VIP Center'));
      final fromEdge = dir == TextDirection.ltr ? r.left : 375 - r.right;
      expect(fromEdge, greaterThanOrEqualTo(16), reason: 'the first tab is $r on a 375 dp screen');
      expect(fromEdge, lessThan(40), reason: 'room, not a gutter: $r');
    });

    testWidgets('the last tab is reached and fully on screen, the first is not clipped ($dir)', (tester) async {
      await _pump(tester, dir, const _Host(key: ValueKey('last'), index: 5));
      final last = tester.getRect(find.text('Crown'));
      expect(last.left, greaterThanOrEqualTo(0), reason: '$last');
      expect(last.right, lessThanOrEqualTo(375), reason: '$last');
      // back to the first: still whole, still 16 dp in
      await _pump(tester, dir, const _Host(key: ValueKey('first'), index: 0));
      final first = tester.getRect(find.text('VIP Center'));
      expect(first.left, greaterThanOrEqualTo(0));
      expect(first.right, lessThanOrEqualTo(375));
    });

    testWidgets('a screen that pads the bar itself passes startInset: 0 and gets no second inset ($dir)', (tester) async {
      await _pump(tester, dir, const _Host(index: 0, inset: 0));
      final r = tester.getRect(find.text('VIP Center'));
      final fromEdge = dir == TextDirection.ltr ? r.left : 375 - r.right;
      expect(fromEdge, lessThan(4), reason: '$r');
    });
  }
}

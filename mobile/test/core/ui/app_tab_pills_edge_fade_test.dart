import 'package:flutter/rendering.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';

/// kitHost without the debug banner (its red ribbon sits on the strip's top corner and would be measured as ink).
Widget _host(Widget child, TextDirection dir) => ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(
        debugShowCheckedModeBanner: false,
        theme: filledFieldTheme(),
        builder: (c, w) => Directionality(textDirection: dir, child: w!),
        home: Scaffold(body: child),
      ),
    );

const _wide = ['All', 'A rather long label that runs past the edge of the screen', 'Groups', 'Channels', 'Status'];

Widget _strip(TextDirection dir, List<String> labels, {TabController? c}) => _host(
      DefaultTabController(
        length: labels.length,
        child: Align(
          alignment: Alignment.topCenter,
          child: SizedBox(height: 56, child: AppTabPills(controller: c, tabs: [for (final l in labels) AppHeaderTab(label: l)])),
        ),
      ),
      dir,
    );

(bool, bool) _fades(WidgetTester t) {
  final d = t.widget(find.byKey(const ValueKey('tab_pills_fade'))) as dynamic;
  return (d.start as bool, d.end as bool);
}

Finder get _scroll => find.byKey(const ValueKey('tab_pills_scroll'));

void main() {
  for (final dir in TextDirection.values) {
    forEveryLook('AppTabPills fades only the edge that has hidden pills, and follows the direction ($dir)', (tester, look) async {
      final key = GlobalKey();
      await tester.pumpWidget(RepaintBoundary(key: key, child: _strip(dir, _wide)));
      await tester.pump();
      await tester.pump();
      final bool endIsRight = dir == TextDirection.ltr;
      // at rest: pills are hidden past the end edge, so that edge fades out (its outer band is far fainter than the band just inside it)
      expect(_fades(tester), (false, true));
      expect(await _inkAt(tester, key, right: endIsRight, inner: false), lessThan(0.3 * await _inkAt(tester, key, right: endIsRight, inner: true)));
      // scrolled to the far end: the start edge fades and the end edge is clear
      await tester.drag(_scroll, Offset(endIsRight ? -3000 : 3000, 0));
      await tester.pump();
      await tester.pump();
      expect(_fades(tester), (true, false));
      expect(await _inkAt(tester, key, right: !endIsRight, inner: false), lessThan(0.3 * await _inkAt(tester, key, right: !endIsRight, inner: true)));
      // and the end edge is not faded: its last pill is drawn in full
      expect(await _inkAt(tester, key, right: endIsRight, inner: true), greaterThan(0));
    });

    forEveryLook('AppTabPills: selecting a pill that is cut off brings it fully on screen ($dir)', (tester, look) async {
      final labels = ['All', 'Unread', 'Groups', 'Channels', 'Status'];
      await tester.pumpWidget(_host(
        DefaultTabController(
          length: labels.length,
          child: Builder(
            builder: (context) => Align(
              alignment: Alignment.topCenter,
              child: SizedBox(height: 56, child: AppTabPills(tabs: [for (final l in labels) AppHeaderTab(label: l)])),
            ),
          ),
        ),
        dir,
      ));
      await tester.pump();
      final c = DefaultTabController.of(tester.element(find.byType(AppTabPills)));
      c.index = 4;
      await tester.pumpAndSettle();
      final r = tester.getRect(find.text('Status'));
      expect(r.left, greaterThanOrEqualTo(0));
      expect(r.right, lessThanOrEqualTo(375));
      // and the fade then sits on the start edge only
      expect(_fades(tester), (true, false));
    });

    forEveryLook('AppTabPills draws no fade when everything fits ($dir)', (tester, look) async {
      await tester.pumpWidget(_strip(dir, ['All', 'Unread']));
      await tester.pump();
      expect(_fades(tester), (false, false));
    });
  }
}

Future<double> _inkAt(WidgetTester tester, GlobalKey key, {required bool right, required bool inner}) async {
  // Pixel difference from the page colour over a 6 px wide column of the strip, at the outer edge or 30 px inside it.
  final ro = key.currentContext!.findRenderObject()! as RenderRepaintBoundary;
  final image = (await tester.runAsync(() => ro.toImage()))!;
  final bytes = (await tester.runAsync(() => image.toByteData()))!;
  final int w = image.width;
  int sum(int x, int y) {
    final int i = (y * w + x) * 4;
    return bytes.getUint8(i) + bytes.getUint8(i + 1) + bytes.getUint8(i + 2);
  }

  final int bg = sum(w ~/ 2, 100);
  final int x0 = (right ? w - 6 : 0) + (inner ? (right ? -30 : 30) : 0);
  double total = 0;
  for (int x = x0; x < x0 + 6; x++) {
    for (int y = 0; y < 56; y++) {
      total += (sum(x, y) - bg).abs();
    }
  }
  return total;
}

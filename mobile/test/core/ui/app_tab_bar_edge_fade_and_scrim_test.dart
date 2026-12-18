import 'package:flutter/rendering.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';

/// A scrolling AppTabBar (the ranking boards, any underline bar that scrolls) fades the edge that has tabs hidden behind it, 24 dp wide: the end while there are
/// tabs after the last one shown, the start once the bar has moved; each goes at its end; it follows the text direction; the selected tab (brought to the middle)
/// is never under it; a bar whose tabs fit has none. And the onMedia bar carries its own scrim under its rows, so its faded words read 4.5:1 over a white picture.
///
Widget _host(Widget child, TextDirection dir) => ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(
        debugShowCheckedModeBanner: false,
        theme: filledFieldTheme(),
        builder: (c, w) => Directionality(textDirection: dir, child: w!),
        home: Scaffold(body: child),
      ),
    );

const _many = ['Wealth', 'Charm', 'Games', 'Lucky Gift', 'Family', 'CP', 'Agency'];

class _Bars extends StatefulWidget {
  const _Bars({required this.kind, required this.labels, required this.onController});
  final AppTabKind kind;
  final List<String> labels;
  final void Function(TabController) onController;
  @override
  State<_Bars> createState() => _BarsState();
}

class _BarsState extends State<_Bars> with SingleTickerProviderStateMixin {
  late final TabController c = TabController(length: widget.labels.length, vsync: this);
  @override
  void initState() {
    super.initState();
    widget.onController(c);
  }

  @override
  void dispose() {
    c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => Align(
        alignment: Alignment.topCenter,
        child: AppTabBar(kind: widget.kind, controller: c, isScrollable: true, tabs: [for (final l in widget.labels) Text(l)]),
      );
}

(bool, bool) _fades(WidgetTester t) {
  if (find.byKey(appTabEdgeFadeKey).evaluate().isEmpty) return (false, false);
  final d = t.widget(find.byKey(appTabEdgeFadeKey)) as dynamic;
  return (d.start as bool, d.end as bool);
}

void main() {
  for (final kind in [AppTabKind.underline, AppTabKind.onMedia, AppTabKind.onPicture]) {
    for (final dir in TextDirection.values) {
      forEveryLook('scrolling AppTabBar ${kind.name} ($dir): the fade shows only on the edge with hidden tabs, 24 wide, and never lies on the selected tab', (tester, look) async {
        late TabController c;
        tester.view.physicalSize = const Size(360, 800);
        tester.view.devicePixelRatio = 1;
        addTearDown(tester.view.reset);
        await tester.pumpWidget(_host(_Bars(kind: kind, labels: _many, onController: (x) => c = x), dir));
        await tester.pumpAndSettle();
        expect((tester.widget(find.byKey(appTabEdgeFadeKey)) as dynamic).reach, 24.0);
        expect(_fades(tester), (false, true), reason: 'at rest tabs are hidden past the end only');

        c.animateTo(3);
        await tester.pumpAndSettle();
        expect(_fades(tester), (true, true), reason: 'in the middle both edges have tabs behind them');
        final r = tester.getRect(find.descendant(of: find.byType(TabBar), matching: find.text('Lucky Gift')));
        expect(r.left, greaterThan(24.w), reason: 'the selected tab is clear of the start fade');
        expect(r.right, lessThan(360 - 24.w), reason: 'the selected tab is clear of the end fade');

        c.animateTo(_many.length - 1);
        await tester.pumpAndSettle();
        expect(_fades(tester), (true, false), reason: 'at the end the end fade is gone');

        c.animateTo(0);
        await tester.pumpAndSettle();
        expect(_fades(tester), (false, true), reason: 'back at the start the start fade is gone');
      });

      forEveryLook('AppTabBar ${kind.name} ($dir): tabs that fit have no fade', (tester, look) async {
        late TabController c;
        tester.view.physicalSize = const Size(360, 800);
        tester.view.devicePixelRatio = 1;
        addTearDown(tester.view.reset);
        await tester.pumpWidget(_host(_Bars(kind: kind, labels: const ['Wealth', 'Charm', 'CP'], onController: (x) => c = x), dir));
        await tester.pumpAndSettle();
        expect(_fades(tester), (false, false));
        c.animateTo(2);
        await tester.pumpAndSettle();
        expect(_fades(tester), (false, false));
      });
    }
  }

  for (final dir in TextDirection.values) {
    for (final photo in const [Color(0xFFFFFFFF), Color(0xFF808080), Color(0xFFD0D0D0)]) {
      testWidgets('onMedia ($dir): the scrim under the bar makes the faded words read 4.5:1 over a ${photo.toARGB32().toRadixString(16)} picture, where a toolbar puts the bar', (tester) async {
        tester.view.physicalSize = const Size(360, 800);
        tester.view.devicePixelRatio = 1;
        addTearDown(tester.view.reset);
        final key = GlobalKey();
        await tester.pumpWidget(_host(
          RepaintBoundary(
            key: key,
            child: ColoredBox(
              color: photo,
              child: const Padding(
                padding: EdgeInsets.only(top: 88),
                child: Align(alignment: Alignment.topLeft, child: DefaultTabController(length: 2, child: AppTabBar(kind: AppTabKind.onMedia, isScrollable: true, labels: ['One', 'Two']))),
              ),
            ),
          ),
          dir,
        ));
        await tester.pumpAndSettle();
        final ro = key.currentContext!.findRenderObject()! as RenderRepaintBoundary;
        final image = (await tester.runAsync(() => ro.toImage()))!;
        final bytes = (await tester.runAsync(() => image.toByteData()))!;
        final Rect bar = tester.getRect(find.byType(TabBar));
        // a pixel of the picture under the bar's rows, well clear of any word (the far side of the screen, the middle of the row)
        const int x = 340;
        final int y = bar.center.dy.round();
        final int i = (y * image.width + x) * 4;
        final Color behind = Color.fromARGB(255, bytes.getUint8(i), bytes.getUint8(i + 1), bytes.getUint8(i + 2));
        final Color word = Color.alphaBlend(AppRole.fixedDarkText.withValues(alpha: 0.9), behind);
        double lum(Color c) => c.computeLuminance();
        final double contrast = (lum(word) + 0.05) / (lum(behind) + 0.05);
        expect(contrast, greaterThanOrEqualTo(4.5), reason: 'faded word over the scrim on this picture: $contrast (behind $behind)');
      });
    }
  }

  testWidgets('a style the screen hands in (the gift sheet size 12.5) is still drawn at 12 or more at 320 wide', (tester) async {
    tester.view.physicalSize = const Size(320, 800);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(_host(
      DefaultTabController(
        length: 2,
        child: Builder(
          builder: (context) => AppTabBar(isScrollable: true, labels: const ['Gifts', 'Bag'], activeStyle: context.bodyMedium.size(12.5), inactiveStyle: context.bodyMedium.size(12.5)),
        ),
      ),
      TextDirection.ltr,
    ));
    await tester.pumpAndSettle();
    final bar = tester.widget<TabBar>(find.byType(TabBar));
    expect(bar.labelStyle!.fontSize, greaterThanOrEqualTo(12));
    expect(bar.unselectedLabelStyle!.fontSize, greaterThanOrEqualTo(12));
  });

  for (final dir in TextDirection.values) {
    testWidgets('a bar beside an icon ($dir): the fade is 24 dp wide at the bar edge (not pushed in by where the bar sits) and a whole tab further in stays 100%', (tester) async {
      tester.view.physicalSize = const Size(390, 844);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      final key = GlobalKey();
      await tester.pumpWidget(RepaintBoundary(
        key: key,
        child: _host(
          DefaultTabController(
            length: 6,
            child: Row(children: [
              const SizedBox(width: 12),
              Expanded(
                child: AppTabBar(isScrollable: true, tabs: [for (var i = 0; i < 6; i++) SizedBox(key: ValueKey('t$i'), width: 90, height: 14, child: const ColoredBox(color: Color(0xFF000000)))]),
              ),
              const Icon(Icons.search, size: 40),
            ]),
          ),
          dir,
        ),
      ));
      await tester.pumpAndSettle();
      final bar = tester.getRect(find.byType(TabBar));
      final bool endIsLeft = dir == TextDirection.rtl;
      final double edge = endIsLeft ? bar.left : bar.right;
      final ro = key.currentContext!.findRenderObject()! as RenderRepaintBoundary;
      final image = (await tester.runAsync(() => ro.toImage()))!;
      final bytes = (await tester.runAsync(() => image.toByteData()))!;
      double dark(double x, double y) => 1 - bytes.getUint8(((y.round()) * image.width + x.round()) * 4) / 255;
      final double y = bar.center.dy;
      double inward(double d) => endIsLeft ? edge + d : edge - d;
      // collect the tabs that cover the edge band and those wholly further in
      for (var i = 0; i < 6; i++) {
        final r = tester.getRect(find.byKey(ValueKey('t$i')));
        if (r.right < bar.left || r.left > bar.right) continue;
        final double nearEdge = endIsLeft ? r.left - edge : edge - r.right;
        if (nearEdge >= 24) {
          for (double x = r.left + 1; x < r.right - 1; x += 3) {
            expect(dark(x, y), greaterThan(0.97), reason: 'tab $i is whole and ${nearEdge.toStringAsFixed(1)} dp in from the edge, it must stay 100% at x=$x');
          }
        }
      }
      // the ramp itself: at 2 dp from the edge it is nearly gone, at 26 dp it is solid; both only where a tab is under it
      double? at(double d) {
        final x = inward(d);
        for (var i = 0; i < 6; i++) {
          final r = tester.getRect(find.byKey(ValueKey('t$i')));
          if (x > r.left + 1 && x < r.right - 1 && y > r.top && y < r.bottom) return dark(x, y);
        }
        return null;
      }

      final near = at(2);
      final far = at(27);
      expect(near, isNotNull, reason: 'a tab is under the edge band');
      expect(near!, lessThan(0.25), reason: 'at the very edge the tab is faded out');
      expect(far, isNotNull);
      expect(far!, greaterThan(0.97), reason: '24 dp in the tab is solid again, so the fade is 24 and not wider');
    });
  }
}

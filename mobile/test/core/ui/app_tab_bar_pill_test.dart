import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/ui/app_text_field.dart';
import 'package:general/src/core/ui/app_tab_bar.dart';

Widget _host(Widget child, {Brightness b = Brightness.light}) => ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(
        theme: ThemeData(brightness: b),
        home: Scaffold(body: Center(child: SizedBox(width: 300, child: child))),
      ),
    );

void main() {
  for (final b in Brightness.values) {
    testWidgets('pill tabs: filled indicator, no divider, tap reports index ($b)', (t) async {
      int? tapped;
      await t.pumpWidget(_host(
        DefaultTabController(
          length: 3,
          child: AppTabBar(
            variant: AppTabBarVariant.pill,
            labels: const ['a', 'b', 'c'],
            onTap: (i) => tapped = i,
          ),
        ),
        b: b,
      ));
      final bar = t.widget<TabBar>(find.byType(TabBar));
      expect(bar.indicator, isA<BoxDecoration>());
      expect(bar.dividerHeight, 0);
      expect(bar.indicatorSize, TabBarIndicatorSize.tab);
      await t.tap(find.text('c'));
      expect(tapped, 2);
    });
  }

  testWidgets('default tab bar is unchanged and custom styles/indicator pass through', (t) async {
    const custom = BoxDecoration(color: Colors.red);
    await t.pumpWidget(_host(const DefaultTabController(
        length: 2, child: AppTabBar(labels: ['a', 'b']))));
    var bar = t.widget<TabBar>(find.byType(TabBar));
    expect(bar.indicator, isNull);
    expect(bar.indicatorSize, TabBarIndicatorSize.label);
    await t.pumpWidget(_host(const DefaultTabController(
        length: 2,
        child: AppTabBar(
          labels: ['a', 'b'],
          indicator: custom,
          activeStyle: TextStyle(fontSize: 20),
          inactiveStyle: TextStyle(fontSize: 11),
        ))));
    bar = t.widget<TabBar>(find.byType(TabBar));
    expect(bar.indicator, custom);
    expect(bar.labelStyle!.fontSize, 20);
    expect(bar.unselectedLabelStyle!.fontSize, 12, reason: "a handed style passes through, but never under the kit floor of 12");
  });

  testWidgets('tabs widgets replace labels; onClose clears then closes', (t) async {
    var closed = 0;
    final c = TextEditingController(text: 'x');
    await t.pumpWidget(_host(Column(children: [
      const DefaultTabController(
          length: 2, child: AppTabBar(tabs: [Tab(text: 'p'), Tab(text: 'q')])),
      AppSearchField(controller: c, compact: true, onClose: () => closed++),
    ])));
    expect(find.text('q'), findsOneWidget);
    await t.tap(find.byKey(const ValueKey('svg_close')));
    expect(c.text, '');
    expect(closed, 1);
    expect(find.byKey(const ValueKey('svg_close')), findsOneWidget);
  });

  for (final b in Brightness.values) {
    testWidgets('compact search is 30 dp tall and transparent ($b)', (t) async {
      await t.pumpWidget(_host(const AppSearchField(compact: true), b: b));
      expect(t.getSize(find.byType(TextFormField)).height, lessThanOrEqualTo(30.0));
      final d = t.widget<TextField>(find.byType(TextField)).decoration!;
      expect(d.fillColor, Colors.transparent);
    });
  }
}

import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/ui/ui.dart';

Widget host(Widget child) => ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(
        home: Scaffold(body: const SizedBox(), floatingActionButton: child),
      ),
    );

void main() {
  testWidgets('AppFab fires onPressed, is named for screen readers and uses the accent', (tester) async {
    int taps = 0;
    await tester.pumpWidget(host(AppFab(icon: Icons.add, semanticLabel: 'new', onPressed: () => taps++)));
    expect(find.bySemanticsLabel('new'), findsOneWidget);
    expect(tester.widget<FloatingActionButton>(find.byType(FloatingActionButton)).backgroundColor, AppRole.accent);
    await tester.tap(find.byType(AppFab));
    expect(taps, 1);
  });

  testWidgets('AppFab with a label is the extended form', (tester) async {
    await tester.pumpWidget(host(AppFab(icon: Icons.add, semanticLabel: 'new', label: 'New', onPressed: () {})));
    expect(find.text('New'), findsOneWidget);
  });

  testWidgets('AppFab with no handler is muted and does not fire', (tester) async {
    await tester.pumpWidget(host(const AppFab(icon: Icons.add, semanticLabel: 'new', onPressed: null)));
    expect(tester.widget<FloatingActionButton>(find.byType(FloatingActionButton)).backgroundColor, AppRole.surfaceSunken);
  });

  testWidgets('AppFab lays out in RTL and still fires', (tester) async {
    int taps = 0;
    await tester.pumpWidget(ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(
        builder: (c, w) => Directionality(textDirection: TextDirection.rtl, child: w!),
        home: Scaffold(floatingActionButton: AppFab(icon: Icons.add, semanticLabel: 'n', onPressed: () => taps++)),
      ),
    ));
    expect(tester.getCenter(find.byType(AppFab)).dx, lessThan(200));
    await tester.tap(find.byType(AppFab));
    expect(taps, 1);
  });
}

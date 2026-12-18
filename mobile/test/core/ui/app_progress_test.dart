import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/ui/app_progress.dart';

Widget _host(Widget child) => ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(home: Scaffold(body: Center(child: child))),
    );

void main() {
  testWidgets('circular shows the amount it is given, as a percentage', (t) async {
    await t.pumpWidget(_host(const AppProgress.circular(value: 0.64, showPercent: true)));
    expect(find.text('64%'), findsOneWidget);
    expect(t.widget<CircularProgressIndicator>(find.byType(CircularProgressIndicator)).value, 0.64);
  });

  testWidgets('linear clamps the value into 0..1', (t) async {
    await t.pumpWidget(_host(const SizedBox(width: 200, child: AppProgress.linear(value: 1.7))));
    expect(t.widget<LinearProgressIndicator>(find.byType(LinearProgressIndicator)).value, 1.0);
  });

  testWidgets('linear takes the height and the track colour it is given, and keeps the defaults otherwise', (t) async {
    await t.pumpWidget(_host(const SizedBox(width: 200, child: AppProgress.linear(value: 0.5, height: 10, backgroundColor: Color(0xFF123456)))));
    var bar = t.widget<LinearProgressIndicator>(find.byType(LinearProgressIndicator));
    expect(bar.minHeight, 10.h);
    expect(bar.backgroundColor, const Color(0xFF123456));
    await t.pumpWidget(_host(const SizedBox(width: 200, child: AppProgress.linear(value: 0.5))));
    bar = t.widget<LinearProgressIndicator>(find.byType(LinearProgressIndicator));
    expect(bar.minHeight, 4.h);
    expect(bar.backgroundColor, isNot(const Color(0xFF123456)));
  });

  testWidgets('circular takes the line width and the track colour it is given, and keeps the defaults otherwise', (t) async {
    await t.pumpWidget(_host(const AppProgress.circular(value: 0.5, lineWidth: 6, trackColor: Color(0xFF654321))));
    var ring = t.widget<CircularProgressIndicator>(find.byType(CircularProgressIndicator));
    expect(ring.strokeWidth, 6);
    expect(ring.backgroundColor, const Color(0xFF654321));
    await t.pumpWidget(_host(const AppProgress.circular(value: 0.5)));
    ring = t.widget<CircularProgressIndicator>(find.byType(CircularProgressIndicator));
    expect(ring.strokeWidth, 2.5);
  });
}

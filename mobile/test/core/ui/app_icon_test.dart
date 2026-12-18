import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/theme/app_theme_mode.dart';
import 'package:general/src/core/ui/ui.dart';

Widget host(Widget child) => ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(home: Scaffold(body: Center(child: child))),
    );

void main() {
  tearDown(() => AppThemeMode.setForTest(null));

  testWidgets('AppIcon takes its size from the scale and its colour from the palette', (tester) async {
    await tester.pumpWidget(host(const AppIcon(Icons.add, size: AppSize.iconSm, tone: AppIconTone.secondary)));
    final icon = tester.widget<Icon>(find.byType(Icon));
    expect(icon.size, AppSize.iconSm.h);
    expect(icon.color, AppRole.textSecondary);
  });

  testWidgets('AppIcon colour follows the theme: dark and light differ for the primary tone', (tester) async {
    AppThemeMode.setForTest(ThemeChoice.dark);
    await tester.pumpWidget(host(const AppIcon(Icons.add)));
    final dark = tester.widget<Icon>(find.byType(Icon)).color;
    AppThemeMode.setForTest(ThemeChoice.light);
    await tester.pumpWidget(host(const AppIcon(Icons.add, key: ValueKey('l'))));
    final light = tester.widget<Icon>(find.byType(Icon)).color;
    expect(dark, isNot(light));
  });

  testWidgets('AppIcon is silent for screen readers unless labelled', (tester) async {
    await tester.pumpWidget(host(const AppIcon(Icons.add)));
    expect(tester.widget<Icon>(find.byType(Icon)).semanticLabel, isNull);
    await tester.pumpWidget(host(const AppIcon(Icons.add, semanticLabel: 'add')));
    expect(find.bySemanticsLabel('add'), findsOneWidget);
  });
}

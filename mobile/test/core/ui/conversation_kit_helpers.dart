import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/ui/panel_colors.dart';
import 'package:general/src/core/theme/app_theme_mode.dart';

/// A purple buyer panel for the light look: the roles the panel changed, over the test fixture's.
const Map<String, String> purpleBrand = {
  'primary': '#6D28D9',
  'secondary': '#6D28D9',
  'header': '#6D28D9',
  'header_band': '#6D28D9',
  'on_header': '#FFFFFF',
  'nav_active': '#6D28D9',
  'text': '#111827',
  'border': '#E5E7EB',
};

/// Same input theme the app ships (a filled field), so a kit field that forgets to switch it off shows a second layer.
ThemeData filledFieldTheme() => ThemeData(
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: const Color(0xFFFF00FF),
        enabledBorder: OutlineInputBorder(borderRadius: BorderRadius.circular(30)),
        border: OutlineInputBorder(borderRadius: BorderRadius.circular(30)),
        focusedBorder: OutlineInputBorder(borderRadius: BorderRadius.circular(30)),
      ),
    );

Widget kitHost(Widget child, {TextDirection dir = TextDirection.ltr, bool scaffold = true, Size size = const Size(375, 812)}) =>
    ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(
        debugShowCheckedModeBanner: false,
        theme: filledFieldTheme(),
        builder: (c, w) => Directionality(textDirection: dir, child: w!),
        home: scaffold ? Scaffold(body: child) : child,
      ),
    );

double contrast(Color a, Color b) {
  final la = a.computeLuminance(), lb = b.computeLuminance();
  final hi = la > lb ? la : lb, lo = la > lb ? lb : la;
  return (hi + 0.05) / (lo + 0.05);
}

/// Runs [body] in light, dark and light-with-purple-brand.
void forEveryLook(String name, Future<void> Function(WidgetTester tester, String look) body) {
  for (final look in ['light', 'dark', 'purple']) {
    testWidgets('$name ($look)', (tester) async {
      addTearDown(() => AppThemeMode.setForTest(null));
      tester.view.physicalSize = const Size(375, 812);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      if (look == 'purple') PanelColors.install({'light': purpleBrand});
      AppThemeMode.setForTest(look == 'dark' ? ThemeChoice.dark : ThemeChoice.light);
      await body(tester, look);
    });
  }
}

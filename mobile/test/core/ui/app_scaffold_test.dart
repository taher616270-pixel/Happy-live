import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/theme/app_theme_mode.dart';
import 'package:general/src/core/ui/ui.dart';

Widget host(Widget child, {TextDirection dir = TextDirection.ltr}) => ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(
        builder: (c, w) => Directionality(textDirection: dir, child: w!),
        home: child,
      ),
    );

Color pageOf(WidgetTester t) => t.widget<Scaffold>(find.byType(Scaffold)).backgroundColor!;

void main() {
  tearDown(() => AppThemeMode.setForTest(null));

  testWidgets('AppScaffold fixedDark is the same dark page in the light and the dark theme', (tester) async {
    AppThemeMode.setForTest(ThemeChoice.light);
    await tester.pumpWidget(host(const AppScaffold(fixedDark: true, title: 't', body: SizedBox())));
    final light = pageOf(tester);
    expect(light, AppRole.fixedDarkBg);
    AppThemeMode.setForTest(ThemeChoice.dark);
    await tester.pumpWidget(host(const AppScaffold(fixedDark: true, title: 't', body: SizedBox(key: ValueKey('b')))));
    expect(pageOf(tester), light);
  });

  testWidgets('AppScaffold fixedDark paints the bar and its title with the fixed dark roles', (tester) async {
    AppThemeMode.setForTest(ThemeChoice.light);
    await tester.pumpWidget(host(const AppScaffold(fixedDark: true, title: 'Title', body: SizedBox())));
    final bar = tester.widget<AppBar>(find.byType(AppBar));
    expect(bar.backgroundColor, AppRole.fixedDarkBg);
    expect(tester.widget<Text>(find.text('Title')).style!.color, AppRole.fixedDarkText);
  });

  testWidgets('AppScaffold without fixedDark follows the theme and differs from the fixed dark page in light', (tester) async {
    AppThemeMode.setForTest(ThemeChoice.light);
    await tester.pumpWidget(host(const AppScaffold(title: 't', body: SizedBox())));
    expect(pageOf(tester), isNot(AppRole.fixedDarkBg));
    expect(tester.widget<Text>(find.text('t')).style!.color, AppRole.onBar);
  });

  testWidgets('AppScaffold: backgroundColor overrides, showAppBar:false hides the bar, actions and slots render', (tester) async {
    await tester.pumpWidget(host(const AppScaffold(showAppBar: false, backgroundColor: Color(0xFF010203), body: Text('x'))));
    expect(find.byType(AppBar), findsNothing);
    expect(pageOf(tester), const Color(0xFF010203));
    await tester.pumpWidget(host(const AppScaffold(
      title: 't',
      actions: [Icon(Icons.share, key: ValueKey('act'))],
      bottomNavigationBar: SizedBox(key: ValueKey('nav'), height: 10),
      body: SizedBox(),
    )));
    expect(find.byKey(const ValueKey('act')), findsOneWidget);
    expect(find.byKey(const ValueKey('nav')), findsOneWidget);
  });

  testWidgets('AppScaffold in RTL puts the bar actions at the left', (tester) async {
    await tester.pumpWidget(host(
      const AppScaffold(title: 't', actions: [Icon(Icons.share, key: ValueKey('act'))], body: SizedBox()),
      dir: TextDirection.rtl,
    ));
    expect(tester.getCenter(find.byKey(const ValueKey('act'))).dx, lessThan(200));
  });

  testWidgets('AppScaffold fixedDark without a bar still asks for light status-bar icons; a themed page does not', (tester) async {
    await tester.pumpWidget(host(const AppScaffold(fixedDark: true, showAppBar: false, body: SizedBox())));
    expect(find.byType(AppBar), findsNothing);
    final region = tester.widget<AnnotatedRegion<SystemUiOverlayStyle>>(
      find.descendant(of: find.byType(AppScaffold), matching: find.byType(AnnotatedRegion<SystemUiOverlayStyle>)).first,
    );
    expect(region.value, SystemUiOverlayStyle.light);
    await tester.pumpWidget(host(const AppScaffold(showAppBar: false, body: SizedBox(key: ValueKey('t')))));
    expect(
      tester.widgetList(find.descendant(of: find.byType(AppScaffold), matching: find.byWidgetPredicate((w) => w is AnnotatedRegion<SystemUiOverlayStyle> && w.value == SystemUiOverlayStyle.light))),
      isEmpty,
    );
  });
}

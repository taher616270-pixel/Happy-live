// The kit steps a feature can now use instead of a hand-made widget: the text ladder, the chip and the action bar.
import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/theme/app_theme_mode.dart';
import 'package:general/src/core/ui/ui.dart';

Widget host(Widget child) => ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(home: Scaffold(body: Align(alignment: Alignment.bottomLeft, child: child))),
    );

Color chipFill(WidgetTester tester) {
  final box = tester.widget<DecoratedBox>(find.descendant(of: find.byType(AppChip), matching: find.byType(DecoratedBox)).first);
  return (box.decoration as BoxDecoration).color!;
}

Widget rtl(Widget child) => ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(
        builder: (c, w) => Directionality(textDirection: TextDirection.rtl, child: w!),
        home: Scaffold(body: Align(alignment: Alignment.bottomLeft, child: child)),
      ),
    );

void main() {
  tearDown(() => AppThemeMode.setForTest(null));

  testWidgets('AppChip hugs its label and uses the pill radius', (tester) async {
    await tester.pumpWidget(host(const AppChip(label: 'ID: 1234567')));
    expect(tester.getSize(find.byType(AppChip)).width, lessThan(400));
    final box = tester.widget<DecoratedBox>(find.descendant(of: find.byType(AppChip), matching: find.byType(DecoratedBox)).first);
    expect((box.decoration as BoxDecoration).borderRadius, BorderRadius.circular(AppRadius.full));
  });

  testWidgets('AppChip onCover is dark glass with white text', (tester) async {
    await tester.pumpWidget(host(const AppChip(label: 'x', tone: AppChipTone.onCover, icon: Icons.circle)));
    final text = tester.widget<Text>(find.text('x'));
    expect(text.style!.color, const Color(0xFFFFFFFF));
  });

  testWidgets('AppActionBar lays buttons in one row of equal width', (tester) async {
    await tester.pumpWidget(host(AppActionBar(children: [
      AppButton(label: 'One', onPressed: () {}),
      AppButton(label: 'Two', onPressed: () {}),
      AppButton(label: 'Three', onPressed: () {}),
    ])));
    final a = tester.getRect(find.widgetWithText(AppButton, 'One'));
    final b = tester.getRect(find.widgetWithText(AppButton, 'Two'));
    final c = tester.getRect(find.widgetWithText(AppButton, 'Three'));
    expect(a.top, b.top);
    expect(b.top, c.top);
    expect((a.width - b.width).abs(), lessThan(0.5));
    expect((b.width - c.width).abs(), lessThan(0.5));
    expect(a.height, b.height);
  });

  testWidgets('AppText steps descend and carry kit colours', (tester) async {
    late BuildContext ctx;
    await tester.pumpWidget(host(Builder(builder: (c) {
      ctx = c;
      return const SizedBox();
    })));
    final sizes = [AppText.heading(ctx), AppText.title(ctx), AppText.body(ctx), AppText.caption(ctx), AppText.micro(ctx)]
        .map((s) => s.fontSize!)
        .toList();
    expect(sizes, [...sizes]..sort((x, y) => y.compareTo(x)));
    expect(AppText.caption(ctx).color, AppRole.textSecondary);
    expect(AppText.body(ctx).color, AppRole.textPrimary);
  });

  testWidgets('AppChip fills: neutral is the sunken role, accent is the accent role, onCover is the cover scrim', (tester) async {
    await tester.pumpWidget(host(const AppChip(label: 'x')));
    expect(chipFill(tester), AppRole.surfaceSunken);
    await tester.pumpWidget(host(const AppChip(label: 'x', tone: AppChipTone.accent)));
    expect(chipFill(tester), AppRole.accent);
    expect(tester.widget<Text>(find.text('x')).style!.color, AppRole.onAccent);
    await tester.pumpWidget(host(const AppChip(label: 'x', tone: AppChipTone.onCover)));
    expect(chipFill(tester), AppRole.coverScrimStrong);
    final deco = tester.widget<DecoratedBox>(find.descendant(of: find.byType(AppChip), matching: find.byType(DecoratedBox)).first).decoration as BoxDecoration;
    expect((deco.border as Border).top.color, AppRole.coverScrimBorder);
    expect((deco.border as Border).top.width, 1);
  });

  testWidgets('AppChip text is the AppText.micro step', (tester) async {
    await tester.pumpWidget(host(const AppChip(label: 'x')));
    final ctx = tester.element(find.byType(AppChip));
    expect(tester.widget<Text>(find.text('x')).style!.fontSize, AppText.micro(ctx).fontSize);
  });

  testWidgets('dark theme: the chip takes the dark palette roles', (tester) async {
    AppThemeMode.setForTest(ThemeChoice.dark);
    await tester.pumpWidget(host(const AppChip(label: 'x')));
    expect(chipFill(tester), AppRole.surfaceSunken);
    expect(tester.widget<Text>(find.text('x')).style!.color, AppRole.textPrimary);
    AppThemeMode.setForTest(ThemeChoice.light);
    await tester.pumpWidget(host(const AppChip(label: 'x')));
    final light = chipFill(tester);
    AppThemeMode.setForTest(ThemeChoice.dark);
    await tester.pumpWidget(host(const AppChip(label: 'y')));
    expect(chipFill(tester), isNot(light));
  });

  testWidgets('AppActionBar above: the extra row sits over the buttons, full width', (tester) async {
    await tester.pumpWidget(host(AppActionBar(
      above: const SizedBox(key: Key('above'), height: 20, width: double.infinity),
      children: [AppButton(label: 'One', onPressed: () {}), AppButton(label: 'Two', onPressed: () {})],
    )));
    final above = tester.getRect(find.byKey(const Key('above')));
    final one = tester.getRect(find.widgetWithText(AppButton, 'One'));
    expect(above.bottom, lessThanOrEqualTo(one.top));
    expect(above.left, lessThanOrEqualTo(one.left));
    expect(above.right, greaterThanOrEqualTo(tester.getRect(find.widgetWithText(AppButton, 'Two')).right));
  });

  testWidgets('RTL: the bar runs right to left and the chip icon leads on the right', (tester) async {
    await tester.pumpWidget(rtl(AppActionBar(children: [
      AppButton(label: 'One', onPressed: () {}),
      AppButton(label: 'Two', onPressed: () {}),
    ])));
    expect(tester.getRect(find.widgetWithText(AppButton, 'One')).left,
        greaterThan(tester.getRect(find.widgetWithText(AppButton, 'Two')).left));
    await tester.pumpWidget(rtl(const AppChip(label: 'x', icon: Icons.tag)));
    expect(tester.getCenter(find.byIcon(Icons.tag)).dx, greaterThan(tester.getCenter(find.text('x')).dx));
  });
}

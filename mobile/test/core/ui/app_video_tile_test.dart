import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/theme/app_theme_mode.dart';
import 'package:general/src/core/ui/ui.dart';

Widget host(Widget child, {TextDirection dir = TextDirection.ltr}) => ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(
        builder: (c, w) => Directionality(textDirection: dir, child: w!),
        home: Scaffold(body: Center(child: SizedBox(width: 240, child: child))),
      ),
    );

void main() {
  tearDown(() => AppThemeMode.setForTest(null));

  for (final choice in [ThemeChoice.light, ThemeChoice.dark]) {
    testWidgets('AppVideoTile shows the placeholder, the duration, and plays on tap ($choice)', (tester) async {
      AppThemeMode.setForTest(choice);
      int plays = 0;
      await tester.pumpWidget(host(AppVideoTile(duration: const Duration(minutes: 1, seconds: 5), onPlay: () => plays++)));
      final holder = find.byKey(const ValueKey('video_tile_placeholder'));
      expect(holder, findsOneWidget);
      expect(tester.widget<ColoredBox>(holder).color, AppRole.surfaceSunken);
      expect(find.text('1:05'), findsOneWidget);
      await tester.tap(find.byType(AppVideoTile));
      expect(plays, 1);
    });
  }

  testWidgets('AppVideoTile uses the thumbnail and puts the duration at the end in RTL', (tester) async {
    await tester.pumpWidget(host(
      const AppVideoTile(thumbnail: ColoredBox(key: ValueKey('thumb'), color: Colors.red), duration: Duration(seconds: 9)),
      dir: TextDirection.rtl,
    ));
    expect(find.byKey(const ValueKey('thumb')), findsOneWidget);
    expect(find.byKey(const ValueKey('video_tile_placeholder')), findsNothing);
    final tile = tester.getRect(find.byType(AppVideoTile));
    expect(tester.getCenter(find.text('0:09')).dx, lessThan(tile.center.dx));
  });

  testWidgets('AppVideoTile without duration or onPlay draws no pill and is not a button', (tester) async {
    await tester.pumpWidget(host(const AppVideoTile()));
    expect(find.byType(Text), findsNothing);
    await tester.tap(find.byType(AppVideoTile));
  });
}

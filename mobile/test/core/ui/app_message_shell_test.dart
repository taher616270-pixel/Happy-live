import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/theme/app_theme_mode.dart';
import 'package:general/src/core/ui/ui.dart';
import 'package:general/src/core/ui/color_manager.dart';

Widget host(Widget child, {TextDirection dir = TextDirection.ltr}) => ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(
        builder: (c, w) => Directionality(textDirection: dir, child: w!),
        home: Scaffold(body: child),
      ),
    );

Color fillOf(WidgetTester t) => t.widget<Material>(find.descendant(of: find.byType(AppMessageShell), matching: find.byType(Material)).first).color!;

void main() {
  tearDown(() => AppThemeMode.setForTest(null));

  for (final choice in [ThemeChoice.light, ThemeChoice.dark]) {
    testWidgets('AppMessageShell mine uses the accent, theirs the sunken surface ($choice)', (tester) async {
      AppThemeMode.setForTest(choice);
      await tester.pumpWidget(host(const AppMessageShell(mine: true, child: Text('a'))));
      expect(fillOf(tester), AppRole.accent);
      await tester.pumpWidget(host(const AppMessageShell(mine: false, child: Text('b'))));
      expect(fillOf(tester), AppRole.surfaceSunken);
    });
  }

  testWidgets('AppMessageShell sits at the end when mine and flips in RTL', (tester) async {
    await tester.pumpWidget(host(const AppMessageShell(mine: true, child: Text('a'))));
    expect(tester.getCenter(find.text('a')).dx, greaterThan(200));
    await tester.pumpWidget(host(const AppMessageShell(mine: true, child: Text('a')), dir: TextDirection.rtl));
    expect(tester.getCenter(find.text('a')).dx, lessThan(200));
  });

  testWidgets('AppMessageShell shows time, status, reply and reactions; taps reach the callbacks', (tester) async {
    String? reacted;
    int longs = 0;
    await tester.pumpWidget(host(AppMessageShell(
      mine: true,
      time: '10:30',
      status: AppMessageStatus.read,
      replyTo: const Text('quoted'),
      reactions: const [AppReaction(emoji: 'x', count: 2, mine: true)],
      onReactionTap: (e) => reacted = e,
      onLongPress: () => longs++,
      child: const Text('body'),
    )));
    expect(find.text('10:30'), findsOneWidget);
    expect(find.byIcon(Icons.done_all_rounded), findsOneWidget);
    expect(find.text('quoted'), findsOneWidget);
    expect(find.text('x 2'), findsOneWidget);
    await tester.tap(find.byKey(const ValueKey('reaction_x')));
    expect(reacted, 'x');
    await tester.longPress(find.text('body'));
    expect(longs, 1);
  });

  testWidgets('AppMessageShell child inherits the on-accent ink when mine', (tester) async {
    await tester.pumpWidget(host(const AppMessageShell(mine: true, child: Text('a'))));
    expect(DefaultTextStyle.of(tester.element(find.text('a'))).style.color, AppRole.onAccent);
  });

  testWidgets('AppMessageShell padded:false lets the child fill the message', (tester) async {
    await tester.pumpWidget(host(const AppMessageShell(mine: false, padded: false, child: SizedBox(key: ValueKey('c'), width: 100, height: 60))));
    final message = tester.getRect(find.descendant(of: find.byType(AppMessageShell), matching: find.byType(Material)).first);
    expect(tester.getRect(find.byKey(const ValueKey('c'))).width, message.width);
  });

  testWidgets('AppMessageShell corners: the tail is bottom-end when mine, bottom-start when theirs (and flips in RTL)', (tester) async {
    BorderRadiusDirectional radiusOf() {
      final m = tester.widget<Material>(find.descendant(of: find.byType(AppMessageShell), matching: find.byType(Material)).first);
      return (m.shape as RoundedRectangleBorder).borderRadius as BorderRadiusDirectional;
    }

    await tester.pumpWidget(host(const AppMessageShell(mine: true, child: Text('a'))));
    var r = radiusOf();
    expect(r.bottomEnd.x, lessThan(r.bottomStart.x));
    await tester.pumpWidget(host(const AppMessageShell(mine: false, child: Text('a'))));
    r = radiusOf();
    expect(r.bottomStart.x, lessThan(r.bottomEnd.x));
    await tester.pumpWidget(host(const AppMessageShell(mine: true, child: Text('a')), dir: TextDirection.rtl));
    final tail = tester.getTopLeft(find.byType(Material).first);
    expect(tail.dx, lessThan(200));
  });

  testWidgets('AppMessageShell puts the time at the end of the message and ignores status when it is not mine', (tester) async {
    await tester.pumpWidget(host(const AppMessageShell(
      mine: false,
      time: '9:00',
      status: AppMessageStatus.read,
      child: SizedBox(width: 200, height: 20),
    )));
    expect(find.byIcon(Icons.done_all_rounded), findsNothing);
    final box = tester.getRect(find.descendant(of: find.byType(AppMessageShell), matching: find.byType(Material)).first);
    expect(tester.getTopRight(find.text('9:00')).dx, greaterThan(box.right - 40));
  });

  testWidgets('AppMessageShell read is told from delivered by colour', (tester) async {
    Color tick() => tester.widget<Icon>(find.byIcon(Icons.done_all_rounded)).color!;
    await tester.pumpWidget(host(const AppMessageShell(mine: true, status: AppMessageStatus.read, child: Text('a'))));
    final read = tick();
    await tester.pumpWidget(host(const AppMessageShell(mine: true, status: AppMessageStatus.delivered, child: Text('a'))));
    expect(tick(), isNot(read));
  });

  testWidgets('AppReaction glyph is drawn instead of the emoji text, keeps the count and the tap id', (tester) async {
    String? tapped;
    await tester.pumpWidget(host(AppMessageShell(
      mine: false,
      onReactionTap: (e) => tapped = e,
      reactions: const [AppReaction(emoji: 'love', count: 3, glyph: SizedBox(key: ValueKey('glyph'), width: 16, height: 16))],
      child: const Text('a'),
    )));
    expect(find.byKey(const ValueKey('glyph')), findsOneWidget);
    expect(find.text('love'), findsNothing);
    expect(find.text('3'), findsOneWidget);
    await tester.tap(find.byKey(const ValueKey('glyph')));
    expect(tapped, 'love');
  });

  for (final choice in [ThemeChoice.light, ThemeChoice.dark]) {
    for (final mine in [true, false]) {
      testWidgets('AppMessageShell time and ticks are 4.5:1 on the message fill and as big as the time (mine: $mine, $choice)', (tester) async {
        AppThemeMode.setForTest(choice);
        await tester.pumpWidget(host(AppMessageShell(
          mine: mine,
          time: '10:30',
          status: AppMessageStatus.read,
          child: const Text('a'),
        )));
        final fill = mine ? AppRole.accent : AppRole.surfaceSunken;
        final timeStyle = tester.widget<Text>(find.text('10:30')).style!;
        expect(ColorManager.contrastRatio(timeStyle.color!, fill), greaterThanOrEqualTo(4.5));
        expect(timeStyle.fontSize, 12.sp);
        if (mine) {
          for (final s in [AppMessageStatus.sent, AppMessageStatus.delivered, AppMessageStatus.read, AppMessageStatus.failed]) {
            await tester.pumpWidget(host(AppMessageShell(mine: true, time: '1', status: s, child: const Text('a'))));
            final icon = tester.widget<Icon>(find.byType(Icon));
            expect(ColorManager.contrastRatio(icon.color!, fill), greaterThanOrEqualTo(s == AppMessageStatus.read ? 3.0 : 4.5), reason: '$s');
            expect(icon.size, timeStyle.fontSize);
          }
        }
      });
    }
  }

  for (final choice in [ThemeChoice.light, ThemeChoice.dark]) {
    testWidgets('AppMessageShell read tick differs from delivered and clears 3:1 on the sent fill ($choice)', (tester) async {
      AppThemeMode.setForTest(choice);
      Future<Color> tickOf(AppMessageStatus st) async {
        await tester.pumpWidget(host(AppMessageShell(mine: true, status: st, child: const Text('a'))));
        return tester.widget<Icon>(find.byType(Icon)).color!;
      }
      final read = await tickOf(AppMessageStatus.read);
      final delivered = await tickOf(AppMessageStatus.delivered);
      expect(read, isNot(delivered));
      expect(read, AppRole.messageReadTick);
      expect(ColorManager.contrastRatio(read, AppRole.accent), greaterThanOrEqualTo(3.0));
    });
  }
  group('bare', () {
    const card = SizedBox(key: ValueKey('card'), width: 200, height: 60);
    Finder shellMaterial() => find.descendant(of: find.byType(AppMessageShell), matching: find.byType(Material));

    for (final choice in [ThemeChoice.light, ThemeChoice.dark]) {
      testWidgets('draws no bubble: no fill, no ripple, the card as it is ($choice)', (tester) async {
        AppThemeMode.setForTest(choice);
        await tester.pumpWidget(host(const AppMessageShell(mine: true, bare: true, time: '3:36 PM', child: card)));
        expect(shellMaterial(), findsNothing);
        expect(find.descendant(of: find.byType(AppMessageShell), matching: find.byType(InkWell)), findsNothing);
        expect(tester.getSize(find.byKey(const ValueKey('card'))), const Size(200, 60));
        // Time and ticks are read on the page, not on a bubble fill.
        final time = tester.widget<Text>(find.text('3:36 PM')).style!.color!;
        expect(ColorManager.contrastRatio(time, ColorManager.scaffoldBg), greaterThanOrEqualTo(4.5));
      });
    }

    testWidgets('the normal shape is unchanged: the same message with bare off still has its fill and its padding', (tester) async {
      await tester.pumpWidget(host(const AppMessageShell(mine: true, child: card)));
      expect(fillOf(tester), AppRole.accent);
      expect(tester.getSize(find.byType(AppMessageShell)).width, greaterThan(0));
      final padded = tester.getSize(find.byType(Material).last);
      expect(padded.width, 200 + 2 * AppSpace.md.w);
    });

    testWidgets('keeps the side and puts time and ticks under the card on the same side (both directions)', (tester) async {
      for (final dir in [TextDirection.ltr, TextDirection.rtl]) {
        for (final mine in [true, false]) {
          await tester.pumpWidget(host(
            AppMessageShell(mine: mine, bare: true, time: '3:36 PM', status: mine ? AppMessageStatus.read : null, child: card),
            dir: dir,
          ));
          final cardRect = tester.getRect(find.byKey(const ValueKey('card')));
          final timeRect = tester.getRect(find.text('3:36 PM'));
          expect(timeRect.top, greaterThanOrEqualTo(cardRect.bottom), reason: '$dir mine=$mine');
          final atEnd = mine;
          final rightSide = (dir == TextDirection.ltr) == atEnd;
          expect(cardRect.center.dx > 187.5, rightSide, reason: '$dir mine=$mine card side');
          expect(timeRect.center.dx > 187.5, rightSide, reason: '$dir mine=$mine time side');
          // Under the card, on the card's own side: the time is at the card's end edge for mine, its start edge for theirs.
          final atRight = (dir == TextDirection.ltr) == mine;
          final tick = find.byIcon(Icons.done_all_rounded);
          final metaRect = mine ? timeRect.expandToInclude(tester.getRect(tick)) : timeRect;
          expect(atRight ? (metaRect.right - cardRect.right).abs() : (metaRect.left - cardRect.left).abs(), lessThan(1.0), reason: '$dir mine=$mine edge');
        }
      }
    });

    testWidgets('taps and long presses on the card reach the shell callbacks; ticks show for mine', (tester) async {
      var taps = 0, longs = 0;
      await tester.pumpWidget(host(AppMessageShell(
        mine: true,
        bare: true,
        time: '3:36 PM',
        status: AppMessageStatus.read,
        onTap: () => taps++,
        onLongPress: () => longs++,
        child: card,
      )));
      await tester.tap(find.byKey(const ValueKey('card')));
      await tester.longPress(find.byKey(const ValueKey('card')));
      expect(taps, 1);
      expect(longs, 1);
      expect(find.byIcon(Icons.done_all_rounded), findsOneWidget);
    });
  });
}

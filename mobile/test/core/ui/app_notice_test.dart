import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/theme/app_theme_mode.dart';
import 'package:general/src/core/ui/ui.dart';

import 'conversation_kit_helpers.dart';

Future<BuildContext> _host(WidgetTester tester, {TextDirection dir = TextDirection.ltr}) async {
  late BuildContext ctx;
  await tester.pumpWidget(
    kitHost(
      Builder(
        builder: (c) {
          ctx = c;
          return const SizedBox.expand();
        },
      ),
      dir: dir,
    ),
  );
  return ctx;
}

Future<void> _settle(WidgetTester tester) async {
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 300));
}

void main() {
  tearDown(() => AppThemeMode.setForTest(null));

  testWidgets('shows the title, the line and the initials when there is no picture; no tone colour', (tester) async {
    final ctx = await _host(tester);
    AppNotice.show(ctx, title: 'Sara', body: 'are you there?');
    await _settle(tester);

    expect(find.byKey(const ValueKey('app_notice_title')), findsOneWidget);
    expect(find.text('Sara'), findsOneWidget);
    expect(find.text('are you there?'), findsOneWidget);
    expect(find.text('S'), findsOneWidget, reason: 'the letter of the name stands in for the picture');
    expect(find.byKey(const ValueKey('app_notice_count')), findsNothing);
    final card = tester.widget<Container>(find.byKey(const ValueKey('app_notice_card')));
    expect((card.decoration as BoxDecoration).color, AppRole.surface);
    await tester.pump(const Duration(seconds: 6));
  });

  testWidgets('a burst of notices stays one card: the latest text and a +N count', (tester) async {
    final ctx = await _host(tester);
    for (var i = 0; i < 60; i++) {
      AppNotice.show(ctx, title: 'Group', body: 'msg $i');
    }
    await _settle(tester);

    expect(find.byKey(const ValueKey('app_notice_card')), findsOneWidget);
    expect(find.text('msg 59'), findsOneWidget);
    expect(find.text('msg 0'), findsNothing);
    expect(find.text('+59'), findsOneWidget);
    await tester.pump(const Duration(seconds: 6));
  });

  testWidgets('a tap runs the latest onTap once and closes; a swipe up closes without opening', (tester) async {
    final ctx = await _host(tester);
    var first = 0, second = 0;
    AppNotice.show(ctx, title: 'A', body: 'one', onTap: () => first++);
    AppNotice.show(ctx, title: 'B', body: 'two', onTap: () => second++);
    await _settle(tester);
    await tester.tap(find.byKey(const ValueKey('app_notice_card')));
    await _settle(tester);
    expect((first, second), (0, 1));
    expect(find.byKey(const ValueKey('app_notice_card')), findsNothing);

    var opened = 0;
    AppNotice.show(ctx, title: 'C', body: 'three', onTap: () => opened++);
    await _settle(tester);
    await tester.fling(find.byKey(const ValueKey('app_notice_card')), const Offset(0, -120), 800);
    await _settle(tester);
    expect(find.byKey(const ValueKey('app_notice_card')), findsNothing);
    expect(opened, 0);
  });

  testWidgets('closes by itself after a few seconds', (tester) async {
    final ctx = await _host(tester);
    AppNotice.show(ctx, title: 'A', body: 'x');
    await _settle(tester);
    await tester.pump(const Duration(seconds: 5));
    await tester.pump(const Duration(milliseconds: 300));
    expect(find.byKey(const ValueKey('app_notice_card')), findsNothing);
  });

  testWidgets('RTL and a very long text do not overflow', (tester) async {
    tester.view.physicalSize = const Size(375, 812);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    final ctx = await _host(tester, dir: TextDirection.rtl);
    AppNotice.show(ctx, title: 'مجموعة الأصدقاء ' * 12, body: 'محمد: ${'رسالة طويلة جدا ' * 40}');
    await _settle(tester);
    expect(tester.takeException(), isNull);
    final size = tester.getSize(find.byKey(const ValueKey('app_notice_card')));
    expect(size.width, lessThanOrEqualTo(375));
    expect(size.height, lessThan(140));
    await tester.pump(const Duration(seconds: 6));
  });

  testWidgets('empty title and body show nothing', (tester) async {
    final ctx = await _host(tester);
    AppNotice.show(ctx, title: '  ', body: '');
    await _settle(tester);
    expect(find.byKey(const ValueKey('app_notice_card')), findsNothing);
  });

  forEveryLook('title, line and count read 4.5:1 on the card', (tester, look) async {
    final ctx = await _host(tester);
    AppNotice.show(ctx, title: 'Sara', body: 'hello');
    AppNotice.show(ctx, title: 'Sara', body: 'hello again');
    await _settle(tester);
    final card = tester.widget<Container>(find.byKey(const ValueKey('app_notice_card')));
    final bg = (card.decoration as BoxDecoration).color!;
    Color effective(Color c) => Color.alphaBlend(c, bg);
    final title = tester.widget<Text>(find.byKey(const ValueKey('app_notice_title'))).style!.color!;
    final line = tester.widget<Text>(find.byKey(const ValueKey('app_notice_body'))).style!.color!;
    expect(contrast(effective(title), bg), greaterThanOrEqualTo(4.5), reason: look);
    expect(contrast(effective(line), bg), greaterThanOrEqualTo(4.5), reason: look);
    final count = tester.widget<Container>(find.byKey(const ValueKey('app_notice_count')));
    final countBg = (count.decoration as BoxDecoration).color!;
    final countInk = tester.widget<Text>(find.text('+1')).style!.color!;
    expect(contrast(countInk, countBg), greaterThanOrEqualTo(4.5), reason: look);
    await tester.pump(const Duration(seconds: 6));
  });
}

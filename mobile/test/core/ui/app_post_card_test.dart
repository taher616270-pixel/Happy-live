import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/ui/ui.dart';

import 'conversation_kit_helpers.dart';

const _long = 'سطر طويل جدًا يتكرر عشان المنشور يتطوي بعد عدد الأسطر المحدد ويظهر زرار عرض المزيد. '
    'سطر طويل جدًا يتكرر عشان المنشور يتطوي بعد عدد الأسطر المحدد ويظهر زرار عرض المزيد. '
    'سطر طويل جدًا يتكرر عشان المنشور يتطوي بعد عدد الأسطر المحدد ويظهر زرار عرض المزيد. '
    'سطر طويل جدًا يتكرر عشان المنشور يتطوي بعد عدد الأسطر المحدد ويظهر زرار عرض المزيد.';

Widget _post({List<AppTextPart>? body, VoidCallback? onPublisher, String? views = '1.2K'}) => AppPostCard(
      publisherName: 'Channel name',
      publisherLine: 'Channel',
      publisherAvatar: const SizedBox(width: 40, height: 40),
      onPublisherTap: onPublisher,
      media: const AspectRatio(aspectRatio: 1.5, child: ColoredBox(color: Color(0xFF888888))),
      body: body ?? [const AppTextPart(_long)],
      moreLabel: 'More',
      lessLabel: 'Less',
      maxLines: 2,
      time: '10:30',
      viewsLabel: views,
      reactions: const [AppReaction(emoji: 'x', count: 3, mine: true)],
    );

void main() {
  forEveryLook('post card: header, media, folded text, footer, no overflow', (tester, look) async {
    await tester.pumpWidget(kitHost(SingleChildScrollView(child: _post())));
    expect(find.text('Channel name'), findsOneWidget);
    expect(find.byKey(const ValueKey('post_media')), findsOneWidget);
    expect(find.text('More'), findsOneWidget);
    expect(find.text('1.2K'), findsOneWidget);
    expect(find.text('10:30'), findsOneWidget);
    expect(find.text('x 3'), findsOneWidget);
    expect(tester.takeException(), isNull);
    final card = tester.getSize(find.byKey(const ValueKey('post_card')));
    expect(card.width, greaterThan(375 * 0.9));
    final name = tester.widget<Text>(find.text('Channel name'));
    expect(contrast(name.style!.color!, AppRole.surface), greaterThanOrEqualTo(4.5));
    final time = tester.widget<Text>(find.text('10:30'));
    expect(contrast(time.style!.color!, AppRole.surface), greaterThanOrEqualTo(4.5));
  });

  testWidgets('toggle opens and closes; a short text has no toggle', (tester) async {
    tester.view.physicalSize = const Size(375, 812);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(kitHost(SingleChildScrollView(child: _post())));
    final folded = tester.getSize(find.byType(AppExpandableText)).height;
    await tester.tap(find.byKey(const ValueKey('expandable_toggle')));
    await tester.pump();
    expect(find.text('Less'), findsOneWidget);
    expect(tester.getSize(find.byType(AppExpandableText)).height, greaterThan(folded));
    await tester.tap(find.byKey(const ValueKey('expandable_toggle')));
    await tester.pump();
    expect(find.text('More'), findsOneWidget);
    await tester.pumpWidget(kitHost(SingleChildScrollView(child: _post(body: [const AppTextPart('hi')], views: null))));
    expect(find.byKey(const ValueKey('expandable_toggle')).hitTestable(), findsNothing);
    expect(find.byKey(const ValueKey('post_views')), findsNothing);
  });

  testWidgets('RTL: publisher at the right, time at the left; links tap', (tester) async {
    tester.view.physicalSize = const Size(375, 812);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    var opened = 0;
    await tester.pumpWidget(kitHost(
      _post(onPublisher: () => opened++, body: [const AppTextPart('see '), AppTextPart('link', onTap: () => opened += 10)]),
      dir: TextDirection.rtl,
    ));
    expect(tester.getCenter(find.text('Channel name')).dx, greaterThan(187));
    expect(tester.getCenter(find.text('10:30')).dx, lessThan(187));
    await tester.tap(find.text('Channel name'));
    expect(opened, 1);
  });

  testWidgets('AppExpandableText.plain folds by measured lines and keeps the side of the text', (tester) async {
    tester.view.physicalSize = const Size(375, 812);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(kitHost(AppExpandableText.plain(_long, moreLabel: 'More', lessLabel: 'Less', maxLines: 3, textDirection: TextDirection.rtl)));
    expect(find.text('More'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });
  testWidgets('AppExpandableText inside AppMessageShell (IntrinsicWidth): no assertion, folds, toggles; a short text has no toggle', (tester) async {
    tester.view.physicalSize = const Size(375, 812);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(kitHost(Center(
      child: AppMessageShell(mine: false, child: AppExpandableText.plain('word ' * 40, moreLabel: 'More', lessLabel: 'Less', maxLines: 3)),
    )));
    expect(tester.takeException(), isNull);
    final folded = tester.getSize(find.byType(AppExpandableText));
    expect(folded.width, greaterThan(100));
    expect(find.text('More'), findsOneWidget);
    await tester.tap(find.byKey(const ValueKey('expandable_toggle')));
    await tester.pump();
    expect(find.text('Less'), findsOneWidget);
    expect(tester.getSize(find.byType(AppExpandableText)).height, greaterThan(folded.height));
    await tester.pumpWidget(kitHost(Center(
      child: AppMessageShell(mine: false, child: AppExpandableText.plain('hi', moreLabel: 'More', lessLabel: 'Less', maxLines: 3)),
    )));
    expect(tester.takeException(), isNull);
    expect(find.byKey(const ValueKey('expandable_toggle')).hitTestable(), findsNothing);
    expect(tester.getSize(find.byType(AppExpandableText)).width, lessThan(100));
  });
}

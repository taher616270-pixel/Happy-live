import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/theme/app_theme_mode.dart';
import 'package:general/src/core/ui/ui.dart';

import 'conversation_kit_helpers.dart';

void main() {
  tearDown(() => AppThemeMode.setForTest(null));

  forEveryLook('AppMessageShell: sender name on the other side only, in a readable palette colour, reply quote and time render', (tester, look) async {
    int sender = 0;
    await tester.pumpWidget(kitHost(Column(children: [
      AppMessageShell(
        mine: false,
        senderName: 'Sara',
        onSenderTap: () => sender++,
        time: '10:30',
        replyTo: const AppMessageReply(author: 'Me', text: 'quoted'),
        child: const Text('hello'),
      ),
      const AppMessageShell(mine: true, senderName: 'Me', child: Text('mine')),
    ])));
    expect(find.text('Sara'), findsOneWidget);
    expect(find.text('Me'), findsOneWidget); // the quote author only, never the sender of my own message
    expect(find.text('quoted'), findsOneWidget);
    await tester.tap(find.byKey(const ValueKey('message_sender')));
    expect(sender, 1);
    final color = tester.widget<Text>(find.text('Sara')).style!.color!;
    expect(contrast(color, AppRole.surfaceSunken), greaterThanOrEqualTo(3.0));
  });

  for (final dir in TextDirection.values) {
    testWidgets('AppMessageShell holds one direction in $dir: mine at the end, theirs at the start', (tester) async {
      await tester.pumpWidget(kitHost(const Column(children: [
        AppMessageShell(mine: true, child: Text('a')),
        AppMessageShell(mine: false, child: Text('b')),
      ]), dir: dir));
      final a = tester.getCenter(find.text('a')).dx, b = tester.getCenter(find.text('b')).dx;
      expect(dir == TextDirection.ltr ? a > b : a < b, isTrue);
    });
  }
}

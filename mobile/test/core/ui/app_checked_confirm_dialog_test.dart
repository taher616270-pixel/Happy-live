import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/theme/app_theme_mode.dart';
import 'package:general/src/core/ui/ui.dart';

import 'conversation_kit_helpers.dart';

void main() {
  tearDown(() => AppThemeMode.setForTest(null));

  for (final dir in TextDirection.values) {
    forEveryLook('AppCheckedConfirmDialog: explanation, a box and two buttons; the answer carries the box ($dir)', (tester, look) async {
      AppConfirmChoice? answer;
      await tester.pumpWidget(kitHost(
        Builder(
          builder: (context) => TextButton(
            onPressed: () async => answer = await AppCheckedConfirmDialog.show(
              context,
              title: 'Delete the message',
              body: 'It will disappear from this chat.',
              checkboxLabel: 'Also delete for everyone',
              confirmLabel: 'Delete',
              cancelLabel: 'Cancel',
              danger: true,
            ),
            child: const Text('open'),
          ),
        ),
        dir: dir,
      ));
      await tester.tap(find.text('open'));
      await tester.pumpAndSettle();
      expect(find.text('It will disappear from this chat.'), findsOneWidget);
      expect(find.text('Also delete for everyone'), findsOneWidget);
      expect(find.text('Delete'), findsOneWidget);
      expect(find.text('Cancel'), findsOneWidget);
      expect(tester.widget<Checkbox>(find.byType(Checkbox)).value, isFalse);
      await tester.tap(find.text('Also delete for everyone'));
      await tester.pump();
      expect(tester.widget<Checkbox>(find.byType(Checkbox)).value, isTrue);
      await tester.tap(find.text('Delete'));
      await tester.pumpAndSettle();
      expect(answer!.confirmed, isTrue);
      expect(answer!.checked, isTrue);

      await tester.tap(find.text('open'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Cancel'));
      await tester.pumpAndSettle();
      expect(answer!.confirmed, isFalse);
      expect(answer!.checked, isFalse);
    });
  }
}

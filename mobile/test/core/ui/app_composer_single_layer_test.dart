import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/theme/app_theme_mode.dart';
import 'package:general/src/core/ui/ui.dart';

import 'conversation_kit_helpers.dart';

void main() {
  tearDown(() => AppThemeMode.setForTest(null));

  for (final dir in TextDirection.values) {
    forEveryLook('AppComposerBar draws one layer under an app theme with a filled outlined field ($dir)', (tester, look) async {
      await tester.pumpWidget(kitHost(
        Align(alignment: Alignment.bottomCenter, child: AppComposerBar(controller: TextEditingController(), hint: 'Write', onMic: () {})),
        dir: dir,
      ));
      final d = tester.widget<InputDecorator>(find.byType(InputDecorator)).decoration;
      expect(d.filled, isFalse);
      expect(d.enabledBorder, InputBorder.none);
      expect(d.focusedBorder, InputBorder.none);
      // exactly one sunken pill behind the field
      final pills = tester.widgetList<DecoratedBox>(find.descendant(of: find.byType(AppComposerBar), matching: find.byType(DecoratedBox))).where(
        (b) => b.decoration is BoxDecoration && (b.decoration as BoxDecoration).color == AppRole.surfaceSunken,
      );
      expect(pills.length, 1);
    });
  }
}

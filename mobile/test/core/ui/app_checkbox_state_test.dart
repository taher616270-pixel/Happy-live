import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';

void main() {
  forEveryLook('AppCheckbox: unticked is an empty frame, ticked is the accent with a check, under the app theme', (tester, look) async {
    Future<void> show(bool value) => tester.pumpWidget(
          ScreenUtilInit(
            designSize: const Size(375, 812),
            builder: (_, __) => MaterialApp(
              theme: LightTheme.theme,
              home: Scaffold(body: Center(child: AppCheckbox(value: value, onChanged: (_) {}))),
            ),
          ),
        );

    await show(false);
    final off = tester.renderObject(find.byType(Checkbox));
    expect(off, isNot(paints..rrect(color: AppRole.accent)), reason: 'unticked box must not be filled with the accent');
    expect(off, isNot(paints..rrect(color: const Color(0xFF29B68C))), reason: 'nor with the theme teal');
    expect(off, paints..rrect(color: Colors.transparent));
    expect(off, paints..drrect());

    await show(true);
    await tester.pumpAndSettle();
    final on = tester.renderObject(find.byType(Checkbox));
    expect(on, paints..rrect(color: AppRole.accent)..path());
  });
}

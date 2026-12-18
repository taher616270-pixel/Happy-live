import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';

/// The destructive action that sits beside the main one (the BD's Reject next to Accept): the surface, a danger border and the
/// danger ink, so the main action keeps the only fill; its label reads on its surface at 4.5:1 in both looks.
void main() {
  tearDown(() => AppThemeMode.setForTest(null));

  for (final dark in [false, true]) {
    testWidgets('dangerOutline: surface fill, danger border and ink, the label at 4.5:1 (${dark ? 'dark' : 'light'})', (tester) async {
      tester.view.physicalSize = const Size(375, 812);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      AppThemeMode.setForTest(dark ? ThemeChoice.dark : ThemeChoice.light);

      await tester.pumpWidget(kitHost(Center(child: AppButton(label: 'Reject', variant: AppButtonVariant.dangerOutline, onPressed: () {}))));

      final material = tester.widget<Material>(find.descendant(of: find.byType(AppButton), matching: find.byType(Material)).first);
      final label = tester.widget<Text>(find.text('Reject')).style!.color!;
      expect(material.color, AppRole.surface, reason: 'no fill of its own: the main action keeps it');
      expect(label, AppRole.dangerText);
      final side = (material.shape! as RoundedRectangleBorder).side;
      expect(side.color, AppRole.dangerText);
      expect(side.width, greaterThan(0));
      expect(contrast(material.color!, label), greaterThanOrEqualTo(4.5), reason: 'label $label on ${material.color}');
    });
  }
}

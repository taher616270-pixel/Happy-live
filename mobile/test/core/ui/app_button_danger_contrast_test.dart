import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';

/// The label of a danger button reads on its fill at 4.5:1 (WCAG AA for normal text) in every look and for any panel. The dark look's
/// `danger` role is the lighter red that reads as an icon on a dark page, and the white label on it was 4.23:1.
void main() {
  tearDown(() => AppThemeMode.setForTest(null));

  /// A light look whose panel gives a pale red: white on it is 2.8:1, so the button must not take the role as it is.
  const paleDanger = <String, String>{'danger': '#F87171'};

  for (final look in ['light', 'dark', 'pale danger in the light look']) {
    testWidgets('the label of a danger button reads on its fill at 4.5:1 ($look)', (tester) async {
      tester.view.physicalSize = const Size(375, 812);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      if (look.startsWith('pale')) PanelColors.install({'light': paleDanger});
      AppThemeMode.setForTest(look == 'dark' ? ThemeChoice.dark : ThemeChoice.light);

      await tester.pumpWidget(kitHost(Center(child: AppButton(label: 'Delete', variant: AppButtonVariant.danger, onPressed: () {}))));

      final fill = tester.widget<Material>(find.descendant(of: find.byType(AppButton), matching: find.byType(Material)).first).color!;
      final label = tester.widget<Text>(find.text('Delete')).style!.color!;
      expect(contrast(fill, label), greaterThanOrEqualTo(4.5), reason: 'danger button ($look): fill $fill, label $label');
    });
  }

  testWidgets('a danger button that reads already keeps the colour of the panel (light look)', (tester) async {
    tester.view.physicalSize = const Size(375, 812);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    AppThemeMode.setForTest(ThemeChoice.light);

    await tester.pumpWidget(kitHost(Center(child: AppButton(label: 'Delete', variant: AppButtonVariant.danger, onPressed: () {}))));

    final fill = tester.widget<Material>(find.descendant(of: find.byType(AppButton), matching: find.byType(Material)).first).color!;
    expect(fill, AppRole.danger, reason: 'white already reads on the light danger: the panel colour is not touched');
  });
}

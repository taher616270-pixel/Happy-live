import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';
import 'identity_roles.dart';

/// `AppRole.accentText` is the ink of a text the buyer's colour is mixed into: a link, a ghost button. It reads
/// 4.5:1 on every surface a text sits on (the card, the page, a field, the alt and the recessed surface) wherever the text ink itself reads there; an
/// ink made from the text ink cannot be asked to read where the text does not. Held for the 8 identities of `identities.json` and the 8 hostile looks of
/// the server's palette test (`hostile_looks.json`: a loud yellow, text the colour of the page, a white card on a black page, a black card on grey...),
/// each in both looks: 32 looks. (A fixed 45% mix, which was the formula of older branches, is 2.0-2.9:1 on four of the hostile looks and 4.18:1 on the
/// white identity.) `actionInk` (the action of a dialog, which keeps the buyer's colour itself where it reads) is held on the card and the page.
void main() {
  Map<String, Map<String, Object?>> hostile() {
    final raw = jsonDecode(File('test/core/ui/fixtures/hostile_looks.json').readAsStringSync()) as Map<String, Object?>;
    return {for (final e in raw.entries) e.key: e.value! as Map<String, Object?>};
  }

  void install(Map<String, Object?> roles, ThemeChoice look) {
    PanelColors.install({'light': roles['light'], 'dark': roles['dark']});
    AppThemeMode.setForTest(look);
  }

  List<(String, Color)> surfaces() {
    final r = ColorManager.role;
    return [('card', r.card), ('page', r.background), ('field', r.field), ('alt', r.surfaceAlt), ('recessed', AppRole.surfaceSunken)];
  }

  void check(String name, Color ink, String where, {bool cardAndPageOnly = false}) {
    final unread = <String>[];
    for (final (n, s) in surfaces()) {
      if (cardAndPageOnly && n != 'card' && n != 'page') continue;
      if (contrast(ColorManager.textPrimary, s) < 4.5) continue;
      final seen = contrast(ink, s);
      if (seen < 4.5) unread.add('$n ${seen.toStringAsFixed(2)}:1');
    }
    expect(unread, isEmpty, reason: '$name on $where: ${unread.join(', ')} (ink $ink, text ${ColorManager.textPrimary})');
  }

  final looks = <String, Map<String, Object?>>{
    for (final e in loadIdentities().entries) 'identity ${e.key}': e.value,
    for (final e in hostile().entries) 'hostile ${e.key}': e.value,
  };
  for (final entry in looks.entries) {
    for (final look in [ThemeChoice.light, ThemeChoice.dark]) {
      testWidgets('accentText (and actionInk on the card and the page) read 4.5:1 where the text ink does (${entry.key}, ${look.name})', (tester) async {
        addTearDown(() => AppThemeMode.setForTest(null));
        install(entry.value, look);
        check('accentText', AppRole.accentText, '${entry.key} ${look.name}');
        check('actionInk', AppRole.actionInk, '${entry.key} ${look.name}', cardAndPageOnly: true);
      });

      testWidgets('the ghost button label reads 4.5:1 where the text ink does (${entry.key}, ${look.name})', (tester) async {
        addTearDown(() => AppThemeMode.setForTest(null));
        tester.view.physicalSize = const Size(375, 812);
        tester.view.devicePixelRatio = 1;
        addTearDown(tester.view.reset);
        install(entry.value, look);
        await tester.pumpWidget(kitHost(AppButton(label: 'Skip', variant: AppButtonVariant.ghost, onPressed: () {})));
        final ink = tester.widget<Text>(find.text('Skip')).style!.color!;
        check('ghost label', ink, '${entry.key} ${look.name}');
      });
    }
  }

  // A pale brand colour in the light look: the recessed surface (an empty-state disc, a disabled field) is the one that holds `accentText` there. The 32 looks
  // above have the other four surfaces holding first, so they cannot tell if the recessed one is left out of the surfaces the ink is made to read on.
  for (final brand in ['#E0D9D1', '#FAEBEB', '#F5F0F0']) {
    testWidgets('a pale brand colour ($brand) in the light look: accentText reads 4.5:1 on the recessed surface too', (tester) async {
      addTearDown(() => AppThemeMode.setForTest(null));
      final roles = loadIdentities()['default']!;
      install({'light': {...(roles['light']! as Map<String, Object?>), 'primary': brand}, 'dark': roles['dark']}, ThemeChoice.light);
      expect(contrast(ColorManager.textPrimary, AppRole.surfaceSunken), greaterThanOrEqualTo(4.5), reason: 'the text reads on the recessed surface');
      expect(contrast(AppRole.accentText, AppRole.surfaceSunken), greaterThanOrEqualTo(4.5), reason: 'accentText ${AppRole.accentText} on the recessed surface ${AppRole.surfaceSunken}');
      check('accentText', AppRole.accentText, 'default, primary $brand');
    });
  }

  testWidgets('a colour that already reads is mixed as before: the app\'s green keeps its 45% of the brand colour', (tester) async {
    addTearDown(() => AppThemeMode.setForTest(null));
    install(loadIdentities()['default']!, ThemeChoice.light);
    final expected = Color.lerp(ColorManager.textPrimary, AppRole.accent, 0.45)!;
    expect(AppRole.accentText.toARGB32(), expected.toARGB32());
  });
}

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';
import 'identity_roles.dart';

/// A text field that takes its look from the app theme (a plain `TextField`, or `AppTextField.styled` with its defaults) sits on cards, dialogs and
/// sheets all over the app, and the kit's own `AppTextField` is the same field. In the light look the panel's `field` role and its `card` role are
/// both white, and the theme drew the idle border transparent, so on a card the field had no edge at all: the invite-code box of the claim dialog was
/// white on white. Then the edge was the hairline `border` role, 1.38:1 on a white card, and the ring a focused field shows was the colour of the
/// buyer as it is, 1.43:1 for a yellow. What a field has to show now, for each of the eight identities the panel computes (the app's own green,
/// a red, a purple whose header is the brand colour, a yellow, a yellow on cream, a pastel, a white, a dark page in the light look), in both looks:
///
///  * its idle edge is 3:1 on the card it sits on, on its own fill and on the page (the edge of a control, WCAG 1.4.11);
///  * the ring it shows with focus is 3:1 on the same three, and it LOOKS DIFFERENT from the idle edge (ΔE 20 or more in CIELAB): a ring that is the
///    colour of the idle edge, or its twin, shows nothing when the field takes focus.

/// How far the field's edge (its fill, or its border) stands from the surface it sits on: the contrast ratio, 1.0 meaning invisible.
double _edgeContrast(InputDecoration d, Color surface) {
  final fill = d.filled == true ? Color.alphaBlend(d.fillColor ?? surface, surface) : surface;
  final side = d.enabledBorder?.borderSide;
  final border = side == null || side.style == BorderStyle.none ? surface : Color.alphaBlend(side.color, surface);
  return contrast(fill, surface) > contrast(border, surface) ? contrast(fill, surface) : contrast(border, surface);
}

Color _fill(InputDecoration d, Color surface) => d.filled == true ? Color.alphaBlend(d.fillColor ?? surface, surface) : surface;

Widget _onCard(Widget field) => ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(
        theme: LightTheme.theme,
        home: Scaffold(
          backgroundColor: ColorManager.scaffoldBg,
          body: Align(
            alignment: Alignment.topCenter,
            child: Container(width: 300, padding: const EdgeInsets.all(16), color: AppRole.surface, child: field),
          ),
        ),
      ),
    );

InputDecoration _decorationOf(WidgetTester tester) => tester.widget<InputDecorator>(find.byType(InputDecorator)).decoration;

void main() {
  void checkField(String name, Widget Function() field) {
    forEveryIdentity('$name: the idle edge is 3:1 on the card, the field and the page', (tester, identity, look) async {
      await tester.pumpWidget(_onCard(field()));
      final d = _decorationOf(tester);
      final where = '($identity, ${look.name}): fill ${d.fillColor}, border ${d.enabledBorder?.borderSide.color}';
      expect(_edgeContrast(d, AppRole.surface), greaterThanOrEqualTo(3.0), reason: 'the idle edge on a card $where');
      final idle = d.enabledBorder!.borderSide.color;
      expect(contrast(idle, _fill(d, AppRole.surface)), greaterThanOrEqualTo(3.0), reason: 'the idle edge against the field itself $where');
      expect(contrast(idle, ColorManager.scaffoldBg), greaterThanOrEqualTo(3.0), reason: 'the idle edge on the page $where');
    });

    forEveryIdentity('$name: the focus ring is 3:1 on the card, the field and the page, and does not look like the idle edge', (tester, identity, look) async {
      await tester.pumpWidget(_onCard(field()));
      final d = _decorationOf(tester);
      final ring = d.focusedBorder!.borderSide.color;
      final idle = d.enabledBorder!.borderSide.color;
      final where = '($identity, ${look.name}): ring ${ring.toARGB32().toRadixString(16)}, idle ${idle.toARGB32().toRadixString(16)}';
      expect(contrast(ring, AppRole.surface), greaterThanOrEqualTo(3.0), reason: 'the ring on a card $where');
      expect(contrast(ring, _fill(d, AppRole.surface)), greaterThanOrEqualTo(3.0), reason: 'the ring against the field itself $where');
      expect(contrast(ring, ColorManager.scaffoldBg), greaterThanOrEqualTo(3.0), reason: 'the ring on the page $where');
      expect(ColorManager.colorDistance(ring, idle), greaterThanOrEqualTo(20), reason: 'a focused field must look different from one that is not $where');
    });
  }

  checkField('a themed TextField', () => const TextField(decoration: InputDecoration(hintText: 'code')));
  checkField('AppTextField.styled with its defaults', () => AppTextField.styled('code', controller: TextEditingController()));
  checkField('the kit AppTextField', () => const AppTextField(hint: 'code'));

  testWidgets('a field that is off keeps the quiet hairline, which is exempt from the 3:1 of an idle field', (tester) async {
    addTearDown(() => AppThemeMode.setForTest(null));
    AppThemeMode.setForTest(ThemeChoice.light);
    await tester.pumpWidget(_onCard(const AppTextField(hint: 'code', enabled: false)));
    expect(_decorationOf(tester).disabledBorder!.borderSide.color, AppRole.border);
  });
}

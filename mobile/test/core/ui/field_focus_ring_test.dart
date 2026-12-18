import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';
import 'identity_roles.dart';

/// The ring a field shows when it has focus, and its caret, were `AppRole.accent`: the buyer's colour as it is. A pale brand colour has no ring on a white
/// field: 1.43:1 for a yellow, 1.46:1 for a pastel green, 1.00:1 for a white. The ring is now the panel's `primary_edge`, the colour
/// itself when it shows and a deeper tone of it when it does not, which the server guarantees at 3:1 on the page and on the card; the kit holds it
/// to 3:1 on the field itself, and a visible distance from the idle edge, whatever the server sends (`AppRole.focusRing`). The tests below check it for
/// eight identities in both looks, and for a server that sends no ring of its own.
void main() {
  Widget onCard(Widget child) => ScreenUtilInit(
        designSize: const Size(375, 812),
        builder: (_, __) => MaterialApp(
          theme: LightTheme.theme,
          home: Scaffold(
            backgroundColor: ColorManager.scaffoldBg,
            body: Align(
              alignment: Alignment.topCenter,
              child: Container(width: 300, padding: const EdgeInsets.all(16), color: AppRole.surface, child: child),
            ),
          ),
        ),
      );

  InputDecoration decorationOf(WidgetTester tester) => tester.widget<InputDecorator>(find.byType(InputDecorator)).decoration;

  void ringReads(Color ring, InputDecoration d, String what, String identity, ThemeChoice look) {
    final fill = d.filled == true ? Color.alphaBlend(d.fillColor ?? AppRole.surface, AppRole.surface) : AppRole.surface;
    final where = '$what ($identity, ${look.name}): ${ring.toARGB32().toRadixString(16)}';
    expect(contrast(ring, fill), greaterThanOrEqualTo(3.0), reason: 'on the field: $where');
    expect(contrast(ring, AppRole.surface), greaterThanOrEqualTo(3.0), reason: 'on the card: $where');
    expect(contrast(ring, ColorManager.scaffoldBg), greaterThanOrEqualTo(3.0), reason: 'on the page: $where');
  }

  forEveryIdentity('a themed TextField: the focus ring reads 3:1 on the field, the card and the page', (tester, identity, look) async {
    await tester.pumpWidget(onCard(const TextField(decoration: InputDecoration(hintText: 'code'))));
    final d = decorationOf(tester);
    ringReads(d.focusedBorder!.borderSide.color, d, 'ring', identity, look);
  });

  forEveryIdentity('AppTextField: the focus ring reads 3:1 on the field, the card and the page', (tester, identity, look) async {
    await tester.pumpWidget(onCard(const AppTextField(hint: 'code')));
    final d = decorationOf(tester);
    ringReads(d.focusedBorder!.borderSide.color, d, 'ring', identity, look);
  });

  forEveryIdentity('the caret of a themed TextField and of AppTextField reads 3:1 on the field', (tester, identity, look) async {
    await tester.pumpWidget(onCard(const Column(children: [
      TextField(decoration: InputDecoration(hintText: 'themed')),
      AppTextField(hint: 'kit'),
    ])));
    final carets = tester.widgetList<EditableText>(find.byType(EditableText)).map((e) => e.cursorColor).toList();
    expect(carets, hasLength(2));
    for (final caret in carets) {
      expect(contrast(caret, AppRole.surface), greaterThanOrEqualTo(3.0), reason: 'the caret on the card ($identity, ${look.name})');
    }
  });

  testWidgets('the ring is the panel role: moving primary_edge moves the ring and the caret of both fields', (tester) async {
    addTearDown(() => AppThemeMode.setForTest(null));
    AppThemeMode.setForTest(ThemeChoice.light);
    PanelColors.install({'light': {'primary_edge': '#123456'}});
    await tester.pumpWidget(onCard(const Column(children: [
      TextField(decoration: InputDecoration(hintText: 'themed')),
      AppTextField(hint: 'kit'),
    ])));
    final rings = tester.widgetList<InputDecorator>(find.byType(InputDecorator)).map((i) => i.decoration.focusedBorder!.borderSide.color).toList();
    expect(rings, [const Color(0xFF123456), const Color(0xFF123456)]);
    final carets = tester.widgetList<EditableText>(find.byType(EditableText)).map((e) => e.cursorColor).toList();
    expect(carets, [const Color(0xFF123456), const Color(0xFF123456)]);
  });

  testWidgets('a field in error shows the danger ring, not the brand one', (tester) async {
    await tester.pumpWidget(onCard(const AppTextField(errorText: 'No', hint: 'code')));
    expect(decorationOf(tester).focusedBorder!.borderSide.color, AppRole.danger);
  });

  forEveryIdentity('the ring is the panel role itself where it already shows and differs from the idle edge', (tester, identity, look) async {
    final white = identity == 'white' && look == ThemeChoice.light;
    if (white) {
      // A white brand colour in the light look: the server's `primary_edge` is a grey, #909090, the idle edge's twin (#858890, ΔE 6): the ring would not show.
      expect(ColorManager.colorDistance(AppRole.primaryEdge, AppRole.borderStrong), lessThan(20), reason: 'the premise: the role alone does not differ');
      expect(AppRole.focusRing, isNot(AppRole.primaryEdge));
      expect(AppRole.focusRing.computeLuminance(), lessThan(AppRole.primaryEdge.computeLuminance()), reason: 'deeper, over a light card');
      expect(HSLColor.fromColor(AppRole.focusRing).saturation, lessThan(0.05), reason: 'still the colour of a white brand: no hue');
    } else {
      expect(AppRole.focusRing, AppRole.primaryEdge, reason: 'the role already shows: the kit does not touch it ($identity, ${look.name})');
    }
    expect(ColorManager.colorDistance(AppRole.focusRing, AppRole.borderStrong), greaterThanOrEqualTo(20), reason: 'the ring against the idle edge ($identity, ${look.name})');
  });

  forEveryIdentity('a server that sends no ring of its own (primary_edge = primary) still gives a ring that reads', (tester, identity, look) async {
    final roles = loadIdentities()[identity]!;
    final lookRoles = Map<String, Object?>.from(roles[look.name]! as Map);
    lookRoles['primary_edge'] = lookRoles['primary'];
    PanelColors.install({look.name: lookRoles});
    final ring = AppRole.focusRing;
    for (final surface in [AppRole.surface, ColorManager.scaffoldBg, ColorManager.role.field]) {
      expect(contrast(ring, surface), greaterThanOrEqualTo(3.0), reason: 'the ring of a brand colour as it is ($identity, ${look.name}): ${ring.toARGB32().toRadixString(16)}');
    }
    expect(ColorManager.colorDistance(ring, AppRole.borderStrong), greaterThanOrEqualTo(20));
    final brand = HSLColor.fromColor(ColorManager.role.primary);
    if (brand.saturation > 0.2 && brand.lightness > 0.05 && brand.lightness < 0.95) {
      final hueGap = (HSLColor.fromColor(ring).hue - brand.hue).abs();
      expect(hueGap < 2 || hueGap > 358, isTrue, reason: 'a deeper ring is the same colour, not another ($identity, ${look.name})');
    }
  });
}

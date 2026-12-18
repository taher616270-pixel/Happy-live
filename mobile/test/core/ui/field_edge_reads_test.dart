import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';
import 'identity_roles.dart';

/// The idle border of a field is the only edge a white field has on a white card (in the light look the panel's `field` and `card` roles are both
/// white), so it is the edge of a control and has to read 3:1 against what it sits on (WCAG 1.4.11). The hairline `border` role is 1.38:1 in the light
/// look and 1.18:1 in the dark one; `border_strong` is the role the panel keeps for "the edge of a control that has to show against its page"
/// A field that is off keeps the quiet hairline: a disabled control is exempt from the contrast.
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

  void readsOnItsFillAndOnTheCard(InputDecoration d, String identity, ThemeChoice look) {
    final border = d.enabledBorder!.borderSide.color;
    final where = '$identity, ${look.name}: border ${border.toARGB32().toRadixString(16)}';
    final fill = d.filled == true ? Color.alphaBlend(d.fillColor ?? AppRole.surface, AppRole.surface) : AppRole.surface;
    expect(contrast(border, fill), greaterThanOrEqualTo(3.0), reason: 'on its own fill ($where)');
    expect(contrast(border, AppRole.surface), greaterThanOrEqualTo(3.0), reason: 'on the card it sits on ($where)');
  }

  forEveryIdentity('a themed TextField: the idle border reads 3:1 on its fill and on the card', (tester, identity, look) async {
    await tester.pumpWidget(onCard(const TextField(decoration: InputDecoration(hintText: 'code'))));
    readsOnItsFillAndOnTheCard(decorationOf(tester), identity, look);
  });

  forEveryIdentity('AppTextField: the idle border reads 3:1 on its fill and on the card', (tester, identity, look) async {
    await tester.pumpWidget(onCard(const AppTextField(hint: 'code')));
    readsOnItsFillAndOnTheCard(decorationOf(tester), identity, look);
  });

  forEveryIdentity('the compact search field (outlined, no fill): its border reads 3:1 on the card', (tester, identity, look) async {
    await tester.pumpWidget(onCard(const AppSearchField(compact: true)));
    readsOnItsFillAndOnTheCard(decorationOf(tester), identity, look);
  });

  testWidgets('a field that is off keeps the quiet hairline (themed and AppTextField)', (tester) async {
    await tester.pumpWidget(onCard(const TextField(enabled: false, decoration: InputDecoration(hintText: 'code'))));
    expect(decorationOf(tester).border!.borderSide.color, AppRole.border);
    await tester.pumpWidget(onCard(const AppTextField(enabled: false, hint: 'code')));
    expect(decorationOf(tester).disabledBorder!.borderSide.color, AppRole.border);
  });

  testWidgets('a field in error is still the danger colour', (tester) async {
    await tester.pumpWidget(onCard(const AppTextField(errorText: 'No', hint: 'code')));
    expect(decorationOf(tester).errorBorder!.borderSide.color, AppRole.danger);
  });
}

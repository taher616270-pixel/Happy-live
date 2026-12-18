import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';
import 'identity_roles.dart';

/// The number in a count pill (the friend requests badge, the notifications bell, the unseen count of a chat) is white on the danger red, the same pair as the
/// danger button. The ink used to be `onAccent`, the ink of the brand colour, on `danger`: it moved with the buyer's colour and failed in four of six looks
/// (3.12:1 for a yellow cream in the light look, 4.01:1 for a red in the dark one), and the dark yellow cream was never measured.
/// `dangerFill` is the red a little deeper where the white needs it, so the number reads 4.5:1 in every identity in both looks.
void main() {
  ({Color fill, Color ink}) dotOf(WidgetTester tester, String label) {
    final dot = tester.widget<Container>(find.descendant(of: find.byType(AppCountDot), matching: find.byType(Container)).first);
    return (fill: (dot.decoration! as BoxDecoration).color!, ink: tester.widget<Text>(find.text(label)).style!.color!);
  }

  forEveryIdentity('the number in a count pill reads 4.5:1 on the pill', (tester, identity, look) async {
    await tester.pumpWidget(kitHost(const Align(alignment: Alignment.topLeft, child: Column(children: [AppCountDot(count: 7), AppCountDot(count: 120)]))));
    for (final label in ['7', '99+']) {
      final dot = dotOf(tester, label);
      expect(contrast(dot.ink, dot.fill), greaterThanOrEqualTo(4.5),
          reason: '"$label" ($identity, ${look.name}): ink ${dot.ink.toARGB32().toRadixString(16)} on ${dot.fill.toARGB32().toRadixString(16)}');
    }
  });

  forEveryIdentity('the pill stays a red, whatever the buyer picked', (tester, identity, look) async {
    await tester.pumpWidget(kitHost(const Align(alignment: Alignment.topLeft, child: AppCountDot(count: 3))));
    final fill = dotOf(tester, '3').fill;
    final hsl = HSLColor.fromColor(fill);
    expect(hsl.hue < 12 || hsl.hue > 348, isTrue, reason: '$identity, ${look.name}: hue ${hsl.hue.toStringAsFixed(1)}');
  });

  testWidgets('a count of zero draws nothing', (tester) async {
    await tester.pumpWidget(kitHost(const AppCountDot(count: 0)));
    expect(find.byType(Container), findsNothing);
  });
}

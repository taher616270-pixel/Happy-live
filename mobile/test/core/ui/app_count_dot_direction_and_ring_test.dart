import 'package:flutter/rendering.dart' show RenderParagraph;
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';

/// The count pill wrote "+99" on every Arabic page that shows it (the bell, the friend requests, a chat's unseen
/// count, the menu tiles...), and the BD page drew a pill of its own to get "99+" and a ring. Both live in the kit now: the number reads left to right
/// in either direction, and [AppCountDot.ring] is a 2 dp edge of the colour under it; an icon button's count takes the bar's colour.
void main() {
  RenderParagraph paragraph(WidgetTester tester, String text) => tester.renderObject<RenderParagraph>(find.text(text));

  BoxBorder? border(WidgetTester tester) =>
      (tester.widget<Container>(find.descendant(of: find.byType(AppCountDot), matching: find.byType(Container)).first).decoration! as BoxDecoration).border;

  for (final dir in TextDirection.values) {
    testWidgets('"99+" reads left to right on a ${dir.name} page', (tester) async {
      await tester.pumpWidget(kitHost(const Align(alignment: Alignment.topLeft, child: AppCountDot(count: 120)), dir: dir));
      expect(paragraph(tester, '99+').textDirection, TextDirection.ltr, reason: 'on an Arabic page the "+" went to the left: "+99"');
    });
  }

  testWidgets('no ring unless asked; a ring is 2 dp of the colour given', (tester) async {
    await tester.pumpWidget(kitHost(const Align(alignment: Alignment.topLeft, child: AppCountDot(count: 3))));
    expect(border(tester), isNull);

    const under = Color(0xFF123456);
    await tester.pumpWidget(kitHost(const Align(alignment: Alignment.topLeft, child: AppCountDot(count: 3, ring: under))));
    final ring = border(tester)! as Border;
    expect([ring.top.color, ring.top.width, ring.isUniform], [under, AppCountDot.ringWidth, isTrue]);
    expect(AppCountDot.ringWidth, 2);
  });

  testWidgets("an icon button's count is ringed in the bar's colour; over a cover it has no ring", (tester) async {
    await tester.pumpWidget(kitHost(Align(alignment: Alignment.topLeft, child: AppIconButton(icon: Icons.inbox_outlined, semanticLabel: 'Requests', count: 3, onPressed: () {}))));
    final ring = border(tester)! as Border;
    expect(ring.top.color, AppRole.bar);
    expect(ring.top.width, AppCountDot.ringWidth);

    await tester.pumpWidget(
      kitHost(Align(alignment: Alignment.topLeft, child: AppIconButton(icon: Icons.mic, semanticLabel: 'Mic', count: 3, onCover: true, onPressed: () {}))),
    );
    expect(border(tester), isNull, reason: 'a live control over the video keeps its pill as it was');
  });
}

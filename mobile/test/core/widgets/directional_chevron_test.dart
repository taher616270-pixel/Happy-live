import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import '../ui/arrow_direction_helpers.dart';
import '../ui/conversation_kit_helpers.dart';

/// The two chevrons of the kit point the way the reading goes: "back" toward the start side (left in LTR, right in RTL, where the leading
/// action of a bar sits) and "forward" toward the end side (right in LTR, left in RTL, the end of a list row). The glyphs are
/// `matchTextDirection`, so [Icon] mirrors them itself under RTL; the widgets once chose the glyph by direction as well, which mirrored it
/// twice: in Arabic the chevron of every menu row pointed right, at the text (on the owner's phone).
void main() {
  for (final dir in [TextDirection.ltr, TextDirection.rtl]) {
    final rtl = dir == TextDirection.rtl;

    testWidgets('BackChevron is drawn pointing ${rtl ? 'right' : 'left'} (${dir.name})', (tester) async {
      await tester.pumpWidget(kitHost(const BackChevron(), dir: dir));
      final icon = find.descendant(of: find.byType(BackChevron), matching: find.byType(Icon));
      expect(arrowIsDrawnPointingRight(tester, icon), rtl, reason: 'back goes toward the start side: ${rtl ? 'right' : 'left'} in ${dir.name}');
    });

    testWidgets('ForwardChevron is drawn pointing ${rtl ? 'left' : 'right'} (${dir.name})', (tester) async {
      await tester.pumpWidget(kitHost(const ForwardChevron(), dir: dir));
      final icon = find.descendant(of: find.byType(ForwardChevron), matching: find.byType(Icon));
      expect(arrowIsDrawnPointingRight(tester, icon), !rtl, reason: 'forward goes toward the end side: ${rtl ? 'left' : 'right'} in ${dir.name}');
    });

    testWidgets('the chevron at the end of a kit list row sits at the end and points away from the title (${dir.name})', (tester) async {
      tester.view.physicalSize = const Size(375, 812);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      await tester.pumpWidget(kitHost(AppListRow(icon: Icons.lock_outline, title: 'Privacy', onTap: () {}), dir: dir));
      final chevron = find.descendant(of: find.byType(ForwardChevron), matching: find.byType(Icon));
      final title = tester.getCenter(find.text('Privacy')).dx;
      final end = tester.getCenter(chevron).dx;
      expect(rtl ? end < title : end > title, isTrue, reason: 'the chevron is at the end of the row (${dir.name})');
      expect(arrowIsDrawnPointingRight(tester, chevron), !rtl, reason: 'and it points away from the title, toward the edge of the screen');
    });
  }

  testWidgets('size and colour reach the glyph', (tester) async {
    await tester.pumpWidget(kitHost(const Column(children: [BackChevron(size: 20, color: Colors.red), ForwardChevron(size: 12, color: Colors.blue)])));
    final icons = tester.widgetList<Icon>(find.byType(Icon)).toList();
    expect(icons.map((i) => i.size), [20, 12]);
    expect(icons.map((i) => i.color), [Colors.red, Colors.blue]);
  });
}

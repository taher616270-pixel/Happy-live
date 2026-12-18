import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';

void main() {
  for (final icon in [AppSvg.reply, AppSvg.mic, AppSvg.file, AppSvg.video]) {
    testWidgets('${icon.name} loads and draws at the size it is given, in the colour it is given', (tester) async {
      await tester.pumpWidget(kitHost(Center(child: AppSvgIcon(icon, size: 24, color: AppRole.accent))));
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
      final svg = tester.widget<SvgPicture>(find.byType(SvgPicture));
      expect(svg.colorFilter, ColorFilter.mode(AppRole.accent, BlendMode.srcIn));
      expect(tester.getSize(find.byKey(ValueKey('svg_${icon.stem}'))).width, closeTo(24.h, 0.6));
    });
  }

  testWidgets('reply turns round in a right-to-left screen; mic, file and video do not', (tester) async {
    int turns(String file) => tester.widgetList<Transform>(find.descendant(of: find.byKey(ValueKey('svg_$file')), matching: find.byType(Transform))).length;
    Widget row() => const Column(children: [AppSvgIcon(AppSvg.reply), AppSvgIcon(AppSvg.mic), AppSvgIcon(AppSvg.file), AppSvgIcon(AppSvg.video)]);
    await tester.pumpWidget(kitHost(row()));
    final ltr = turns('reply');
    await tester.pumpWidget(kitHost(row(), dir: TextDirection.rtl));
    expect(turns('reply'), ltr + 1);
    for (final f in ['mic', 'file', 'video']) {
      expect(turns(f), turns('mic'), reason: f);
    }
  });
}

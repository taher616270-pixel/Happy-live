import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';

/// The clear X of the search box is a 28 dp disc, as designed (it was 24).
void main() {
  testWidgets('AppSearchField: the clear disc is 28 x 28 once something is typed', (tester) async {
    tester.view.physicalSize = const Size(375, 812);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    final c = TextEditingController(text: 'sara');
    await tester.pumpWidget(kitHost(AppSearchField(controller: c)));
    final disc = find.byWidgetPredicate((w) => w is Container && w.decoration is BoxDecoration && (w.decoration! as BoxDecoration).shape == BoxShape.circle);
    expect(disc, findsOneWidget);
    expect(tester.getSize(disc), const Size(28, 28));
  });
}

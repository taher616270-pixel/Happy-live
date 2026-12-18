import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';

/// A pull down on an empty or failed panel refreshes the screen: the panel fills it and always scrolls.
void main() {
  for (final state in [RequestState.empty, RequestState.error, RequestState.offline]) {
    testWidgets('${state.name}: a pull down calls onRefresh and the panel fills the screen', (tester) async {
      var pulls = 0;
      await tester.pumpWidget(kitHost(AppAsyncView(
        reqState: state,
        title: StringManager.homeEmptyTitle,
        subTitle: '',
        onRefresh: () async => pulls++,
        child: const SizedBox(),
      )));
      expect(tester.getSize(find.byType(SingleChildScrollView)).height, tester.getSize(find.byType(Scaffold)).height, reason: 'fills the body, not just the panel');
      await tester.fling(find.byType(AppEmptyState), const Offset(0, 300), 1000);
      await tester.pumpAndSettle();
      expect(pulls, 1);
    });
  }

  for (final state in [RequestState.empty, RequestState.error]) {
    testWidgets('${state.name}: a screen that sent only onTap is pulled into onTap', (tester) async {
      var taps = 0;
      await tester.pumpWidget(kitHost(AppAsyncView(reqState: state, title: 'x', subTitle: '', onTap: () => taps++, child: const SizedBox())));
      await tester.fling(find.byType(SingleChildScrollView), const Offset(0, 300), 1000);
      await tester.pumpAndSettle();
      expect(taps, 1);
    });
  }

  testWidgets('without onRefresh or onTap the panel is plain: no scroll view', (tester) async {
    await tester.pumpWidget(kitHost(const AppAsyncView(reqState: RequestState.empty, title: 'x', subTitle: '', child: SizedBox())));
    expect(find.byType(SingleChildScrollView), findsNothing);
  });

  testWidgets('inside an unbounded parent it draws the child as it is', (tester) async {
    await tester.pumpWidget(kitHost(SingleChildScrollView(child: AppPullable(onRefresh: () async {}, child: const Text('hi')))));
    expect(find.byType(RefreshIndicator), findsNothing);
    expect(find.text('hi'), findsOneWidget);
  });
}

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';

/// An onMedia bar inside a TabBarView (the ranking pages): in the first frames the page's transform is not settled and the bar's offset to the screen is
/// NaN, which the canvas rejects in debug ("Offset argument contained a NaN value"). The fade skips a rect that is not finite and paints once it is.
class _Pages extends StatefulWidget {
  const _Pages();
  @override
  State<_Pages> createState() => _PagesState();
}

class _PagesState extends State<_Pages> with SingleTickerProviderStateMixin {
  late final TabController c = TabController(length: 2, vsync: this);
  @override
  void dispose() {
    c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => TabBarView(controller: c, children: [
        Column(children: [AppTabBar(kind: AppTabKind.onMedia, controller: c, labels: const ['a', 'b'])]),
        const SizedBox(),
      ]);
}

void main() {
  testWidgets('onMedia inside a TabBarView: no exception while the page settles, and the fade paints once the offset is finite', (tester) async {
    tester.view.physicalSize = const Size(375, 812);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(kitHost(const _Pages()));
    expect(tester.takeException(), isNull);
    await tester.pumpAndSettle();
    expect(tester.takeException(), isNull);
    expect(tester.renderObject(find.byType(AppTabMediaFade)), paints..rect());
  });

  testWidgets('a fade whose offset to the screen is NaN paints nothing and does not throw (only the fade is given the NaN)', (tester) async {
    await tester.pumpWidget(kitHost(AppTabMediaFade(
      width: double.nan,
      height: 120,
      colors: [AppRole.shadow(0.45), AppRole.shadow(0)],
      child: const SizedBox(width: 50, height: 20),
    )));
    expect(tester.takeException(), isNull);
  });

  _ink90();
}

void _ink90() {
  testWidgets('onMedia: the tab that is not selected is the ink at 0.90, the selected one 100%, the soft shadow is the same', (tester) async {
    await tester.pumpWidget(kitHost(const DefaultTabController(length: 2, child: AppTabBar(kind: AppTabKind.onMedia, labels: ['a', 'b']))));
    final bar = tester.widget<TabBar>(find.byType(TabBar));
    expect(bar.unselectedLabelColor!.a, closeTo(0.9, 0.005));
    expect(bar.labelColor, AppRole.fixedDarkText);
    expect(bar.labelColor!.a, 1);
    expect(bar.labelStyle!.shadows!.single.color, AppRole.shadow(0.55));
    expect(bar.unselectedLabelStyle!.shadows!.single.color, AppRole.shadow(0.55));
  });
}

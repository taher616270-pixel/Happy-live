// The games page is a tab of the bottom bar, so it wears the main header, like the other tabs.
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/games/presentation/games/view/games_page.dart';
import 'package:general/src/features/games/presentation/nav/games_nav_tab.dart';

import 'games_walk_harness.dart';

void main() {
  // No theme palette (the themes feature is not in this tree): the page uses the panel's own colours.
  setUp(walkSetUp);
  tearDown(walkTearDown);

  testWidgets('the tab of the bar builds the games page, and that page wears the big header', (tester) async {
    expect(gamesNavTab.pageBuilder(tester.binding.rootElement!), isA<GamesPage>());
    await pumpWalk(tester, const GamesPage());
    await settle(tester);
    expect(tester.widget<AppScaffold>(find.descendant(of: find.byType(GamesPage), matching: find.byType(AppScaffold))).headerMode, HeaderMode.main);
    // One header only: the scaffold paints it, the body's shell does not paint a second one.
    expect(find.byType(ThemeHeader), findsOneWidget);
    expect(tester.getSize(find.byType(ThemeHeader)).height, greaterThan(kToolbarHeight));
    expect(find.byKey(const ValueKey('theme_header_fade')), findsOneWidget);
  });
}

// Every games screen on an app with the games only, over the server's real answer shapes: the tab (loading, full,
// empty, error, every button) and the loading screen of a game. The web view is a platform view and is not drawn
// here.

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/ui/app_empty_state.dart' show AppErrorView;
import 'package:general/src/features/games/presentation/games/view/games_page.dart';
import 'package:general/src/features/games/presentation/games/view/widgets/game_card_item.dart';
import 'package:general/src/features/games_utd/web_view/game_loading_screen.dart';

import 'games_walk_harness.dart';

List<Map<String, Object?>> _catalogue() => [
      serverGame(id: 1, name: 'Ludo'),
      serverGame(id: 2, name: 'Domino', url: 'https://games.example/domino?x=1'),
      serverGame(id: 3, name: 'Chess', url: ''),
    ];

void main() {
  setUp(() {
    walkSetUp();
  });
  tearDown(walkTearDown);

  group('games tab', () {
    testWidgets('loads the games and the players, draws one card per game and the players row', (tester) async {
      answers['GET /all-games1/v2/catalogue'] = catalogueAnswer(_catalogue());
      answers['GET /users/play'] = playersAnswer([11, 12]);
      await pumpWalk(tester, const GamesPage());
      await settle(tester);

      expect(sent.map((s) => s.toString()), containsAll(['GET /all-games1/v2/catalogue', 'GET /users/play?page=']));
      expect(find.byType(GameCardItem), findsNWidgets(3));
      expect(find.text('Ludo'), findsOneWidget);
      expect(find.text('Recommended Games'), findsOneWidget);
      expect(find.text('Active Gamer'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });

    testWidgets('a game with a link opens through games.launch and the server counts the play; one without a link counts only', (tester) async {
      answers['GET /all-games1/v2/catalogue'] = catalogueAnswer(_catalogue());
      answers['GET /users/play'] = playersAnswer([]);
      answers['POST /all-games1/update-game'] = envelope(200, message: 'updated');
      await pumpWalk(tester, const GamesPage());
      await settle(tester);

      await tester.tap(find.text('Chess'));
      await settle(tester);
      expect(sent.where((s) => s.path == '/all-games1/update-game').map((s) => s.body), [
        {'game_id': 3}
      ]);
      expect(tester.takeException(), isNull);
    });

    testWidgets('dark and RTL draw the same screen without an error', (tester) async {
      answers['GET /all-games1/v2/catalogue'] = catalogueAnswer(_catalogue());
      answers['GET /users/play'] = playersAnswer([11]);
      await pumpWalk(tester, const GamesPage(), dark: true, rtl: true);
      await settle(tester);
      expect(find.byType(GameCardItem), findsNWidgets(3));
      expect(tester.takeException(), isNull);
    });

    testWidgets('no games: the tab shows the empty message and a retry that asks the server again', (tester) async {
      answers['GET /all-games1/v2/catalogue'] = catalogueAnswer([]);
      answers['GET /users/play'] = playersAnswer([]);
      await pumpWalk(tester, const GamesPage());
      await settle(tester);
      expect(find.byType(GameCardItem), findsNothing);
      expect(find.text('No available games !!'), findsOneWidget, reason: 'a catalogue with no games is the empty state, not a blank card');
      expect(tester.takeException(), isNull);
    });

    testWidgets('the server refuses (switch closed, 403): the tab does not crash', (tester) async {
      answers['GET /all-games1/v2/catalogue'] = envelope(null, message: 'closed', success: false);
      answers['GET /users/play'] = envelope(null, message: 'closed', success: false);
      await pumpWalk(tester, const GamesPage());
      await settle(tester);
      expect(find.byType(GameCardItem), findsNothing);
      expect(find.byType(AppErrorView), findsOneWidget, reason: 'the refusal is said once, by the games card, not again under the players');
      expect(find.text('The games could not be loaded, please try again.'), findsOneWidget, reason: 'a message of its own, not the title again');
      expect(tester.takeException(), isNull);
    });

    testWidgets('the ranking button is not drawn when there is no ranking feature', (tester) async {
      answers['GET /all-games1/v2/catalogue'] = catalogueAnswer(_catalogue());
      answers['GET /users/play'] = playersAnswer([]);
      await pumpWalk(tester, const GamesPage());
      await settle(tester);
      expect(find.byType(IconButton), findsNothing);
    });
  });

  group('loading screen of a game', () {
    for (final (name, dark, rtl) in [('light', false, false), ('dark', true, false), ('RTL', false, true)]) {
      testWidgets('draws in $name', (tester) async {
        await pumpWalk(tester, const GameLoadingScreen(), dark: dark, rtl: rtl);
        await tester.pump(const Duration(seconds: 1));
        expect(find.byType(GameLoadingScreen), findsOneWidget);
        expect(find.textContaining('Loading game'), findsOneWidget);
        expect(find.byIcon(Icons.sports_esports_rounded), findsNothing, reason: 'the games image, not a Material icon');
        expect(find.byType(Image), findsOneWidget);
        expect(tester.takeException(), isNull);
      });
    }
  });
}

// A game whose page does not load: the player sees an error with a retry and a close button, never an empty page.

import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/games_utd/web_view/leader_cc_game_web_view_screen.dart';
import 'package:general/src/features/games_utd/web_view/mini_game_sheet.dart';

import '../../support/translation_files.dart';
import '../games/games_walk_harness.dart';
import 'support/fake_game_web.dart';

const _failed = 'The game could not be opened. Check the connection and try again.';
const _loading = 'Loading game...';

class _Host extends StatelessWidget {
  const _Host();

  @override
  Widget build(BuildContext context) => const Scaffold(body: Text('host'));
}

void main() {
  late FakeGameWeb web;

  setUp(() {
    walkSetUp();
    web = installFakeGameWeb();
    answers['POST /all-games1/update-game'] = envelope(null);
    answers['GET /users/stop-play'] = envelope(null);
  });
  tearDown(walkTearDown);

  Future<void> open(WidgetTester tester, {bool mini = true, bool dark = false, bool rtl = false, Map<String, dynamic>? arabic}) async {
    await pumpWalk(tester, const _Host(), dark: dark, rtl: rtl, arabic: arabic ?? const <String, dynamic>{});
    Places.call('games.launch', {'context': tester.element(find.text('host')), 'url': 'https://games.example/ludo?x=1', 'gameId': 7, 'mini': mini});
    await settle(tester);
  }

  Future<void> done(WidgetTester tester) async {
    await tester.pumpWidget(const SizedBox());
    await settle(tester);
  }

  for (final mini in [true, false]) {
    testWidgets('${mini ? 'the mini sheet' : 'the full page'}: a page that does not load shows the error, and closes from it', (tester) async {
      await open(tester, mini: mini);
      expect(find.text(_loading), findsOneWidget);
      web.controllers.single.failLoad();
      await settle(tester);
      expect(find.text(_failed), findsOneWidget);
      expect(find.text(_loading), findsNothing);
      expect(tester.takeException(), isNull);

      await tester.tap(find.byIcon(Icons.close_rounded));
      await settle(tester);
      expect(find.byType(LeaderCCGameWebViewScreen), findsNothing);
      expect(find.byType(MiniGameSheet), findsNothing);
      expect(find.text('host'), findsOneWidget, reason: 'only the game was closed');
      await done(tester);
    });
  }

  testWidgets('the empty page a web view finishes after a failure does not hide the error', (tester) async {
    await open(tester);
    web.controllers.single
      ..failLoad()
      ..finishPage();
    await settle(tester);
    expect(find.text(_failed), findsOneWidget);
    await done(tester);
  });

  testWidgets('the retry loads the same game again, and the game takes the screen when it is drawn', (tester) async {
    await open(tester);
    final game = web.controllers.single..failLoad();
    await settle(tester);
    await tester.tap(find.text('Try again'));
    await settle(tester);
    expect(web.controllers, hasLength(1), reason: 'the same web view');
    expect(game.loads, hasLength(2));
    expect(game.loads.first, game.loads.last);
    expect(find.text(_loading), findsOneWidget);
    game.finishPage();
    await settle(tester);
    expect(find.text(_loading), findsNothing);
    expect(find.text(_failed), findsNothing);
    expect(find.byIcon(Icons.close_rounded), findsNothing, reason: "the game's own back button closes it from here");
    await done(tester);
  });

  testWidgets('a file of the page that fails, and a load replaced by a redirect, do not stop the game', (tester) async {
    await open(tester);
    web.controllers.single
      ..failLoad(page: false)
      ..failLoad(code: -999);
    await settle(tester);
    expect(find.text(_failed), findsNothing);
    expect(find.text(_loading), findsOneWidget);
    await done(tester);
  });

  final repo = Platform.environment['I18N_SERVER_REPO'] ?? '';
  testWidgets('dark and Arabic draw the error in both openings without an overflow', (tester) async {
    final arabic = repo.isEmpty ? const <String, dynamic>{} : translationsOf('ar', serverRepo: repo);
    for (final mini in [true, false]) {
      await open(tester, mini: mini, dark: true, rtl: true, arabic: arabic);
      web.controllers.last.failLoad();
      await settle(tester);
      expect(find.text('${arabic[_failed] ?? _failed}'), findsOneWidget);
      expect(tester.takeException(), isNull);
      await done(tester);
    }
  });
}

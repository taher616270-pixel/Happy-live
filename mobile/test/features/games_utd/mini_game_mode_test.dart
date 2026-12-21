// Mini game mode: a game opened over another screen plays in a bottom sheet, between 60% and 65% of the screen. The
// screen under it keeps going; the back key and the game's own closeGame end the game and leave that screen as it
// was. The real launcher and game page run over a fake WebViewPlatform.

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart' show AppIconButton;
import 'package:general/src/features/games/data/model/game_model.dart';
import 'package:general/src/features/games/presentation/games/view/games_page.dart';
import 'package:general/src/features/games/presentation/games/view/widgets/game_card_item.dart';
import 'package:general/src/features/games_utd/web_view/leader_cc_game_web_view_screen.dart';
import 'package:general/src/features/games_utd/web_view/mini_game_sheet.dart';
import 'package:webview_flutter_platform_interface/webview_flutter_platform_interface.dart' show JavaScriptMessage;

import '../games/games_walk_harness.dart';
import 'support/fake_game_web.dart';

const _hostKey = ValueKey('host_screen');
final ValueNotifier<String> _line = ValueNotifier('first line');
int _leaveTries = 0;

/// The screen a game is opened over: a line that changes while the game plays, a button that calls games.launch with
/// mini, and one that opens the picker. It refuses to be left and counts the tries.
class _Host extends StatelessWidget {
  const _Host({this.mini = true});
  final bool mini;

  @override
  Widget build(BuildContext context) {
    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) _leaveTries++;
      },
      child: Scaffold(
        key: _hostKey,
        body: Column(
          children: [
            ValueListenableBuilder<String>(valueListenable: _line, builder: (_, v, __) => Text(v)),
            ElevatedButton(
              onPressed: () => Places.call('games.launch', {
                'context': context,
                'url': 'https://games.example/ludo-mini?x=1',
                'gameId': 7,
                'mini': mini,
              }),
              child: const Text('play'),
            ),
            ElevatedButton(
              onPressed: () => Places.call('games.picker', {'context': context}),
              child: const Text('games'),
            ),
          ],
        ),
      ),
    );
  }
}

void main() {
  late FakeGameWeb web;

  setUp(() {
    walkSetUp();
    web = installFakeGameWeb();
    _line.value = 'first line';
    _leaveTries = 0;
    answers['POST /all-games1/update-game'] = envelope(null);
    answers['GET /users/stop-play'] = envelope(null);
  });
  tearDown(walkTearDown);

  Future<void> screenIs(WidgetTester tester, Size size) async {
    tester.view.physicalSize = size * 3;
    await tester.pump();
  }

  Future<void> play(WidgetTester tester) async {
    await tester.tap(find.text('play'));
    await settle(tester);
  }

  Rect sheet(WidgetTester tester) => tester.getRect(find.byType(MiniGameSheet));

  /// Unmounts the app, so the stop-play request of an open game finishes inside the test.
  Future<void> done(WidgetTester tester) async {
    await tester.pumpWidget(const SizedBox());
    await settle(tester);
  }

  group('the sheet', () {
    for (final size in const [Size(360, 640), Size(360, 800), Size(393, 852), Size(412, 915), Size(360, 860), Size(800, 1280)]) {
      testWidgets('on a ${size.width.toInt()} x ${size.height.toInt()} screen it is more than half and at most 65%, at the bottom', (tester) async {
        await pumpWalk(tester, const _Host());
        await screenIs(tester, size);
        await play(tester);
        final r = sheet(tester);
        final share = r.height / size.height;
        // Written here on purpose: the sheet's own constants must not move the bounds of the test.
        expect(share, greaterThanOrEqualTo(0.60 - 0.001), reason: 'share $share');
        expect(share, lessThanOrEqualTo(0.65 + 0.001), reason: 'share $share');
        expect(share, greaterThan(0.5));
        expect(r.bottom, closeTo(size.height, 0.5), reason: 'it rises from the bottom edge');
        expect(tester.takeException(), isNull);
        await done(tester);
      });
    }

    testWidgets('it is not a page: the screen under it is still drawn, above the sheet, and keeps going', (tester) async {
      await pumpWalk(tester, const _Host());
      await play(tester);
      expect(find.byType(LeaderCCGameWebViewScreen), findsOneWidget);
      expect(find.byKey(_hostKey), findsOneWidget, reason: 'an opaque page would leave the screen under it offstage');
      expect(tester.getRect(find.text('first line')).bottom, lessThan(sheet(tester).top), reason: 'the top of the screen is in sight');
      _line.value = 'a new chat line';
      await tester.pump();
      expect(find.text('a new chat line'), findsOneWidget, reason: 'the screen under the game keeps updating');
      await done(tester);
    });

    testWidgets('no title and no close button: the game fills the sheet from its top edge', (tester) async {
      await pumpWalk(tester, const _Host());
      await play(tester);
      final game = tester.getRect(find.byKey(const ValueKey('fake_game_web_view')));
      expect(game.top, closeTo(sheet(tester).top, 0.5), reason: 'nothing above the game');
      expect(game.height, closeTo(sheet(tester).height, 0.5), reason: 'the game takes the whole sheet');
      expect(find.descendant(of: find.byType(MiniGameSheet), matching: find.byType(AppIconButton)), findsNothing);
      expect(find.descendant(of: find.byType(MiniGameSheet), matching: find.byIcon(Icons.close_rounded)), findsNothing);
      await done(tester);
    });

    testWidgets('the back key closes the game only', (tester) async {
      await pumpWalk(tester, const _Host());
      await play(tester);
      await tester.binding.handlePopRoute();
      await settle(tester);
      expect(find.byType(MiniGameSheet), findsNothing);
      expect(find.byKey(_hostKey), findsOneWidget);
      expect(_leaveTries, 0);
      await done(tester);
    });

    testWidgets("the game's own closeGame closes the sheet only", (tester) async {
      await pumpWalk(tester, const _Host());
      await play(tester);
      web.controllers.single.channels['closeGame']!(const JavaScriptMessage(message: ''));
      await settle(tester);
      expect(find.byType(MiniGameSheet), findsNothing);
      expect(find.byKey(_hostKey), findsOneWidget);
      expect(_leaveTries, 0);
      await done(tester);
    });

    testWidgets('touching the screen above while a game plays does nothing: its buttons do not fire, the game stays', (tester) async {
      await pumpWalk(tester, const _Host());
      await play(tester);
      final above = tester.getCenter(find.text('play'));
      expect(above.dy, lessThan(sheet(tester).top), reason: 'the button of the screen above is in sight');
      await tester.tapAt(above);
      await tester.tapAt(const Offset(200, 120));
      await settle(tester);
      expect(find.byType(MiniGameSheet), findsOneWidget, reason: 'a touch above keeps the game');
      expect(web.controllers, hasLength(1), reason: 'the button above did not open a second game');
      expect(sent.where((s) => s.path.endsWith('update-game')), hasLength(1), reason: 'nor count a second play');
      expect(_leaveTries, 0);
      await tester.drag(find.byKey(const ValueKey('fake_game_web_view')), const Offset(0, 400));
      await settle(tester);
      expect(find.byType(MiniGameSheet), findsOneWidget, reason: "a swipe inside the game is the game's");
      expect(web.controllers, hasLength(1), reason: 'and it is the same game');
      await done(tester);
    });

    testWidgets('the screen above is not dimmed: the barrier of the sheet is clear', (tester) async {
      await pumpWalk(tester, const _Host());
      await play(tester);
      // The sheet's route is on top, so its barrier is the last in the tree.
      final barrier = tester.widget<ModalBarrier>(find.byType(ModalBarrier).last);
      expect(barrier.color == null || barrier.color!.a == 0, isTrue, reason: 'barrier colour ${barrier.color}');
      await done(tester);
    });

    testWidgets('the loading title has no glow (a blurred shadow smudged the letters on the light look)', (tester) async {
      await pumpWalk(tester, const _Host());
      await play(tester);
      final title = tester.widget<Text>(find.text('Loading game...'));
      expect(title.style?.shadows ?? const <Shadow>[], isEmpty);
      await done(tester);
    });

    testWidgets('closing ends the game and keeps the web cache: the next opening is a new page that loads from the device', (tester) async {
      await pumpWalk(tester, const _Host());
      await play(tester);
      final state = tester.state(find.byType(LeaderCCGameWebViewScreen));
      await tester.binding.handlePopRoute();
      await settle(tester);
      expect(state.mounted, isFalse, reason: 'the page is disposed, not hidden');
      expect(find.byType(LeaderCCGameWebViewScreen, skipOffstage: false), findsNothing, reason: 'nothing of the game is left offstage');
      expect(sent.where((s) => s.path.endsWith('stop-play')), hasLength(1), reason: 'the server is told the user left the game');
      await play(tester);
      web.controllers.last.channels['closeGame']!(const JavaScriptMessage(message: ''));
      await settle(tester);
      expect(web.controllers, hasLength(2), reason: 'two openings, two pages');
      expect(web.controllers.map((c) => c.cacheClears), [0, 0], reason: 'closing never empties the web cache (the engine and the pictures stay on the device)');
      await done(tester);
    });

    testWidgets('the game keeps its state: the web view is made once and loads once while the sheet is rebuilt and resized', (tester) async {
      await pumpWalk(tester, const _Host());
      await play(tester);
      final state = tester.state(find.byType(LeaderCCGameWebViewScreen));
      _line.value = 'the screen under it changed';
      await tester.pump();
      await screenIs(tester, const Size(375, 700));
      await settle(tester);
      expect(identical(tester.state(find.byType(LeaderCCGameWebViewScreen)), state), isTrue);
      expect(web.controllers, hasLength(1));
      expect(web.controllers.single.loads, hasLength(1));
      expect(web.controllers.single.loads.single.toString(), startsWith('https://games.example/ludo-mini?x=1&uid=3&'));
      await done(tester);
    });

    testWidgets('a game opened without mini is a page of its own (the games page)', (tester) async {
      await pumpWalk(tester, const _Host(mini: false));
      await play(tester);
      expect(find.byType(LeaderCCGameWebViewScreen), findsOneWidget);
      expect(find.byType(MiniGameSheet), findsNothing);
      expect(find.byKey(_hostKey), findsNothing, reason: 'a page covers the screen under it');
      await done(tester);
    });

    testWidgets('dark and RTL draw the sheet without an error', (tester) async {
      await pumpWalk(tester, const _Host(), dark: true, rtl: true);
      await play(tester);
      expect(find.byType(MiniGameSheet), findsOneWidget);
      expect(tester.takeException(), isNull);
      await done(tester);
    });
  });

  group('from the picker (the voice room\'s games button)', () {
    Future<void> pick(WidgetTester tester, Map<String, Object?> game) async {
      answers['GET /all-games1/v2/catalogue'] = catalogueAnswer([game]);
      await pumpWalk(tester, const _Host());
      await tester.tap(find.text('games'));
      await settle(tester);
      await tester.tap(find.byType(GameCardItem));
      await settle(tester);
    }

    testWidgets('a half-screen game plays its mini link in the mini sheet', (tester) async {
      await pick(tester, serverGame(id: 4, name: 'Domino', url: 'https://games.example/domino-full?x=1', miniUrl: 'https://games.example/domino-mini?x=1', screenMode: 0));
      expect(find.byType(MiniGameSheet), findsOneWidget);
      expect(find.byKey(_hostKey), findsOneWidget);
      expect(web.controllers.single.loads.single.toString(), startsWith('https://games.example/domino-mini?x=1&'));
      expect(sent.where((s) => s.path.endsWith('update-game')), hasLength(1), reason: 'the play is counted once');
      await done(tester);
    });

    testWidgets('an HD half-screen game plays in the mini sheet too', (tester) async {
      await pick(tester, serverGame(id: 4, name: 'Domino', url: 'https://games.example/domino-full?x=1', miniUrl: 'https://games.example/domino-hd?x=1', screenMode: 2));
      expect(find.byType(MiniGameSheet), findsOneWidget);
      expect(web.controllers.single.loads.single.toString(), startsWith('https://games.example/domino-hd?x=1&'));
      await done(tester);
    });

    testWidgets('a server that sends no mini link: the game plays its link in the mini sheet', (tester) async {
      await pick(tester, serverGame(id: 4, name: 'Domino', url: 'https://games.example/domino-full?x=1', screenMode: 0));
      expect(find.byType(MiniGameSheet), findsOneWidget);
      expect(web.controllers.single.loads.single.toString(), startsWith('https://games.example/domino-full?x=1&'));
      await done(tester);
    });

    testWidgets('a game the panel set to full screen (the provider asks for it) opens on a page', (tester) async {
      await pick(tester, serverGame(id: 4, name: 'Domino', url: 'https://games.example/domino-full?x=1', miniUrl: 'https://games.example/domino-mini?x=1', screenMode: 1));
      expect(find.byType(MiniGameSheet), findsNothing);
      expect(find.byType(LeaderCCGameWebViewScreen), findsOneWidget);
      expect(web.controllers.single.loads.single.toString(), startsWith('https://games.example/domino-full?x=1&'));
      await done(tester);
    });
  });

  testWidgets('the games page opens a game on a page with its full link, whatever its screen mode', (tester) async {
    answers['GET /all-games1/v2/catalogue'] =
        catalogueAnswer([serverGame(id: 4, name: 'Domino', url: 'https://games.example/domino-full?x=1', miniUrl: 'https://games.example/domino-mini?x=1', screenMode: 0)]);
    answers['GET /users/play'] = playersAnswer([]);
    await pumpWalk(tester, const GamesPage());
    await settle(tester);
    await tester.tap(find.byType(GameCardItem).first);
    await settle(tester);
    expect(find.byType(MiniGameSheet), findsNothing);
    expect(find.byType(LeaderCCGameWebViewScreen), findsOneWidget);
    expect(web.controllers.single.loads.single.toString(), startsWith('https://games.example/domino-full?x=1&'));
    await done(tester);
  });

  test('the catalogue row reads mini_url, and a row without it reads empty', () {
    expect(GameDataModel.fromJson(const {'url': 'u', 'mini_url': 'm', 'screen_mode': 2}).miniUrl, 'm');
    expect(GameDataModel.fromJson(const {'url': 'u'}).miniUrl, '');
    expect(GameDataModel.fromJson(const {'screen_mode': 1}).playsFullScreen, isTrue);
    expect(GameDataModel.fromJson(const {'screen_mode': 0}).playsFullScreen, isFalse);
    expect(GameDataModel.fromJson(const {'screen_mode': 2}).playsFullScreen, isFalse);
  });
}

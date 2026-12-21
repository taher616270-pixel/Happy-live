// The games.picker place: a bottom sheet with the catalogue that any screen can open. A tap closes it and opens the
// game through games.launch. Uses the server's real answer shapes (see games_walk_harness).

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'dart:io';

import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/widgets/image_view_widget.dart';
import 'package:general/src/features/games/presentation/games/view/games_page.dart';
import 'package:general/src/core/index.dart' show AppRole;
import 'package:general/src/features/games/presentation/games/bloc/explore/explore_bloc.dart'
    show ExploreBloc, FetchGamesEvent;
import 'package:get_it/get_it.dart';
import '../../support/translation_files.dart';
import 'package:general/src/core/ui/app_empty_state.dart' show AppErrorView;
import 'package:general/src/features/games/games_access.dart';
import 'package:general/src/features/games/presentation/games/view/widgets/game_card_item.dart';

import 'games_walk_harness.dart';

final List<Map<String, Object?>> launched = [];
BuildContext? callerContext;
Map<String, Object?>? opened;

/// A screen of another feature: it knows the name of the place and nothing of the games.
class _Caller extends StatelessWidget {
  const _Caller();
  @override
  Widget build(BuildContext context) {
    callerContext = context;
    return Scaffold(
      body: Center(
        child: ElevatedButton(
          onPressed:
              () async =>
                  opened = await Places.call('games.picker', {
                    'context': context,
                  }),
          child: const Text('open picker'),
        ),
      ),
    );
  }
}

List<Map<String, Object?>> _catalogue() => [
  serverGame(id: 1, name: 'Ludo'),
  serverGame(id: 2, name: 'Domino', url: 'https://games.example/domino?x=1'),
];

void main() {
  setUp(() {
    launched.clear();
    opened = null;
  });
  tearDown(walkTearDown);

  void recordLaunch() {
    Places.clearPlace('games.launch');
    Places.register(
      'games.launch',
      PlaceEntry(
        id: 'rec',
        data: {
          'call': (Map<String, Object?> a) async {
            launched.add({
              'url': a['url'],
              'gameId': a['gameId'],
              'context': a['context'],
            });
            return <String, Object?>{};
          },
        },
      ),
    );
  }

  group('games.picker', () {
    testWidgets('lists the catalogue as the cards of the games page', (
      tester,
    ) async {
      walkSetUp();
      answers['GET /all-games1/v2/catalogue'] = catalogueAnswer(_catalogue());
      await pumpWalk(tester, const _Caller());
      await tester.tap(find.text('open picker'));
      await settle(tester);
      expect(opened, {'opened': true});
      expect(find.byType(GameCardItem), findsNWidgets(2));
      expect(find.text('Ludo'), findsOneWidget);
      expect(find.text('Domino'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });

    testWidgets('every card of the sheet has the name scrim, sized to its picture and not to its cell', (tester) async {
      walkSetUp();
      answers['GET /all-games1/v2/catalogue'] = catalogueAnswer(_catalogue());
      await pumpWalk(tester, const _Caller());
      await tester.tap(find.text('open picker'));
      await settle(tester);
      final scrims = find.byKey(const ValueKey('game_name_scrim'));
      expect(scrims, findsNWidgets(2), reason: 'one scrim under each name');
      for (var i = 0; i < 2; i++) {
        final scrim = tester.getRect(scrims.at(i));
        final card = tester.getRect(find.byType(GameCardItem).at(i));
        final picture = tester.getRect(find.descendant(of: find.byType(GameCardItem).at(i), matching: find.byType(ImageViewWidget)).first);
        expect(scrim.width, closeTo(picture.width, 0.5), reason: 'as wide as the picture');
        expect(scrim.height, closeTo(picture.height, 0.5), reason: 'as tall as the picture');
        expect(scrim.width, lessThan(card.width), reason: 'the cell is wider than the picture; a scrim that fills it sticks out of the round corner');
      }
    });

    testWidgets('the cards of the games page have no scrim', (tester) async {
      walkSetUp();
      answers['GET /all-games1/v2/catalogue'] = catalogueAnswer(_catalogue());
      answers['GET /users/play'] = playersAnswer([]);
      await pumpWalk(tester, const GamesPage());
      await settle(tester);
      expect(find.byType(GameCardItem), findsWidgets);
      expect(find.byKey(const ValueKey('game_name_scrim')), findsNothing);
    });

    testWidgets(
      'a tap closes the sheet and calls games.launch with the game url and id',
      (tester) async {
        walkSetUp();
        recordLaunch();
        answers['GET /all-games1/v2/catalogue'] = catalogueAnswer(_catalogue());
        await pumpWalk(tester, const _Caller());
        await tester.tap(find.text('open picker'));
        await settle(tester);
        await tester.tap(find.text('Domino'));
        await settle(tester);
        expect(launched.map((l) => [l['url'], l['gameId']]), [
          ['https://games.example/domino?x=1', 2],
        ]);
        expect(
          identical(launched.single['context'], callerContext),
          isTrue,
          reason:
              'the game opens over the screen that asked, not over the sheet that is closing',
        );
        expect(
          find.byType(GameCardItem),
          findsNothing,
          reason: 'the sheet is closed',
        );
        expect(tester.takeException(), isNull);
      },
    );

    testWidgets('an empty catalogue says so', (tester) async {
      walkSetUp();
      answers['GET /all-games1/v2/catalogue'] = catalogueAnswer([]);
      await pumpWalk(tester, const _Caller());
      await tester.tap(find.text('open picker'));
      await settle(tester);
      expect(find.byType(GameCardItem), findsNothing);
      expect(find.text('No games are available right now'), findsOneWidget);
      expect(find.text('Try again in a little while.'), findsOneWidget);
      expect(
        find.text('No available games !!'),
        findsNothing,
        reason: 'the games page keeps its own text',
      );
      expect(tester.takeException(), isNull);
    });

    testWidgets(
      'a refused or failed read shows the error with its own message',
      (tester) async {
        walkSetUp();
        answers['GET /all-games1/v2/catalogue'] = envelope(
          null,
          message: 'closed',
          success: false,
        );
        await pumpWalk(tester, const _Caller());
        await tester.tap(find.text('open picker'));
        await settle(tester);
        expect(find.byType(GameCardItem), findsNothing);
        expect(
          find.byType(AppErrorView),
          findsNothing,
          reason: 'the sheet says it in its own words',
        );
        expect(find.text('Games could not be loaded'), findsOneWidget);
        expect(
          find.text('Check the connection and try again.'),
          findsOneWidget,
        );
        expect(find.text('Retry loading games'), findsOneWidget);
        expect(tester.takeException(), isNull);
      },
    );

    testWidgets('dark and RTL draw the same sheet without an error', (
      tester,
    ) async {
      walkSetUp();
      answers['GET /all-games1/v2/catalogue'] = catalogueAnswer(_catalogue());
      await pumpWalk(tester, const _Caller(), dark: true, rtl: true);
      await tester.tap(find.text('open picker'));
      await settle(tester);
      expect(find.byType(GameCardItem), findsNWidgets(2));
      expect(tester.takeException(), isNull);
    });

    testWidgets(
      'a user who may not play: nothing opens and no catalogue is asked',
      (tester) async {
        walkSetUp(gameAvailable: false);
        answers['GET /all-games1/v2/catalogue'] = catalogueAnswer(_catalogue());
        await pumpWalk(tester, const _Caller());
        await tester.tap(find.text('open picker'));
        await settle(tester);
        expect(opened, {'opened': false});
        expect(find.byType(GameCardItem), findsNothing);
        expect(sent.where((s) => s.path.contains('catalogue')), isEmpty);
      },
    );

    testWidgets(
      'the place tells live whether the user may play (the entry follows game_available mid-session)',
      (tester) async {
        walkSetUp();
        expect(Places.flag('games.picker', 'available'), isTrue);
        GamesAccess.liveFlag = () => false;
        expect(Places.flag('games.picker', 'available'), isFalse);
      },
    );

    testWidgets(
      'nobody answers games.launch: the place is not available and does not open',
      (tester) async {
        walkSetUp();
        Places.clearPlace('games.launch');
        answers['GET /all-games1/v2/catalogue'] = catalogueAnswer(_catalogue());
        await pumpWalk(tester, const _Caller());
        expect(Places.flag('games.picker', 'available'), isFalse);
        await tester.tap(find.text('open picker'));
        await settle(tester);
        expect(opened, {'opened': false});
        expect(find.byType(GameCardItem), findsNothing);
        expect(sent.where((s) => s.path.contains('catalogue')), isEmpty);
      },
    );

    testWidgets(
      'a catalogue already loaded is not read again: two openings in a row, one request',
      (tester) async {
        walkSetUp();
        answers['GET /all-games1/v2/catalogue'] = catalogueAnswer(_catalogue());
        await pumpWalk(tester, const _Caller());
        await tester.tap(find.text('open picker'));
        await settle(tester);
        Navigator.of(tester.element(find.byType(BottomSheet))).pop();
        await settle(tester);
        await tester.tap(find.text('open picker'));
        await settle(tester);
        expect(find.byType(GameCardItem), findsNWidgets(2));
        expect(sent.where((s) => s.path.contains('catalogue')).length, 1);
      },
    );

    testWidgets('the retry asks the catalogue again', (tester) async {
      walkSetUp();
      answers['GET /all-games1/v2/catalogue'] = envelope(
        null,
        message: 'closed',
        success: false,
      );
      await pumpWalk(tester, const _Caller());
      await tester.tap(find.text('open picker'));
      await settle(tester);
      final before = sent.where((s) => s.path.contains('catalogue')).length;
      await tester.tap(find.text('Retry loading games'));
      await settle(tester);
      expect(
        sent.where((s) => s.path.contains('catalogue')).length,
        before + 1,
      );
    });

    testWidgets(
      'empty and error say the Arabic of the server',
      (tester) async {
        final repo = Platform.environment['I18N_SERVER_REPO'];
        if (repo == null || repo.isEmpty) return;
        final arabic = translationsOf('ar', serverRepo: repo);
        for (final (key, ar) in [
          ('No games are available right now', 'لا توجد ألعاب متاحة حاليًا'),
          ('Try again in a little while.', 'يرجى المحاولة مرة أخرى بعد قليل.'),
          ('Games could not be loaded', 'تعذّر تحميل الألعاب'),
          (
            'Check the connection and try again.',
            'يرجى التحقق من الاتصال والمحاولة مرة أخرى.',
          ),
          ('Retry loading games', 'إعادة المحاولة'),
        ]) {
          expect(arabic[key], ar, reason: key);
        }
      },
    );

    testWidgets(
      'the sheet is as tall as its cards: 2 games stay short, 60 games stop at 60% of the screen',
      (tester) async {
        walkSetUp();
        answers['GET /all-games1/v2/catalogue'] = catalogueAnswer(_catalogue());
        await pumpWalk(tester, const _Caller());
        await tester.tap(find.text('open picker'));
        await settle(tester);
        final short = tester.getSize(find.byType(BottomSheet)).height;
        expect(
          short,
          lessThan(0.4 * 812),
          reason: 'one row of cards, not a tall empty sheet',
        );
        Navigator.of(tester.element(find.byType(BottomSheet))).pop();
        await settle(tester);

        answers['GET /all-games1/v2/catalogue'] = catalogueAnswer([
          for (var i = 1; i <= 60; i++) serverGame(id: i, name: 'G$i'),
        ]);
        GetIt.instance<ExploreBloc>().add(const FetchGamesEvent());
        await tester.tap(find.text('open picker'));
        await settle(tester);
        final tall = tester.getSize(find.byType(BottomSheet)).height;
        expect(tall, lessThanOrEqualTo(0.6 * 812 + 1));
        expect(
          tall,
          greaterThan(0.45 * 812),
          reason: 'many games fill the allowed height',
        );
      },
    );
  });

  test(
    'the name stays at 4.5:1 or more on a white picture: the scrim reaches the alpha the name sits on',
    () {
      // The worst case is a white picture under the scrim.
      final bg = Color.alphaBlend(
        AppRole.shadow(GameCardItem.nameScrimAlpha),
        const Color(0xFFFFFFFF),
      );
      double l(Color c) => c.computeLuminance();
      final ratio = (l(AppRole.onDark) + 0.05) / (l(bg) + 0.05);
      expect(ratio, greaterThanOrEqualTo(4.5), reason: 'ratio $ratio');
      expect(const GameNameScrim(), isA<Widget>());
    },
  );
}

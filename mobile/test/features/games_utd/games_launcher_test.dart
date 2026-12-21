import 'support/strip_queue.dart';
import 'dart:io';

import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/core/realtime/realtime_event_handlers.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/games/domain/use_cases/open_game_uc.dart';
import 'package:general/src/features/games/games_module.dart';
import 'package:general/src/features/games_utd/launcher/games_launcher.dart';
import 'package:general/src/features/games/presentation/open_game/open_game_bloc.dart';
import 'package:general/src/features/games/presentation/open_game/open_game_event.dart';
import 'package:general/src/core/user_data/fetch_my_data_use_case.dart';
import 'package:general/src/core/user_data/fetch_user_data_use_case.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import '../../support/settle_cache_spaces.dart';

class _UC extends Fake implements OpenGameUseCase {}

class _OpenBloc extends OpenGameBloc {
  _OpenBloc() : super(openGameUseCase: _UC());
  final added = <Object>[];
  @override
  void add(event) => added.add(event);
}

class _UserBloc extends FetchUserDataBloc {
  _UserBloc() : super(_F1(), _F2());
  final added = <Object>[];
  @override
  void add(event) => added.add(event);
}

class _F1 extends Fake implements FetchMyDataUseCase {}

class _F2 extends Fake implements FetchUserDataUseCase {}

class _Routes extends NavigatorObserver {
  final pushed = <Route<dynamic>>[];
  @override
  void didPush(Route<dynamic> route, Route<dynamic>? previous) =>
      pushed.add(route);
}

/// What the launcher does with a catalogue game: the url it builds, when it refuses to open, and that the play is
/// counted.
void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  late Directory tmp;
  late _OpenBloc openBloc;

  setUpAll(() async {
    tmp = await Directory.systemTemp.createTemp('appgo_games_launcher_test');
    Hive.init(tmp.path);
    await Hive.openBox(KeysManager.USER_BOX);
  });

  tearDownAll(() async {
    await settleCacheSpaces();
    await Hive.close();
    if (tmp.existsSync()) tmp.deleteSync(recursive: true);
  });

  setUp(() async {
    await Hive.box(KeysManager.USER_BOX).clear();
    FlutterSecureStorage.setMockInitialValues({});
    await SecureTokenStore.warmUpPrimaryTokenCache();
    openBloc = _OpenBloc();
    GetIt.instance.registerSingleton<OpenGameBloc>(openBloc);
  });

  tearDown(() async {
    realtimeEventHandlers.clear();
    StripQueue.clear();
    AppFeatures.reset();
    await GetIt.instance.reset();
  });

  Future<void> langIs(String code) =>
      Hive.box(KeysManager.USER_BOX).put(KeysManager.LANG_CODE_KEY, code);

  Map<String, String> params(String gameUrl) =>
      Uri.parse(GamesLauncher.buildUrl(gameUrl)).queryParameters;

  group('buildUrl', () {
    test('carries the user, token and language after the catalog url',
        () async {
      await SecureTokenStore.savePrimaryToken('7|tok');
      MyDataModel.fromJson(const {'id': 42});
      await langIs('ar');
      final p = params('https://g.example/play?game=3');
      expect(p['game'], '3');
      expect(p['uid'], '42');
      expect(p['token'], '7|tok');
      expect(p.keys.map((k) => k.toLowerCase()), isNot(contains('roomid')), reason: 'the url carries no session reference of a room');
      expect(p.keys.toSet(), {'game', 'uid', 'token', 'lang'});
      expect(p['lang'], 'ar-SA');
    });

    test('adds ? to a url with no query, & to one with a query, and goes before a #fragment', () async {
      await SecureTokenStore.savePrimaryToken('7|tok');
      MyDataModel.fromJson(const {'id': 42});
      await langIs('ar');
      const tail = 'uid=42&token=7|tok&lang=ar-SA';
      expect(GamesLauncher.buildUrl('https://g.example/games/x'), 'https://g.example/games/x?$tail');
      expect(GamesLauncher.buildUrl('https://g.example/p?game=3'), 'https://g.example/p?game=3&$tail');
      expect(GamesLauncher.buildUrl('https://g.example/p#top'), 'https://g.example/p?$tail#top');
      expect(GamesLauncher.buildUrl('https://g.example/p?game=3#top'), 'https://g.example/p?game=3&$tail#top');
      expect(GamesLauncher.buildUrl('https://g.example/p?'), 'https://g.example/p?$tail');
    });

    test('maps every shipped game language and falls back to en-US', () async {
      const expected = {
        'en': 'en-US',
        'ar': 'ar-SA',
        'tr': 'tr-TR',
        'hi': 'hi-IN',
        'ur': 'ur-PK',
      };
      for (final e in expected.entries) {
        await langIs(e.key);
        expect(params('https://g.example/p?a=1')['lang'], e.value);
      }
      await langIs('fr');
      expect(params('https://g.example/p?a=1')['lang'], 'en-US');
    });
  });

  group('launch', () {
    Future<_Routes> open(WidgetTester tester, GameLaunch game) async {
      final routes = _Routes();
      late BuildContext ctx;
      await tester.pumpWidget(MaterialApp(
        navigatorObservers: [routes],
        home: Builder(builder: (c) {
          ctx = c;
          return const SizedBox();
        }),
      ));
      routes.pushed.clear();
      // The route is pushed synchronously; the web view is never built here.
      const GamesLauncher().launch(ctx, game);
      return routes;
    }

    testWidgets('a game with no url opens nothing', (tester) async {
      final routes = await open(tester, const GameLaunch(url: '', gameId: 5));
      expect(routes.pushed, isEmpty);
    });

    testWidgets('a full game is a page; counts the play once', (tester) async {
      final routes = await open(
          tester, const GameLaunch(url: 'https://g.example/p?a=1', gameId: 5));
      expect(routes.pushed.single, isA<MaterialPageRoute<dynamic>>());
      expect((openBloc.added.single as OpenGameEvent).id, 5);
    });

    testWidgets('no catalog id means no play is counted', (tester) async {
      await open(tester, const GameLaunch(url: 'https://g.example/p?a=1'));
      expect(openBloc.added, isEmpty);
    });
  });

  group('realtime', () {
    setUp(() {
      realtimeEventHandlers.clear();
      GamesModule().registerDependencies(GetIt.asNewInstance());
    });

    test('show_invite_code reaches the user bloc', () {
      MyDataModel.fromJson(const {'id': 1});
      final user = _UserBloc();
      GetIt.instance.registerSingleton<FetchUserDataBloc>(user);
      dispatchRealtimeEvent(
          'status-user', {'game_available': true, 'show_invite_code': true},
          inSession: false);
      final e = user.added.single as UpdateLocalDataEvent;
      expect(e.userEntity.extras.flag('game_available'), isTrue);
      expect(e.userEntity.extras.raw('show_invite_code'), isTrue);
    });

    test('both events belong to the games feature: closed, they go quiet', () {
      final user = _UserBloc();
      GetIt.instance.registerSingleton<FetchUserDataBloc>(user);
      final queued = <String>[];
      StripQueue.provide(enqueue: (b, t) => queued.add(t));
      AppFeatures.applyFromJson({'games': {'enabled': false}});
      expect(
          dispatchRealtimeEvent('game.win.event', {
            'messageContent': {'coins': 1}
          }, inSession: false),
          isFalse);
      expect(
          dispatchRealtimeEvent('status-user', {'game_available': true},
              inSession: false),
          isFalse);
      expect(queued, isEmpty);
      expect(user.added, isEmpty);
    });
  });
}

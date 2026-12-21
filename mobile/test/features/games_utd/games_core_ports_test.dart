import 'dart:io';
import 'package:hive/hive.dart';
import 'support/strip_queue.dart';
import 'package:general/src/core/model/my_data_model.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/realtime/realtime_event_handlers.dart';
import 'package:general/src/features/games/games_module.dart';
import 'package:general/src/features/games_utd/games_utd_module.dart';
import 'package:general/src/features/games_utd/launcher/games_launcher.dart';
import 'package:general/src/core/user_data/fetch_my_data_use_case.dart';
import 'package:general/src/core/user_data/fetch_user_data_use_case.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:get_it/get_it.dart';

class _Bloc extends FetchUserDataBloc {
  _Bloc() : super(_F1(), _F2());
  final added = <Object>[];
  @override
  void add(event) => added.add(event);
}

class _F1 extends Fake implements FetchMyDataUseCase {}

class _F2 extends Fake implements FetchUserDataUseCase {}

/// The games fill the base's neutral places: the launcher and the two realtime events they own.
void main() {
  setUpAll(() => Hive.init(Directory.systemTemp.createTempSync('feat_hive').path));

  setUp(() {
    Places.clear();
    realtimeEventHandlers.clear();
    GamesModule().registerDependencies(GetIt.asNewInstance());
    GamesUtdModule().registerDependencies(GetIt.asNewInstance());
  });

  tearDown(() async {
    StripQueue.clear();
    Places.clear();
    realtimeEventHandlers.clear();
    AppFeatures.reset();
    await GetIt.instance.reset();
  });

  test('fills the games.launch action', () {
    expect(gamesLaunchPlace, 'games.launch');
    expect(Places.entries('games.launch').single.id, 'games_utd');
    expect(Places.entries('games.launch').single.get<Function>('call'), isNotNull);
  });

  test('owns the two realtime events; the win banner is cross-room', () {
    final ids = realtimeEventHandlers.all.map((h) => h.id).toSet();
    expect(ids, {'game.win.event', 'status-user'});
    final win =
        realtimeEventHandlers.all.singleWhere((h) => h.id == 'game.win.event');
    expect(win.skipWhenInSession, isFalse);
    expect(win.sessionIdOf, isNull);
  });

  test('status-user publishes the flags it wrote into the held user', () {
    MyDataModel.fromJson(const {'id': 1});
    final bloc = _Bloc();
    GetIt.instance.registerSingleton<FetchUserDataBloc>(bloc);
    final ok = dispatchRealtimeEvent(
        'status-user', {'game_available': true, 'show_invite_code': false},
        inSession: true);
    expect(ok, isTrue);
    final e = bloc.added.single as UpdateLocalDataEvent;
    expect(e.userEntity.extras.flag('game_available'), isTrue);
    expect(e.userEntity.extras.raw('show_invite_code'), isFalse);
  });

  test('a malformed payload is dropped without touching the bloc', () {
    final bloc = _Bloc();
    GetIt.instance.registerSingleton<FetchUserDataBloc>(bloc);
    dispatchRealtimeEvent('status-user', 'garbage', inSession: false);
    dispatchRealtimeEvent('game.win.event', const {}, inSession: false);
    expect(bloc.added, isEmpty);
  });

  test('a game win goes to the shared banner queue as a game banner', () {
    final got = <(Map<String, dynamic>, String)>[];
    StripQueue.provide(enqueue: (b, t) => got.add((b, t)));
    final ok = dispatchRealtimeEvent(
        'game.win.event',
        {
          'messageContent': {'coins': 5}
        },
        inSession: true);
    expect(ok, isTrue);
    expect(got.single.$2, 'game');
    expect(got.single.$1['coins'], 5);
  });

}

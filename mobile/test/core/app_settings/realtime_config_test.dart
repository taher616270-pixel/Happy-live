import 'dart:async';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/features/auth/data/data_source/base_auth_remote_data_source.dart';
import 'package:general/src/core/app_settings/remote_app_config.dart';
import 'package:general/src/core/app_settings/settings_fetcher.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/realtime/realtime_link.dart';

class _Link implements RealtimeLink {
  final log = <String>[];

  @override
  Stream<RealtimeEvent> get events => const Stream.empty();
  @override
  Stream<bool> get connection => const Stream.empty();
  @override
  Stream<void> get onConnectionEstablished => const Stream.empty();
  @override
  Stream<WatchlistChange> get watchlist => const Stream.empty();
  @override
  Future<String?> get socketId async => null;
  @override
  Future<void> signIn() async {}
  @override
  Future<void> trigger(String channel, String event, Map<String, dynamic> data) async {}
  @override
  Future<void> connect() async => log.add('connect');
  @override
  Future<void> disconnect() async => log.add('disconnect');
  @override
  Stream<RealtimeEvent> subscribe(String channel) => const Stream.empty();
  @override
  Future<void> unsubscribe(String channel) async {}
}

class _SlowLink extends _Link {
  Completer<void>? gate;

  @override
  Future<void> connect() async {
    log.add('connect');
    final wait = gate;
    gate = null;
    if (wait != null) await wait.future;
  }
}

class _Dio implements DioFactory {
  _Dio(this.body);
  final Map<String, dynamic> body;
  @override
  Future<Response<dynamic>> get(String path, {Map<String, dynamic>? queryParameters, Options? options, Map<String, dynamic>? headers, bool forceRefresh = false, Duration? cacheDuration, CancelToken? cancelToken, ProgressCallback? onSendProgress}) async =>
      Response(data: body, requestOptions: RequestOptions(path: path), statusCode: 200);
  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

const _ready = {'realtime_enabled': true, 'pusher_key': 'k', 'pusher_cluster': 'eu'};

void main() {
  late Directory tmp;

  setUpAll(() async {
    TestWidgetsFlutterBinding.ensureInitialized();
    tmp = await Directory.systemTemp.createTemp('appgo_rt_config');
    Hive.init(tmp.path);
    await Hive.openBox(KeysManager.USER_BOX);
  });

  tearDownAll(() async {
    await Hive.close();
    if (tmp.existsSync()) tmp.deleteSync(recursive: true);
  });

  setUp(() async {
    await Hive.box(KeysManager.USER_BOX).clear();
    RemoteAppConfig.resetRealtimeForTest();
    RealtimeLinks.clear();
    RealtimeLinks.retryEvery = const Duration(milliseconds: 5);
    SettingsFetcher.reset();
    Places.clearPlace('app.settings');
    try {
      await SecureTokenStore.savePrimaryToken('t');
    } catch (_) {}
  });

  tearDown(() async {
    MyDataModel.getInstance().clearInstance();
    try {
      await SecureTokenStore.clearPrimaryToken();
    } catch (_) {}
    SettingsFetcher.reset();
    RealtimeLinks.clear();
    Places.clearPlace('app.settings');
  });

  test('settings arrive late: the listenable flips and the waiting connection opens', () async {
    MyDataModel.fromJson(const {'id': 7});
    final link = _Link();
    RealtimeLinks.provide(link);
    // gave up waiting before the answer came
    await RealtimeLinks.start();
    await Future<void>.delayed(const Duration(milliseconds: 400));
    expect(RemoteAppConfig.realtimeListenable.value, isNull);
    expect(link.log, isEmpty);

    final seen = <bool?>[];
    RemoteAppConfig.realtimeListenable.addListener(() => seen.add(RemoteAppConfig.realtimeListenable.value));
    RemoteAppConfig.applyFromSettings({..._ready});
    await Future<void>.delayed(const Duration(milliseconds: 50));

    expect(seen, [true]);
    expect(link.log, ['connect']);
  });

  test('the server saying not set up is false, and a later fix reaches it as true', () {
    RemoteAppConfig.applyFromSettings({'realtime_enabled': false});
    expect(RemoteAppConfig.realtimeListenable.value, isFalse);
    RemoteAppConfig.applyFromSettings({..._ready});
    expect(RemoteAppConfig.realtimeListenable.value, isTrue);
  });

  test('a failed request leaves it unknown and the fetch is asked again, within a cap', () async {
    var calls = 0;
    Places.register(
      'app.settings',
      PlaceEntry(id: 't', data: {
        'call': (Map<String, Object?> args) async {
          calls++;
          return const <String, Object?>{};
        },
      }),
    );
    SettingsFetcher.firstDelay = const Duration(milliseconds: 5);
    SettingsFetcher.connectivity = () => const Stream<bool>.empty();
    SettingsFetcher.request();
    await Future<void>.delayed(const Duration(seconds: 2));
    expect(RemoteAppConfig.realtimeListenable.value, isNull, reason: 'no answer is not a "not set up"');
    expect(calls, SettingsFetcher.maxAttempts + 1);

    // the answer finally lands: no more asking
    SettingsFetcher.request();
    RemoteAppConfig.applyFromSettings({..._ready});
    final before = calls;
    await Future<void>.delayed(const Duration(milliseconds: 100));
    expect(calls, before);
  });

  test('the network coming back asks again', () async {
    var calls = 0;
    Places.register(
      'app.settings',
      PlaceEntry(id: 't', data: {
        'call': (Map<String, Object?> args) async {
          calls++;
          return const <String, Object?>{};
        },
      }),
    );
    final net = StreamController<bool>.broadcast();
    SettingsFetcher.firstDelay = const Duration(days: 1);
    SettingsFetcher.connectivity = () => net.stream;
    SettingsFetcher.request();
    expect(calls, 1);
    net.add(true);
    await Future<void>.delayed(Duration.zero);
    expect(calls, 2);
    await net.close();
  });

  test('the last answer is cached and comes back at boot', () async {
    RemoteAppConfig.applyFromSettings({..._ready});
    await Future<void>.delayed(Duration.zero);
    RemoteAppConfig.resetRealtimeForTest();
    expect(RemoteAppConfig.realtimeListenable.value, isNull);
    RemoteAppConfig.applyCachedRealtime();
    expect(RemoteAppConfig.realtimeListenable.value, isTrue);
    expect(RemoteAppConfig.pusherKey, 'k');
    expect(RemoteAppConfig.pusherCluster, 'eu');
    expect(RemoteAppConfig.settingsAnswered, isFalse, reason: 'the cache is not an answer: the fetch still runs');
  });

  test('the server answer (success/message/data envelope) through the data source makes realtime ready', () async {
    final source = AuthenticationRemoteDataSourceImp(
        dio: _Dio({'success': true, 'message': '', 'data': {..._ready}}));
    await source.getAppSettings();
    expect(RemoteAppConfig.realtimeReady, isTrue);
    expect(RemoteAppConfig.realtimeListenable.value, isTrue);
  });

  test('start asks for the settings itself, not only through my-data', () async {
    var calls = 0;
    Places.register(
      'app.settings',
      PlaceEntry(id: 't', data: {
        'call': (Map<String, Object?> args) async {
          calls++;
          return const <String, Object?>{};
        },
      }),
    );
    SettingsFetcher.firstDelay = const Duration(days: 1);
    SettingsFetcher.connectivity = () => const Stream<bool>.empty();
    RealtimeLinks.provide(_Link());
    await RealtimeLinks.start();
    expect(calls, 1);
  });

  PlaceEntry counting(void Function() onCall) => PlaceEntry(id: 't', data: {
        'call': (Map<String, Object?> args) async {
          onCall();
          return const <String, Object?>{};
        },
      });

  test('signed out: nothing is asked and nothing is armed', () async {
    try {
      await SecureTokenStore.clearPrimaryToken();
    } catch (_) {}
    var calls = 0;
    Places.register('app.settings', counting(() => calls++));
    SettingsFetcher.firstDelay = const Duration(milliseconds: 5);
    SettingsFetcher.connectivity = () => const Stream<bool>.empty();
    SettingsFetcher.request();
    await Future<void>.delayed(const Duration(milliseconds: 100));
    expect(calls, 0);
  });

  for (final end in <String, Future<void> Function()>{
    'stop': RealtimeLinks.stop,
    'clear': () async => RealtimeLinks.clear(),
  }.entries) {
    test('${end.key} ends the retries and the network listening', () async {
      var calls = 0;
      Places.register('app.settings', counting(() => calls++));
      final net = StreamController<bool>.broadcast();
      SettingsFetcher.firstDelay = const Duration(milliseconds: 20);
      SettingsFetcher.connectivity = () => net.stream;
      SettingsFetcher.request();
      expect(calls, 1);
      await end.value();
      net.add(true);
      await Future<void>.delayed(const Duration(milliseconds: 150));
      expect(calls, 1, reason: 'no timer retry and no network retry after the session ended');
      expect(net.hasListener, isFalse);
      await net.close();
    });
  }

  test('the last try goes unanswered: the retries stop at maxAttempts + 1 calls, a new request starts them again', () async {
    var calls = 0;
    Places.register('app.settings', counting(() => calls++));
    SettingsFetcher.firstDelay = const Duration(milliseconds: 2);
    SettingsFetcher.connectivity = () => const Stream<bool>.empty();
    SettingsFetcher.request();
    await Future<void>.delayed(const Duration(seconds: 2));
    expect(calls, SettingsFetcher.maxAttempts + 1);

    SettingsFetcher.request();
    await Future<void>.delayed(const Duration(seconds: 2));
    expect(calls, 2 * (SettingsFetcher.maxAttempts + 1));
  });

  test('keys turning ready again after the transport gave up ask it to connect again', () async {
    MyDataModel.fromJson(const {'id': 7});
    final link = _Link();
    RealtimeLinks.provide(link);
    RemoteAppConfig.applyFromSettings({..._ready});
    await RealtimeLinks.start();
    await Future<void>.delayed(const Duration(milliseconds: 50));
    expect(link.log, ['connect']);

    RemoteAppConfig.applyFromSettings({'realtime_enabled': false});
    RemoteAppConfig.applyFromSettings({..._ready});
    await Future<void>.delayed(const Duration(milliseconds: 50));
    expect(link.log, ['connect', 'connect']);
  });

  test('the cached keys of the last run opened the connection and the panel has a new Key: the connection is asked to connect again, once', () async {
    MyDataModel.fromJson(const {'id': 7});
    RemoteAppConfig.applyFromSettings({..._ready});
    await Future<void>.delayed(Duration.zero);
    RemoteAppConfig.resetRealtimeForTest();
    RemoteAppConfig.applyCachedRealtime();
    final link = _Link();
    RealtimeLinks.provide(link);
    await RealtimeLinks.start();
    await Future<void>.delayed(const Duration(milliseconds: 50));
    expect(link.log, ['connect']);

    RemoteAppConfig.applyFromSettings({..._ready, 'pusher_key': 'k2'});
    await Future<void>.delayed(const Duration(milliseconds: 50));
    expect(link.log, ['connect', 'connect']);

    RemoteAppConfig.applyFromSettings({..._ready, 'pusher_key': 'k2'});
    await Future<void>.delayed(const Duration(milliseconds: 50));
    expect(link.log, ['connect', 'connect'], reason: 'the same keys again ask nothing');
  });

  test('a new Cluster that comes while the connection is still opening is asked for once it is open', () async {
    MyDataModel.fromJson(const {'id': 7});
    RemoteAppConfig.applyFromSettings({..._ready});
    final gate = Completer<void>();
    final link = _SlowLink()..gate = gate;
    RealtimeLinks.provide(link);
    await RealtimeLinks.start();
    await Future<void>.delayed(Duration.zero);
    expect(link.log, ['connect']);

    RemoteAppConfig.applyFromSettings({..._ready, 'pusher_cluster': 'mt1'});
    gate.complete();
    await Future<void>.delayed(const Duration(milliseconds: 50));
    expect(link.log, ['connect', 'connect']);
  });
}

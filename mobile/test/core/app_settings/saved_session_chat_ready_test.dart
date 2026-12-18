import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/app_settings/remote_app_config.dart';
import 'package:general/src/core/app_settings/settings_fetcher.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/realtime/realtime_link.dart';
import 'package:general/src/features/auth/data/data_source/base_auth_remote_data_source.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// The chat tab stayed "not set up" after reopening the app: a saved session, my-data already loaded by another path (so the
/// layout never asked for the settings), and an old text bundle. Starting the realtime link must ask for the settings itself; the answer
/// carries the keys and a newer text version, so the bundle updates, the open screen rebuilds and the connection can open.
class _Dio implements DioFactory {
  final paths = <String>[];

  @override
  Future<Response<dynamic>> get(
    String path, {
    Map<String, dynamic>? queryParameters,
    Options? options,
    Map<String, dynamic>? headers,
    Duration? cacheDuration,
    bool forceRefresh = false,
    CancelToken? cancelToken,
    ProgressCallback? onSendProgress,
  }) async {
    paths.add(path);
    final data = path.contains('config/settings')
        ? {
            'success': true,
            'message': '',
            'data': {
              'realtime_enabled': true,
              'pusher_key': 'k',
              'pusher_cluster': 'eu',
              'i18n_versions': {'ar': 2},
            },
          }
        : {
            'version': 2,
            'full': false,
            'set': {'Saved session probe': 'اختبار الجلسة المحفوظة'},
            'removed': <String>[],
          };
    return Response<dynamic>(requestOptions: RequestOptions(path: path), data: data);
  }

  @override
  dynamic noSuchMethod(Invocation invocation) => throw UnimplementedError('${invocation.memberName}');
}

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
  Future<void> disconnect() async {}
  @override
  Stream<RealtimeEvent> subscribe(String channel) => const Stream.empty();
  @override
  Future<void> unsubscribe(String channel) async {}
}

void main() {
  late Directory tmp;

  setUpAll(() async {
    TestWidgetsFlutterBinding.ensureInitialized();
    SharedPreferences.setMockInitialValues({});
    tmp = await Directory.systemTemp.createTemp('saved_session_chat');
    Hive.init(tmp.path);
    await Hive.openBox(KeysManager.USER_BOX);
    await HiveManager().saveData(KeysManager.USER_BOX, KeysManager.LANG_CODE_KEY, 'ar');
    await EasyLocalization.ensureInitialized();
  });

  tearDownAll(() async {
    await Hive.close();
    try {
      tmp.deleteSync(recursive: true);
    } on FileSystemException {
      // the folder is already gone
    }
  });

  testWidgets('saved session: start asks for the settings, the texts update, the screen rebuilds, realtime is true', (tester) async {
    final dio = _Dio();
    if (di.isRegistered<DioFactory>()) di.unregister<DioFactory>();
    di.registerSingleton<DioFactory>(dio);
    addTearDown(() => di.unregister<DioFactory>());

    RemoteAppConfig.resetRealtimeForTest();
    SettingsFetcher.reset();
    SettingsFetcher.connectivity = () => const Stream<bool>.empty();
    Places.clearPlace('app.settings');
    final source = AuthenticationRemoteDataSourceImp(dio: dio);
    Places.register(
      'app.settings',
      PlaceEntry(id: 'auth', data: {
        'call': (Map<String, Object?> args) async {
          await source.getAppSettings();
          return const <String, Object?>{'ok': true};
        },
      }),
    );
    // The in-memory token is set before the (absent in a test) secure storage is awaited.
    SecureTokenStore.savePrimaryToken('t').catchError((Object _) {});
    MyDataModel.fromJson(const {'id': 7});
    final link = _Link();
    RealtimeLinks.clear();
    RealtimeLinks.provide(link);
    addTearDown(() async {
      MyDataModel.getInstance().clearInstance();
      RealtimeLinks.clear();
      Places.clearPlace('app.settings');
      SecureTokenStore.clearPrimaryToken().catchError((Object _) {});
    });

    await tester.runAsync(() async {
      await (await HiveManager().openBox('language_bundles')).put('ar', {
        'version': 1,
        'strings': {'Other': 'آخر'},
      });
    });

    await tester.pumpWidget(EasyLocalization(
      path: 'unused',
      fallbackLocale: const Locale('en'),
      saveLocale: false,
      assetLoader: const LocaleKeys(),
      startLocale: const Locale('ar'),
      supportedLocales: const [Locale('ar'), Locale('en')],
      child: Builder(
        builder: (context) => MaterialApp(
          navigatorKey: navKey,
          locale: context.locale,
          supportedLocales: context.supportedLocales,
          localizationsDelegates: context.localizationDelegates,
          home: Scaffold(body: Text('Saved session probe'.tr())),
        ),
      ),
    ));
    await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 300)));
    await tester.pump();
    await tester.pump();
    expect(find.text('Saved session probe'), findsOneWidget);
    expect(RemoteAppConfig.realtimeListenable.value, isNull);

    // No my-data event here: it was loaded by another path and never asked for the settings.
    await tester.runAsync(() async {
      await RealtimeLinks.start();
      await Future<void>.delayed(const Duration(milliseconds: 500));
    });
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 500));

    expect(dio.paths.any((p) => p.contains('config/settings')), isTrue);
    expect(find.text('اختبار الجلسة المحفوظة'), findsOneWidget, reason: 'the newer bundle reached the open screen');
    expect(RemoteAppConfig.realtimeListenable.value, isTrue);
    expect(link.log, ['connect']);
  });
}

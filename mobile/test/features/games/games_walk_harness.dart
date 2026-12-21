// What the tests of the games screens share: an app with the games only (no ranking, no profile), the real data
// source, use cases and blocs over a Dio that answers in the server's shapes, and a navigator that records the route
// names and the places a button called. The signed-in user has gender 0 and no profile row.

import 'dart:convert';
import 'dart:io';

import 'package:dio/dio.dart';
import 'package:easy_localization/easy_localization.dart' show EasyLocalization, AssetLoader, BuildContextEasyLocalizationExtension;
import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/nav_tab.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart' show AppLook, AppThemeMode, ThemeChoice, ConstantsManager, DioFactory, MyDataModel;
import 'package:general/src/features/games/games_access.dart';
import 'package:general/src/features/games/games_config.dart';
import 'package:general/src/features/games/games_module.dart';
import 'package:general/src/features/games_utd/games_utd_module.dart';
import 'package:get_it/get_it.dart';
import 'package:hive/hive.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:video_player_platform_interface/video_player_platform_interface.dart';

class Sent {
  Sent(this.method, this.uri, this.body);
  final String method;
  final Uri uri;
  final Object? body;

  /// The path as the server routes it (the base address carries the `/api` prefix).
  String get path => uri.path.startsWith('/api/') ? uri.path.substring(4) : uri.path;
  @override
  String toString() => '$method $path${uri.hasQuery ? '?${uri.query}' : ''}';
}

final List<Sent> sent = [];

/// What the fake server answers for `METHOD path`, set before the pump. A [String] is sent as it is; anything else is
/// wrapped in the envelope.
final Map<String, Object?> answers = {};

/// The route names a button pushed that nobody serves.
final List<String> pushed = [];

/// The places the screens called (`Places.call`), by id.
final List<String> fired = [];

String envelope(Object? data, {String message = '', bool success = true, Object? paginates}) =>
    jsonEncode({'success': success, 'message': message, 'data': data, 'paginates': paginates});

/// AllGameResource: one catalogue row as the server sends it.
Map<String, Object?> serverGame({int id = 1, String name = 'Ludo', String image = 'games/ludo.png', String url = 'https://games.example/ludo?x=1', String? miniUrl, int screenMode = 1, int type = 2}) => {
      'id': id,
      'custom_id': '',
      'name': name,
      'image': image,
      'url': url,
      // An older server sends no mini_url.
      if (miniUrl != null) 'mini_url': miniUrl,
      'high_safety': 0,
      'high': 0,
      'screen_mode': screenMode,
      'is_hot': 0,
      'type': type,
    };

/// AllGameService::getCatalogue
Map<String, Object?> catalogueAnswer(List<Map<String, Object?>> full) => {'full': full};


/// UserPlayResource: the players list is `{id, profile: {image}}`, paginated by `ApiResponseService::paginationData`.
String playersAnswer(List<int> ids) => envelope(
      [for (final id in ids) {'id': id, 'profile': {'image': 'avatars/$id.png'}}],
      message: 'done',
      paginates: {
        'meta': {'current_page': 1, 'from': 1, 'last_page': 1, 'path': 'http://test.invalid/api/users/play', 'per_page': 10, 'to': ids.length, 'total': ids.length},
        'links': {'first': 'x?page=1', 'last': 'x?page=1', 'prev': null, 'next': null},
      },
    );

class _Adapter implements HttpClientAdapter {
  @override
  Future<ResponseBody> fetch(RequestOptions options, Stream<List<int>>? requestStream, Future<void>? cancelFuture) async {
    sent.add(Sent(options.method, options.uri, options.data));
    final path = options.uri.path.startsWith('/api/') ? options.uri.path.substring(4) : options.uri.path;
    final key = '${options.method} $path';
    final body = answers[key];
    final text = body is String ? body : envelope(body ?? <Object?>[]);
    final status = text.contains('"success":false') ? 422 : 200;
    return ResponseBody.fromString(text, status, headers: {
      Headers.contentTypeHeader: ['application/json']
    });
  }

  @override
  void close({bool force = false}) {}
}

class FakeFactory implements DioFactory {
  FakeFactory() : dio = Dio(BaseOptions(baseUrl: 'http://test.invalid'))..httpClientAdapter = _Adapter();
  @override
  final Dio dio;

  @override
  Future<Response<dynamic>> get(String path,
          {Map<String, dynamic>? queryParameters,
          Options? options,
          Map<String, dynamic>? headers,
          bool forceRefresh = false,
          Duration? cacheDuration,
          ProgressCallback? onSendProgress,
          CancelToken? cancelToken}) =>
      dio.get(path, queryParameters: queryParameters);

  @override
  Future<Response<dynamic>> post(String path,
          {dynamic data, Map<String, dynamic>? queryParameters, Options? options, Map<String, dynamic>? headers, ProgressCallback? onSendProgress}) =>
      dio.post(path, data: data, queryParameters: queryParameters);

  @override
  Future<Response<dynamic>> delete(String path,
          {dynamic data, Map<String, dynamic>? queryParameters, Options? options, Map<String, dynamic>? headers, ProgressCallback? onSendProgress}) =>
      dio.delete(path, data: data, queryParameters: queryParameters);

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

class _NoTexts extends AssetLoader {
  const _NoTexts([this.texts = const <String, dynamic>{}]);
  final Map<String, dynamic> texts;
  @override
  Future<Map<String, dynamic>> load(String path, Locale locale) async => locale.languageCode == 'ar' ? texts : <String, dynamic>{};
}

/// The background video: a player that opens and plays nothing.
class _QuietVideo extends VideoPlayerPlatform {
  final _events = <int, Stream<VideoEvent>>{};
  int _next = 1;

  @override
  Future<void> init() async {}

  @override
  Future<int?> create(DataSource dataSource) async {
    final id = _next++;
    _events[id] = Stream<VideoEvent>.value(VideoEvent(eventType: VideoEventType.initialized, duration: const Duration(seconds: 3), size: const Size(720, 1280)));
    return id;
  }

  @override
  Future<int?> createWithOptions(VideoCreationOptions options) => create(options.dataSource);

  @override
  Stream<VideoEvent> videoEventsFor(int playerId) => _events[playerId] ?? const Stream<VideoEvent>.empty();

  @override
  Future<void> dispose(int playerId) async {}
  @override
  Future<void> setLooping(int playerId, bool looping) async {}
  @override
  Future<void> play(int playerId) async {}
  @override
  Future<void> pause(int playerId) async {}
  @override
  Future<void> setVolume(int playerId, double volume) async {}
  @override
  Future<void> setPlaybackSpeed(int playerId, double speed) async {}
  @override
  Future<void> seekTo(int playerId, Duration position) async {}
  @override
  Future<Duration> getPosition(int playerId) async => Duration.zero;
  @override
  Widget buildView(int playerId) => const SizedBox.shrink();
  @override
  Future<void> setMixWithOthers(bool mixWithOthers) async {}
}

final GlobalKey<NavigatorState> walkNav = GlobalKey<NavigatorState>();

/// A user with gender 0, no profile row and no other feature's fields.
void walkSetUp({bool gameAvailable = true}) {
  Hive.init(Directory.systemTemp.createTempSync('games_walk_hive').path);
  sent.clear();
  answers.clear();
  pushed.clear();
  fired.clear();
  navTabs.clear();
  Places.clear();
  VideoPlayerPlatform.instance = _QuietVideo();
  MyDataModel.fromJson({
    'id': 3,
    'name': 'Sara',
    'uid': '1234567',
    'gender': 0,
    'bio': '',
    if (gameAvailable) 'game_available': true,
  });
  GamesAccess.panelSwitchOn = () => gamesSwitch.value;
  GamesAccess.liveFlag = () => gameAvailable;
  gamesSwitch.value = true;
  GetIt.instance.registerSingleton<DioFactory>(FakeFactory());
  GamesModule().registerDependencies(GetIt.instance);
  GamesUtdModule().registerDependencies(GetIt.instance);
}

Future<void> walkTearDown() async {
  Places.clear();
  navTabs.clear();
  AppThemeMode.setForTest(null);
  GamesAccess.liveFlag = null;
  await GetIt.instance.reset();
}

Future<void> pumpWalk(WidgetTester tester, Widget page, {bool dark = false, bool rtl = false, Map<String, dynamic> arabic = const <String, dynamic>{}}) async {
  AppThemeMode.setForTest(dark ? ThemeChoice.dark : ThemeChoice.light);
  ConstantsManager.colorsNotifier.value++;
  tester.view.physicalSize = const Size(375 * 3, 812 * 3);
  tester.view.devicePixelRatio = 3;
  addTearDown(tester.view.reset);
  final module = GamesModule();
  SharedPreferences.setMockInitialValues({});
  await tester.runAsync(EasyLocalization.ensureInitialized);
  await tester.pumpWidget(EasyLocalization(
    supportedLocales: const [Locale('en'), Locale('ar')],
    path: 'none',
    fallbackLocale: const Locale('en'),
    startLocale: Locale(rtl ? 'ar' : 'en'),
    assetLoader: _NoTexts(arabic),
    child: ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => AppLook(
        builder: (context, look) => MaterialApp(
          debugShowCheckedModeBanner: false,
          locale: context.locale,
          supportedLocales: context.supportedLocales,
          localizationsDelegates: context.localizationDelegates,
          theme: look.theme,
          darkTheme: look.theme,
          themeMode: look.themeMode,
          builder: (context, child) => Directionality(textDirection: rtl ? TextDirection.rtl : TextDirection.ltr, child: child!),
          navigatorKey: walkNav,
          onGenerateRoute: (s) {
            if (s.name == '/') return MaterialPageRoute<void>(settings: s, builder: (_) => page);
            final own = module.generateRoute(s);
            if (own != null) return own;
            pushed.add(s.name ?? '?');
            return MaterialPageRoute<void>(settings: s, builder: (_) => const Scaffold(body: Text('stub')));
          },
        ),
      ),
    ),
  ));
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 300));
}

/// Lets the blocs and the fake server answer; their futures finish on microtasks.
Future<void> settle(WidgetTester tester) async {
  for (var i = 0; i < 5; i++) {
    await tester.pump(const Duration(milliseconds: 100));
  }
}

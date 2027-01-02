// What the family screen shots share: a family-only install (the family module, no wallet), the real data source / use
// cases / blocs over a Dio whose adapter answers with the SHAPE the server sends (Modules/Family resources and the
// `Common::apiResponse` envelope), and a navigator that records the routes nobody serves.

import 'dart:convert';
import 'dart:io';

import 'package:dio/dio.dart';
import 'package:easy_localization/easy_localization.dart' show EasyLocalization, AssetLoader;
import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/nav_tab.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart' show AppLook, AppThemeMode, ThemeChoice, ConstantsManager, DioFactory, MyDataModel;
import 'package:general/src/core/entities/my_data_entity.dart';
import 'package:general/src/core/user_data/fetch_my_data_use_case.dart';
import 'package:general/src/core/user_data/fetch_user_data_use_case.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/features/family/family_module.dart';
import 'package:get_it/get_it.dart';
import 'package:hive/hive.dart';
import 'package:shared_preferences/shared_preferences.dart';

class _Fake1 extends Fake implements FetchMyDataUseCase {}

class _Fake2 extends Fake implements FetchUserDataUseCase {}

class _UserBloc extends FetchUserDataBloc {
  _UserBloc() : super(_Fake1(), _Fake2());

  // ignore: invalid_use_of_visible_for_testing_member, invalid_use_of_protected_member
  void put(FetchUserDataState s) => emit(s);
}

final Map<String, Object?> answers = {};
final List<String> pushed = [];

/// Every call the app made: `METHOD path` and the body it sent.
final List<({String call, Object? body})> sent = [];

/// The full address of every call, query string included (the family routes carry some ids there).
final List<String> sentUris = [];

String envelope(Object? data, {String message = '', bool success = true}) => jsonEncode({'success': success, 'message': message, 'data': data, 'paginates': null});

class _Adapter implements HttpClientAdapter {
  @override
  Future<ResponseBody> fetch(RequestOptions options, Stream<List<int>>? requestStream, Future<void>? cancelFuture) async {
    final path = options.uri.path.startsWith('/api/') ? options.uri.path.substring(4) : options.uri.path;
    sent.add((call: '${options.method} $path', body: options.data));
    sentUris.add(options.uri.toString());
    final body = answers['${options.method} $path'];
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
          {Map<String, dynamic>? queryParameters, Options? options, Map<String, dynamic>? headers, bool forceRefresh = false, Duration? cacheDuration, ProgressCallback? onSendProgress, CancelToken? cancelToken}) =>
      dio.get(path, queryParameters: queryParameters);

  @override
  Future<Response<dynamic>> post(String path, {dynamic data, Map<String, dynamic>? queryParameters, Options? options, Map<String, dynamic>? headers, ProgressCallback? onSendProgress}) =>
      dio.post(path, data: data, queryParameters: queryParameters);

  @override
  Future<Response<dynamic>> delete(String path, {dynamic data, Map<String, dynamic>? queryParameters, Options? options, Map<String, dynamic>? headers, ProgressCallback? onSendProgress}) =>
      dio.delete(path, data: data, queryParameters: queryParameters);

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

class _NoTexts extends AssetLoader {
  const _NoTexts();
  @override
  Future<Map<String, dynamic>> load(String path, Locale locale) async => <String, dynamic>{};
}

final GlobalKey<NavigatorState> walkNav = GlobalKey<NavigatorState>();

/// The signed-in user: [familyId] is the family he belongs to (0: none).
void walkSetUp({int familyId = 0}) {
  Hive.init(Directory.systemTemp.createTempSync('family_walk_hive').path);
  answers.clear();
  pushed.clear();
  sent.clear();
  sentUris.clear();
  navTabs.clear();
  Places.clear();
  MyDataModel.fromJson({'id': 3, 'name': 'Sara', 'uid': '1234567', 'gender': 0, 'bio': '', 'family_id': familyId, 'family_price': '5000'});
  GetIt.instance.registerSingleton<DioFactory>(FakeFactory());
  FamilyModule().registerDependencies(GetIt.instance);
  GetIt.instance.registerSingleton<FetchUserDataBloc>(_UserBloc());
  (GetIt.instance<FetchUserDataBloc>() as _UserBloc).put(const FetchUserDataState(userEntity: MyDataEntity()));
}

Future<void> walkTearDown() async {
  Places.clear();
  navTabs.clear();
  AppThemeMode.setForTest(null);
  await GetIt.instance.reset();
}

/// [underneath] is painted below the whole navigator (a colour a transparent page would let through).
Future<void> pumpWalk(WidgetTester tester, Widget page, {bool dark = false, bool rtl = false, Widget? underneath}) async {
  AppThemeMode.setForTest(dark ? ThemeChoice.dark : ThemeChoice.light);
  ConstantsManager.colorsNotifier.value++;
  tester.view.physicalSize = const Size(375 * 3, 812 * 3);
  tester.view.devicePixelRatio = 3;
  addTearDown(tester.view.reset);
  final module = FamilyModule();
  SharedPreferences.setMockInitialValues({});
  await tester.runAsync(EasyLocalization.ensureInitialized);
  await tester.pumpWidget(EasyLocalization(
    supportedLocales: const [Locale('en'), Locale('ar')],
    path: 'none',
    fallbackLocale: const Locale('en'),
    startLocale: Locale(rtl ? 'ar' : 'en'),
    assetLoader: const _NoTexts(),
    child: ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => AppLook(
        builder: (context, look) => MaterialApp(
          debugShowCheckedModeBanner: false,
          theme: look.theme,
          darkTheme: look.theme,
          themeMode: look.themeMode,
          builder: (context, child) => Directionality(
            textDirection: rtl ? TextDirection.rtl : TextDirection.ltr,
            child: underneath == null ? child! : Stack(children: [Positioned.fill(child: underneath), Positioned.fill(child: child!)]),
          ),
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

Future<void> settle(WidgetTester tester) async {
  for (var i = 0; i < 5; i++) {
    await tester.pump(const Duration(milliseconds: 100));
  }
}

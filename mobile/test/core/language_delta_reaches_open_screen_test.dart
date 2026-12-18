import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// Raw keys showed on the profile edit screen: the screen was drawn in `ar` before the texts that name it were on the device,
/// and the delta that brought them landed without the screen being rebuilt, because `setLocale` with the locale already in use is a no-op.
/// A delta (`/config/settings` -> `i18n_versions`) must reach a screen that is already open, without reopening it.
///
/// Mutation: make `LanguageCatalog._reloadUi` call `context.setLocale(AppLanguage.locale)` again and the Arabic text never appears.
class _Dio implements DioFactory {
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
  }) async =>
      Response<dynamic>(
        requestOptions: RequestOptions(path: path),
        data: {
          'version': 2,
          'full': false,
          'set': {'Edit profile': 'تعديل الملف الشخصي'},
          'removed': <String>[],
        },
      );

  @override
  dynamic noSuchMethod(Invocation invocation) => throw UnimplementedError('${invocation.memberName}');
}

void main() {
  late Directory tmp;

  setUpAll(() async {
    TestWidgetsFlutterBinding.ensureInitialized();
    SharedPreferences.setMockInitialValues({});
    tmp = await Directory.systemTemp.createTemp('lang_delta');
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
      // Windows may still hold the box file for a moment.
    }
  });

  testWidgets('a delta that names the screen reaches it while it is open', (tester) async {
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
          home: Scaffold(body: Text('Edit profile'.tr())),
        ),
      ),
    ));
    await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 300)));
    await tester.pump();
    await tester.pump();
    expect(find.text('Edit profile'), findsOneWidget, reason: 'the key is not on the device yet');

    await tester.runAsync(() => LanguageCatalog.syncFromSettings({'ar': 2}, dio: _Dio()));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 500));

    expect(find.text('تعديل الملف الشخصي'), findsOneWidget);
    expect(find.text('Edit profile'), findsNothing);
  });
}

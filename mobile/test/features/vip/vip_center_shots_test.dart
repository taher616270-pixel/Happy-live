import 'dart:async';
import 'dart:io';
import 'dart:typed_data';
import 'dart:ui' as ui;

import 'package:easy_localization/src/localization.dart';
import 'package:easy_localization/src/translations.dart';
import 'package:flutter/material.dart';
import 'package:flutter/rendering.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/cache/image_cache_manager.dart';
import 'package:general/src/core/constants/end_points.dart';
import 'package:general/src/features/vip/presentation/center/vip_bag_screen.dart';
import 'package:general/src/features/vip/presentation/center/vip_center_models.dart';
import 'package:general/src/features/vip/presentation/center/vip_center_screen.dart';
import 'package:general/src/features/vip/presentation/center/vip_settings_screen.dart';
import 'package:general/src/features/vip/presentation/center/vip_store_screen.dart';
import 'package:general/src/features/vip/vip.dart';
import 'package:general/src/features/vip/vip_strings.dart';
import 'package:general/src/features/wallet/spend/spend_guard.dart';
import 'package:general/src/features/wallet/spend/wallet_spend_places.dart';

import 'vip_screen_harness.dart';

/// Real pictures for the shots: the design's own files served under a fake storage host, to the picture cache (the folder it reads first) and to
/// `Image.network` (the settings rows), so every picture of a screen is drawn as a phone draws it.
class _Pics {
  _Pics(this.folder);
  final Directory folder;

  static const host = 'https://shots.test/storage/';

  File of(Uri u) => File('${folder.path}/served/${u.pathSegments.last}');
}

class _Headers implements HttpHeaders {
  @override
  dynamic noSuchMethod(Invocation i) => null;
}

class _Response extends Stream<List<int>> implements HttpClientResponse {
  _Response(this.bytes);
  final Uint8List bytes;
  @override
  int get statusCode => bytes.isEmpty ? 404 : 200;
  @override
  int get contentLength => bytes.length;
  @override
  HttpClientResponseCompressionState get compressionState => HttpClientResponseCompressionState.notCompressed;
  @override
  StreamSubscription<List<int>> listen(void Function(List<int>)? onData, {Function? onError, void Function()? onDone, bool? cancelOnError}) =>
      Stream<List<int>>.value(bytes).listen(onData, onError: onError, onDone: onDone, cancelOnError: cancelOnError);
  @override
  dynamic noSuchMethod(Invocation i) => null;
}

class _Request implements HttpClientRequest {
  _Request(this.bytes);
  final Uint8List bytes;
  @override
  HttpHeaders get headers => _Headers();
  @override
  Future<HttpClientResponse> close() async => _Response(bytes);
  @override
  dynamic noSuchMethod(Invocation i) => null;
}

class _Client implements HttpClient {
  _Client(this.pics);
  final _Pics pics;
  @override
  Future<HttpClientRequest> getUrl(Uri url) async {
    final f = pics.of(url);
    return _Request(f.existsSync() ? f.readAsBytesSync() : Uint8List(0));
  }

  @override
  dynamic noSuchMethod(Invocation i) => null;
}

/// Not a regression test: a SCREENSHOT TOOL for the four VIP screens, drawn with the app's real wiring (400x900 dp at 2.75, AppLook) from the
/// harness's fakes, one file per design screen (`screens3/<name>_<light|dark>_<en|ar>.png` of the approved design, same names). Does nothing unless
/// VIP_SHOTS_DIR is set; the Arabic ones need VIP_I18N_ROOT (the server checkout's `Modules` folder, for the module's Arabic).
Future<void> _font(String family, String path) async {
  final f = File(path);
  if (!f.existsSync()) return;
  final l = FontLoader(family)
    ..addFont(Future.value(ByteData.view(f.readAsBytesSync().buffer)));
  await l.load();
}

final GlobalKey _boundary = GlobalKey();

/// [pumpVipScreen] with the app's wiring inside a repaint boundary, so the shot holds the sheets and dialogs the screen opens too.
Future<void> _pump(
  WidgetTester t,
  Widget home, {
  required bool dark,
  required bool rtl,
}) async {
  AppThemeMode.setForTest(dark ? ThemeChoice.dark : ThemeChoice.light);
  addTearDown(() => AppThemeMode.setForTest(null));
  final reportError = FlutterError.onError;
  FlutterError.onError = (details) {
    if (!details.exceptionAsString().contains('overflowed by'))
      reportError?.call(details);
  };
  addTearDown(() => FlutterError.onError = reportError);
  ConstantsManager.colorsNotifier.value++;
  t.view.devicePixelRatio = 2.75;
  // the design's own frame: 1080x2341 at 2.7 = 400x867 dp, so a shot and its design are the same size when drawn at 2.7
  t.view.physicalSize = const Size(400, 867) * 2.75;
  // a real phone's status bar: the header must sit under it (Khaled: the header was 24dp higher than the design)
  t.view.padding = const FakeViewPadding(top: 24 * 2.75);
  addTearDown(t.view.reset);
  MyDataModel.fromJson(const {'id': 7, 'name': 'Mona Ali'});
  await t.pumpWidget(
    RepaintBoundary(key: _boundary, child: vipAppAround(home, rtl: rtl)),
  );
  await t.pump(const Duration(milliseconds: 300));
}

/// A bounded stand-in for pumpAndSettle: a picture that is still loading keeps its shimmer going, which never settles.
Future<void> _settle(WidgetTester t) async {
  // the screens run in the real zone, so what they wait on (a lookup, a route) needs real time as well as the frame clock
  for (var i = 0; i < 20; i++) {
    await Future<void>.delayed(const Duration(milliseconds: 40));
    await t.pump(const Duration(milliseconds: 60));
  }
}

/// Lets the pictures load: decoding runs in real time, which a test's fake clock never gives it.
Future<void> _loadPictures(WidgetTester tester) async {
  for (var i = 0; i < 8; i++) {
    await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 300)));
    await tester.pump(const Duration(milliseconds: 50));
  }
}

Future<void> _shot(WidgetTester tester, String file) async {
  await _loadPictures(tester);
  await tester.runAsync(() async {
    final boundary =
        _boundary.currentContext!.findRenderObject()! as RenderRepaintBoundary;
    final img = await boundary.toImage(pixelRatio: 2.7);
    final bytes = (await img.toByteData(format: ui.ImageByteFormat.png))!;
    File(file).writeAsBytesSync(bytes.buffer.asUint8List());
  });
}

typedef Harness =
    ({
      FakeVipCenter center,
      FakeVipCenterApi api,
      FakeBuy buy,
      FakeSendVip send,
    });

/// Puts the design's pictures (the level badges, the privilege set) where a screen finds them: served under [_Pics.host], with the picture cache's
/// folder pre-filled for the cached widget. [vipTestPicture] then hands the sample data their URLs.
_Pics? _pics;

void _installPictures(Directory folder) {
  const design = 'E:/New projects/_ops/design';
  final served = Directory('${folder.path}/served')..createSync(recursive: true);
  final sources = <File>[
    for (var n = 1; n <= 6; n++) File('$design/vip-center-store-2026-11-06/assets/badge_lv$n.png'),
    ...Directory('$design/vip-privileges-2026-11-06/v2-outline').listSync().whereType<File>().where((f) => f.path.endsWith('.png')),
  ];
  EndPoints.androidPath = folder.path;
  EndPoints.setStorageBaseUrl(_Pics.host);
  final cache = Directory(AssetCacheManager().getCachePath())..createSync(recursive: true);
  for (final f in sources) {
    final name = f.uri.pathSegments.last;
    f.copySync('${served.path}/$name');
    f.copySync('${cache.path}/$name');
  }
  _pics = _Pics(folder);
  vipTestPicture = (name) => '${_Pics.host}$name.png';
}

void main() {
  final out = Platform.environment['VIP_SHOTS_DIR'];
  final i18nRoot = Platform.environment['VIP_I18N_ROOT'];
  final enabled = out != null && out.isNotEmpty;
  late Directory hiveFolder;

  setUpAll(() async {
    if (!enabled) return;
    await _font('AppFont', 'C:/Windows/Fonts/arial.ttf');
    await _font('Roboto', 'C:/Windows/Fonts/arial.ttf');
    await _font(
      'MaterialIcons',
      'E:/DevTools/flutter/bin/cache/artifacts/material_fonts/materialicons-regular.otf',
    );
    hiveFolder = await initVipTestHive();
    Directory(out).createSync(recursive: true);
    _installPictures(Directory.systemTemp.createTempSync('vip_pics'));
  });
  tearDownAll(() async {
    if (!enabled) return;
    await Hive.close();
    if (hiveFolder.existsSync()) hiveFolder.deleteSync(recursive: true);
  });

  for (final ar in [false, true]) {
    for (final dark in [false, true]) {
      final look = dark ? 'dark' : 'light';
      final lang = ar ? 'ar' : 'en';
      group('shots $look $lang', () {
        // the language is set in setUp: Hive writes to a file, which a test body (fake time) never sees finish
        setUp(() async {
          if (!enabled || (ar && (i18nRoot == null || i18nRoot.isEmpty)))
            return;
          if (ar) {
            await useVipArabic(i18nRoot!);
          } else {
            await Hive.box(
              KeysManager.USER_BOX,
            ).put(KeysManager.LANG_CODE_KEY, 'en');
            Localization.load(
              const Locale('en'),
              translations: Translations(const {}),
            );
          }
        });

        /// One design screen as a test of its own (the run of all 76 is longer than the machine's three minutes): [setup] fills the fakes,
        /// [act] drives the screen to the state the design shows.
        void shot(
          String name,
          Widget screen, {
          void Function(Harness h)? setup,
          Future<void> Function(WidgetTester t)? act,
          bool member = true,
        }) {
          testWidgets('shot $name $look $lang', (t) async {
            if (!enabled || (ar && (i18nRoot == null || i18nRoot.isEmpty)))
              return;
            debugDisableShadows = false;
            registerSpendPlaces();
            registerVipTestCoinIcon();
            debugNetworkImageHttpClientProvider = () => _Client(_pics!);
            SpendGuard.quoteLoader =
                ({String? priceConfigKey}) async =>
                    const SpendQuote(balance: 8000000);
            final h = registerVipScreenBlocs(arabic: ar, member: member);
            h.api.people['482910'] = VipRecipient(
              userId: 101,
              name: ar ? 'سارة محمود' : 'Sara Mahmoud',
              number: '482910',
            );
            setup?.call(h);
            vipTestOnGenerateRoute =
                (s) => MaterialPageRoute(
                  settings: s,
                  builder: (_) => const Scaffold(body: SizedBox()),
                );
            try {
              // the screens are driven in the real zone: a picture whose load starts in the test's fake clock never finishes
              await t.runAsync(() async {
                await _pump(t, screen, dark: dark, rtl: ar);
                await t.pump(const Duration(milliseconds: 200));
                if (act != null) await act(t);
              });
              await _shot(t, '$out/${name}_${look}_$lang.png');
            } finally {
              await leaveVipScreen(t);
              debugDisableShadows = true;
              debugNetworkImageHttpClientProvider = null;
              vipTestOnGenerateRoute = null;
              Places.clear();
              await GetIt.instance.reset();
            }
          });
        }

        Future<void> scrollList(WidgetTester t) async {
          await t.drag(find.byType(Scrollable).first, const Offset(0, -700));
          await t.pump(const Duration(milliseconds: 200));
        }

        Future<void> openGiftSheet(WidgetTester t) async {
          await t.tap(find.byType(AppItemTile).at(2));
          await t.pump();
          await t.tap(
            find.widgetWithText(AppButton, VipStrings.sendAsGift.tr()),
          );
          await _settle(t);
        }

        Future<void> typeId(WidgetTester t, String id) async {
          await t.enterText(find.byType(TextField), id);
          await _settle(t);
        }

        Future<void> pickPerson(WidgetTester t) async {
          await openGiftSheet(t);
          await typeId(t, '482910');
          await t.tap(find.text(VipStrings.sendGift.tr()).last);
          await _settle(t);
        }

        shot('center_member', const VipCenterScreen());
        shot(
          'center_member_scrolled',
          const VipCenterScreen(),
          act: scrollList,
        );
        shot('center_guest', const VipCenterScreen(), member: false);
        shot('settings', const VipSettingsScreen());
        shot('settings_scrolled', const VipSettingsScreen(), act: scrollList);

        shot('bag_items', const VipBagScreen());
        shot(
          'bag_empty',
          const VipBagScreen(),
          setup:
              (h) => h.center.show(
                const VipStates(
                  requestState: RequestState.loaded,
                  requestStateVipBag: RequestState.loaded,
                  vip: [],
                  vipBag: [],
                ),
              ),
        );
        shot(
          'bag_loading',
          const VipBagScreen(),
          setup:
              (h) => h.center.show(
                const VipStates(
                  requestState: RequestState.loaded,
                  requestStateVipBag: RequestState.loading,
                ),
              ),
        );
        shot(
          'bag_error',
          const VipBagScreen(),
          setup:
              (h) => h.center.show(
                const VipStates(
                  requestState: RequestState.loaded,
                  requestStateVipBag: RequestState.error,
                ),
              ),
        );
        shot(
          'bag_sheet',
          const VipBagScreen(),
          act: (t) async {
            await openGiftSheet(t);
            await typeId(t, '482910');
          },
        );
        shot(
          'gift_error',
          const VipBagScreen(),
          act: (t) async {
            await openGiftSheet(t);
            await typeId(t, '99999999');
          },
        );
        shot('gift_confirm', const VipBagScreen(), act: pickPerson);
        shot(
          'gift_success',
          const VipBagScreen(),
          act: (t) async {
            await pickPerson(t);
            await t.tap(find.text(VipStrings.confirmAndSend.tr()));
            await _settle(t);
          },
        );

        shot('store_tab_current', const VipStoreScreen());
        shot(
          'store_tab_other',
          const VipStoreScreen(),
          act: (t) async {
            await t.fling(
              find.byType(PageView),
              Offset(ar ? 600 : -600, 0),
              1500,
            );
            await _settle(t);
          },
        );
        shot('store_tab_guest', const VipStoreScreen(), member: false);
        shot(
          'store_loading',
          const VipStoreScreen(),
          setup:
              (h) => h.center.show(
                const VipStates(requestState: RequestState.loading),
              ),
        );
        shot(
          'store_nofunds',
          const VipStoreScreen(),
          setup:
              (h) =>
                  SpendGuard.quoteLoader =
                      ({String? priceConfigKey}) async =>
                          const SpendQuote(balance: 100000),
          member: false,
        );
        shot(
          'store_confirm',
          const VipStoreScreen(),
          member: false,
          act: (t) async {
            await t.tap(find.text(VipStrings.buy.tr()));
            await _settle(t);
          },
        );
      });
    }
  }
}

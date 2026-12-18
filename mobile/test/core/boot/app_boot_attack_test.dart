// ATTACKS on the boot, kept as regression tests. Each is an attack on "no path to a boot screen that never ends while the server is up"
// and on "an update does not meet the boot", run through the real `AppBoot.gate` with the real `ColorsBloc`. Before the boot stopped
// after three tries they ended in: 69 colour requests in 0.6 s and a gate that never opened (1), 72 of them (2), and a phone with a
// cache one role short and no network stuck on the neutral screen for good although the same cache could be completed from itself (3).
// They end now as they should: three asks and the retry icon on the same neutral screen, no loop; and the app opens at once with
// the role completed, the panel asked once in the background.

import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/presentation/splash/colors_bloc/colors_bloc.dart';

import '../../support/boot_fakes.dart';
import '../../support/panel_colors_fixture.dart';

const Duration _quick = Duration(milliseconds: 5);

void main() {
  late Directory tmp;
  late BootDio dio;
  late List<String> reports;
  AppBootScreen? screen;
  final reportWas = AppBoot.reportTo;
  final noteWas = PanelColors.noteTo;

  setUpAll(() async {
    TestWidgetsFlutterBinding.ensureInitialized();
    tmp = await Directory.systemTemp.createTemp('appgo_boot_attack');
    Hive.init(tmp.path);
    await Hive.openBox(KeysManager.USER_BOX);
    await Hive.openBox(KeysManager.Last_Time_Cache_Box);
    await Hive.openBox('language_bundles');
  });

  tearDownAll(() async {
    await Hive.close();
    try {
      tmp.deleteSync(recursive: true);
    } on FileSystemException {
      // Windows may still hold the box file for a moment.
    }
  });

  setUp(() async {
    await Hive.box(KeysManager.USER_BOX).clear();
    await Hive.box(KeysManager.Last_Time_Cache_Box).clear();
    await Hive.box('language_bundles').clear();
    LanguageCatalog.setForTest(null);
    await HiveManager().saveData(KeysManager.USER_BOX, KeysManager.LANG_CODE_KEY, 'ar');
    await HiveManager().saveData(KeysManager.USER_BOX, KeysManager.LANG_EXPLICIT_KEY, true);
    dio = BootDio();
    screen = null;
    reports = [];
    AppBoot.reportTo = (error, stack, {reason}) => reports.add(reason ?? '');
    PanelColors.noteTo = (_) {};
    PanelColors.resetForTest();
  });

  tearDown(() {
    AppBoot.reportTo = reportWas;
    PanelColors.noteTo = noteWas;
  });

  Future<void> storeTexts() => HiveManager().openBox('language_bundles').then((box) => box.put('ar', {
        'version': 1,
        'strings': {'Other': 'آخر'},
      }));

  /// Runs the gate for [ms] and says whether it opened, how often the panel was asked.
  Future<({bool opened, int asks, Future<bool> gate})> hold(BootPanel panel, {int ms = 600}) async {
    final bloc = ColorsBloc(panel);
    var opened = false;
    final gate = AppBoot.gate(
      show: (put) => screen = put as AppBootScreen,
      fetchColors: () => bloc.fetchAndApplyColors(forceRefresh: true),
      dio: dio,
      retryEvery: _quick,
    );
    // ignore: unawaited_futures
    gate.then((_) => opened = true);
    await Future<void>.delayed(Duration(milliseconds: ms));
    return (opened: opened, asks: panel.asked, gate: gate);
  }

  /// The server is mended: the next ask is answered, and the person taps the retry icon.
  Future<void> mendAndTap(BootPanel panel, Future<bool> gate) async {
    panel.body = null;
    panel.answer = serverAnswer();
    screen!.onRetry!();
    await gate.timeout(const Duration(seconds: 10));
  }

  test('ATTACK 1: the server is up (HTTP 200) but its answer has no palette block (an older backend): three asks, then the retry icon', () async {
    await storeTexts();
    final panel = BootPanel(null)..body = {'background': {'value': '', 'type': ''}, 'nav_icons': <dynamic>[]};
    final r = await hold(panel);

    expect(r.opened, isFalse, reason: 'the first real screen cannot be painted without colours');
    expect(PanelColors.isLoaded, isFalse);
    expect(r.asks, AppBoot.tries, reason: 'it asked 69 times in 0.6 s before: three asks, a pause apart, and it stopped');
    expect(screen!.failed!.value, isTrue, reason: 'the same neutral screen shows the retry icon instead of a circle that turns for good');
    expect(reports, ['boot: the panel answered without colours'], reason: 'the fault is reported, once');

    await mendAndTap(panel, r.gate);
    expect(PanelColors.isLoaded, isTrue);
    expect(panel.asked, AppBoot.tries + 1);
  });

  test('ATTACK 2: the server answers a palette with the brand colour only (no surface, no text in either look): the same', () async {
    await storeTexts();
    final panel = BootPanel(null)
      ..body = {
        'palette': {'version': 'v1', 'light': {'primary': '#C81E5A'}, 'dark': {'primary': '#C81E5A'}},
      };
    final r = await hold(panel);

    expect(r.opened, isFalse);
    expect(PanelColors.isLoaded, isFalse);
    expect(r.asks, AppBoot.tries, reason: 'it asked 72 times before');
    expect(screen!.failed!.value, isTrue);
    expect(reports, ['boot: the panel answered without colours']);

    await mendAndTap(panel, r.gate);
    expect(PanelColors.isLoaded, isTrue);
  });

  test('ATTACK 3: a cache one role short and no network: the app opens, the role completed from the same cache, the panel asked once', () async {
    await storeTexts();
    final short = panelColorsFixture();
    (short['light'] as Map).remove('primary_edge');
    await HiveManager().saveData(KeysManager.USER_BOX, KeysManager.PANEL_PALETTE_KEY, jsonEncode(short));
    dio.online = false;
    PanelColors.restoreCached();
    expect(PanelColors.isLoaded, isTrue, reason: 'restoreCached completes the cache from itself, the way an answer is completed');
    final light = PanelColors.of(Brightness.light);
    expect(light.primaryEdge, light.primary, reason: 'the nearest role of that look');

    final off = BootPanel(null);
    final r = await hold(off, ms: 500);

    expect(r.opened, isTrue, reason: 'it opened: offline, a phone that holds colours still starts');
    expect(screen, isNull, reason: 'no boot screen');
    expect(r.asks, 1, reason: 'one ask, in the background; the network is away, so it stays unanswered');
    expect(reports, isEmpty);

    // the same cache, completed the way an ANSWER is: parseLooks names what it filled
    final looks = PanelPalette.parseLooks(short['light'], short['dark']);
    expect(looks, isNotNull);
    expect(looks!.filled, ['light.primary_edge']);
  });
}

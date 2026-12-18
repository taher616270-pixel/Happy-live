// The app carries no colour. A phone gets them from the panel, keeps the last answer, and paints that on
// every later start; a phone with none (first start, a build that kept no palette, a damaged cache) waits behind ONE neutral screen
// together with the texts of its language.
//
// The boot asks three times (AppBoot.tries), a pause apart. If it has not been answered by then it stops: the same screen shows a retry
// icon (no words, the language is not on the phone yet) and asks again only when it is tapped. It is never a loop of requests, and a
// reply that arrives with no usable colours (an older backend) is reported once.
//
// An answer that carries colours opens the app even when it lacks roles (the nearest role of the same answer fills them, test/core/ui/
// panel_colors_partial_test.dart), and so does a kept answer short of a role an update added: it goes straight in, and the panel is asked
// once, in the background, for the real value. What keeps the neutral screen is no answer at all, or one with nothing legible in it.
//
// Mutations that must turn this red: `PanelColors.restoreCached()` removed from main -> the "straight in" tests are not about it, so
// the guard in test/architecture/no_bundled_colors_test.dart carries that one; `AppBoot.isReady` ignoring `PanelColors.isLoaded`
// -> "a damaged cache goes to the boot"; `_colors` ignoring the answer's failure -> "no network"; the tries without a limit, without a
// pause, or counted wrong; the retry icon never shown or never answered; the report made on every try, made for a network that is away,
// or not made; the background ask missing, made for a complete cache, or made again and again, or waited for by the gate (a panel
// that never answers must not hold the app back); the default pause of the tries not three seconds, or kept after the last try (the
// retry icon late); the default place of the reports not the crash log; the retry icon smaller than the circle, or its target cut
// down to the strokes of the icon.

import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:fake_async/fake_async.dart';
import 'package:flutter/semantics.dart' show SemanticsAction;
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/cache_stamp.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/presentation/splash/colors_bloc/colors_bloc.dart';

import '../../support/boot_fakes.dart';
import '../../support/panel_colors_fixture.dart';

const Duration _quick = Duration(milliseconds: 5);

void main() {
  late Directory tmp;
  late BootDio dio;
  late BootPanel panel;
  late ColorsBloc colorsBloc;
  late List<String> reports;
  late List<String> notes;
  AppBootScreen? screen;
  final reportWas = AppBoot.reportTo;
  final noteWas = PanelColors.noteTo;

  setUpAll(() async {
    TestWidgetsFlutterBinding.ensureInitialized();
    tmp = await Directory.systemTemp.createTemp('appgo_app_boot');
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
    // The person's language is `ar` and was chosen by them: the boot settles nothing and asks for that language's texts only.
    await HiveManager().saveData(KeysManager.USER_BOX, KeysManager.LANG_CODE_KEY, 'ar');
    await HiveManager().saveData(KeysManager.USER_BOX, KeysManager.LANG_EXPLICIT_KEY, true);
    dio = BootDio();
    panel = BootPanel(serverAnswer());
    colorsBloc = ColorsBloc(panel);
    screen = null;
    reports = [];
    notes = [];
    AppBoot.reportTo = (error, stack, {reason}) => reports.add(reason ?? '');
    PanelColors.noteTo = notes.add;
    // The phone that holds nothing: the fixture the test config put in force is not on this phone.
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

  /// What an earlier build kept on the phone (the shape `PanelColors.persist` writes: `#AARRGGBB` per role).
  Future<void> keepColours({String primary = '#C81E5A', String version = 'kept-1'}) async {
    PanelColors.install(serverAnswer(primary: primary, version: version));
    await PanelColors.persist();
    PanelColors.resetForTest();
  }

  /// A kept answer one role short in the light look (an update added `primary_edge`), its brand colour not the fixture's so the
  /// colour a short role is completed with can be told from the panel's own value.
  Future<void> keepShortColours() async {
    final short = panelColorsFixture()..['version'] = 'kept-short';
    (short['light'] as Map)['primary'] = '#112233';
    (short['light'] as Map).remove('primary_edge');
    await HiveManager().saveData(KeysManager.USER_BOX, KeysManager.PANEL_PALETTE_KEY, jsonEncode(short));
  }

  Future<void> start() async => PanelColors.restoreCached();

  Future<bool> gate(List<String> log, {Duration retryEvery = _quick}) => AppBoot.gate(
        show: (put) {
          log.add('boot screen ${put.runtimeType}');
          screen = put as AppBootScreen;
        },
        fetchColors: () {
          log.add('ask colours');
          return colorsBloc.fetchAndApplyColors(forceRefresh: true);
        },
        dio: dio,
        retryEvery: retryEvery,
      );

  /// True while the screen shows the retry icon: the boot has stopped asking.
  bool stopped() => screen?.failed?.value ?? false;

  /// A tap on the retry icon.
  void tap() => screen!.onRetry!();

  group('a phone that holds the colours and the texts goes straight in', () {
    test('nothing is shown and nothing is asked', () async {
      await keepColours();
      await storeTexts();
      await start();

      final log = <String>[];
      expect(await AppBoot.isReady(), isTrue);
      expect(await gate(log), isFalse);

      expect(log, isEmpty, reason: 'no boot screen, no request');
      expect(dio.asked, isEmpty);
      expect(panel.asked, 0);
      expect(PanelColors.of(Brightness.light).primary, const Color(0xFFC81E5A));
      expect(PanelColors.version, 'kept-1');
      expect(PanelColors.keptAnswerWasShort, isFalse);
      expect(reports, isEmpty);
    });

    test('also when the cache is the one an older build wrote: the update does not meet the boot', () async {
      // Written by hand in the shape of the build before this one, not through today's persist().
      final fixture = panelColorsFixture();
      String argb(Map<String, dynamic> look) => jsonEncode({
            for (final e in look.entries) e.key: '#${(Methods.safeHexColor(e.value as String)!).toARGB32().toRadixString(16).padLeft(8, '0')}',
          });
      final kept = '{"version":"build-41","light":${argb(fixture['light'] as Map<String, dynamic>)},"dark":${argb(fixture['dark'] as Map<String, dynamic>)}}';
      await HiveManager().saveData(KeysManager.USER_BOX, KeysManager.PANEL_PALETTE_KEY, kept);
      await storeTexts();
      await start();

      final log = <String>[];
      expect(await gate(log), isFalse);
      expect(log, isEmpty);
      expect(PanelColors.version, 'build-41');
      expect(panel.asked, 0);
    });
  });

  group('a phone that holds no colours waits behind the boot screen', () {
    test('the screen is handed the app own light or dark: null while the app knows none', () async {
      await start();
      await gate(<String>[]);
      expect(screen!.brightness, isNull, reason: 'the app has no answer yet: the screen follows the phone');
    });

    test('a pick of the user (or a theme light by default) reaches the first screen', () async {
      AppThemeMode.setForTest(ThemeChoice.light);
      addTearDown(() => AppThemeMode.setForTest(null));
      await start();
      await gate(<String>[]);
      expect(screen!.brightness, Brightness.light);
    });

    test('first start with the network: the screen, then the colours of the panel answer, then the first real screen', () async {
      final log = <String>[];
      await start();
      expect(PanelColors.isLoaded, isFalse);
      expect(await AppBoot.isReady(), isFalse);

      expect(await gate(log), isTrue);

      expect(log.first, 'boot screen AppBootScreen', reason: 'the screen is up before anything is asked');
      expect(log, contains('ask colours'));
      expect(PanelColors.isLoaded, isTrue, reason: 'the gate opens only when the colours are in force');
      expect(PanelColors.of(Brightness.light).primary, const Color(0xFFC81E5A));
      expect(PanelColors.of(Brightness.dark).primary, const Color(0xFFC81E5A));
      expect(PanelColors.version, 'srv-1');
      expect(await LanguageBundles.has('ar'), isTrue, reason: 'the texts came behind the same screen');
      expect(PanelColors.hasCachedAnswer, isTrue, reason: 'the next start finds them on the phone');
      expect(stopped(), isFalse, reason: 'it never had to stop');
      expect(reports, isEmpty);
    });

    testWidgets('the first real screen paints with the panel answer, from its first frame', (tester) async {
      final shown = <Widget>[];
      await tester.runAsync(() => AppBoot.gate(
            show: shown.add,
            fetchColors: () => colorsBloc.fetchAndApplyColors(forceRefresh: true),
            dio: dio,
            retryEvery: _quick,
          ));
      expect(shown.single, isA<AppBootScreen>());

      await tester.pumpWidget(Directionality(
        textDirection: TextDirection.ltr,
        child: Builder(builder: (context) => ColoredBox(color: ColorManager.role.primary)),
      ));
      expect(tester.widget<ColoredBox>(find.byType(ColoredBox)).color, const Color(0xFFC81E5A));
    });

    test('the next start finds the answer on the phone and goes straight in', () async {
      await start();
      await gate(<String>[]);
      final firstStartAsks = panel.asked;
      expect(firstStartAsks, 1);

      PanelColors.resetForTest(); // the process is gone; the phone remembers
      await start();
      final log = <String>[];
      expect(await gate(log), isFalse);
      expect(log, isEmpty);
      expect(panel.asked, firstStartAsks, reason: 'not asked again');
    });

    test('a damaged cache goes to the boot, and the panel answer replaces it', () async {
      await storeTexts();
      for (final damaged in ['{not json', '[]', '{"light": 3, "dark": 4}']) {
        await HiveManager().saveData(KeysManager.USER_BOX, KeysManager.PANEL_PALETTE_KEY, damaged);
        PanelColors.resetForTest();
        await start();
        expect(await AppBoot.isReady(), isFalse, reason: 'cache $damaged');
      }

      final log = <String>[];
      expect(await gate(log), isTrue);
      expect(log.first, 'boot screen AppBootScreen');
      expect(PanelColors.of(Brightness.dark).primary, const Color(0xFFC81E5A));

      PanelColors.resetForTest();
      await start();
      expect(PanelColors.isLoaded, isTrue, reason: 'what replaced the damaged cache reads back');
    });

    test('a kept answer with nothing legible in it (the brand colour only) is no answer: it goes to the boot', () async {
      await HiveManager().saveData(
        KeysManager.USER_BOX,
        KeysManager.PANEL_PALETTE_KEY,
        jsonEncode({'version': 'kept-brand', 'light': {'primary': '#112233'}, 'dark': {'primary': '#112233'}}),
      );
      await storeTexts();
      await start();
      expect(PanelColors.isLoaded, isFalse, reason: 'nothing to complete it from');
      expect(PanelColors.keptAnswerWasShort, isFalse);
      expect(await AppBoot.isReady(), isFalse);

      expect(await gate(<String>[]), isTrue);
      expect(PanelColors.of(Brightness.light).primary, const Color(0xFFC81E5A));
      expect(PanelColors.version, 'srv-1');
    });

    test('an answer that lacks roles opens the app, and the next start finds the whole answer on the phone', () async {
      final short = serverAnswer(version: 'short-1');
      for (final look in ['light', 'dark']) {
        (short[look] as Map).removeWhere((role, _) => const ['field', 'shimmer_highlight', 'scrim', 'primary_edge', 'on_header'].contains(role));
      }
      panel.answer = short;
      await start();

      final log = <String>[];
      expect(await gate(log), isTrue);

      expect(log.first, 'boot screen AppBootScreen');
      expect(PanelColors.isLoaded, isTrue, reason: 'colours without every role are still an answer: the boot ends');
      expect(panel.asked, 1, reason: 'one answer was enough');
      final light = PanelColors.of(Brightness.light);
      expect(light.field, light.card, reason: 'the role the answer lacked takes its nearest');
      expect(light.primaryEdge, light.primary);
      expect(PanelColors.version, 'short-1');
      expect(notes.length, 1, reason: 'the panel is told once that it lacked roles');

      PanelColors.resetForTest(); // the process is gone; the phone remembers the whole answer
      await start();
      expect(PanelColors.isLoaded, isTrue);
      expect(await gate(<String>[]), isFalse, reason: 'straight in, nothing asked');
      expect(panel.asked, 1);
    });

    testWidgets('the first real screen paints with the nearest role in place of the one the answer lacked', (tester) async {
      final short = serverAnswer();
      for (final look in ['light', 'dark']) {
        (short[look] as Map).remove('field');
      }
      panel.answer = short;
      await tester.runAsync(() => AppBoot.gate(
            show: (_) {},
            fetchColors: () => colorsBloc.fetchAndApplyColors(forceRefresh: true),
            dio: dio,
            retryEvery: _quick,
          ));

      await tester.pumpWidget(Directionality(
        textDirection: TextDirection.ltr,
        child: Builder(builder: (context) => ColoredBox(color: ColorManager.role.field)),
      ));
      expect(tester.widget<ColoredBox>(find.byType(ColoredBox)).color, ColorManager.role.card);
      expect(tester.takeException(), isNull);
    });

    test('a phone updated from a build that kept no palette (stamped, no colours) is asked for them once, at the boot', () async {
      await BaseStamps.colors.save();
      await storeTexts();
      await start();
      expect(PanelColors.hasCachedAnswer, isFalse);

      expect(await gate(<String>[]), isTrue);
      expect(panel.asked, 1);

      PanelColors.resetForTest();
      await start();
      expect(await gate(<String>[]), isFalse, reason: 'the answer kept on the phone ends the asking');
      expect(panel.asked, 1);
    });
  });

  group('a kept answer one role short (an update added a role) does not meet the boot', () {
    test('it goes straight in with the nearest role, and the panel is asked once, in the background, for the real value', () async {
      final fixture = panelColorsFixture();
      await keepShortColours();
      await storeTexts();
      await start();

      expect(PanelColors.isLoaded, isTrue, reason: 'completed from its nearest role, not refused');
      expect(PanelColors.keptAnswerWasShort, isTrue);
      expect(await AppBoot.isReady(), isTrue);
      final before = PanelColors.of(Brightness.light);
      expect(before.primaryEdge, const Color(0xFF112233), reason: 'until the panel answers, the role it lacked takes the brand colour');
      expect(before.primaryEdge, before.primary);
      expect(notes, isEmpty, reason: 'the panel is not at fault: an update added the role');

      panel.answer = serverAnswer(version: 'srv-2');
      final log = <String>[];
      expect(await gate(log), isFalse);
      expect(log.where((e) => e.startsWith('boot screen')), isEmpty, reason: 'the app opens: no boot screen');

      String kept() => HiveManager().getData<String>(KeysManager.USER_BOX, KeysManager.PANEL_PALETTE_KEY) ?? '';
      await _until(() => kept().contains('srv-2'));
      expect(panel.asked, 1, reason: 'one ask');
      final after = PanelColors.of(Brightness.light);
      expect(after.primaryEdge, Methods.safeHexColor((fixture['light'] as Map)['primary_edge'] as String), reason: "the panel's own value replaced the stand-in");
      expect(after.primaryEdge, isNot(after.primary));
      expect(reports, isEmpty);

      PanelColors.resetForTest(); // the process is gone; the phone remembers the whole answer
      await start();
      expect(PanelColors.keptAnswerWasShort, isFalse, reason: 'the panel\'s answer was kept whole: nothing is short any more');
      expect(await gate(<String>[]), isFalse);
      expect(panel.asked, 1, reason: 'a complete answer on the phone is not asked for again');
      expect(PanelColors.of(Brightness.light).primaryEdge, Methods.safeHexColor((fixture['light'] as Map)['primary_edge'] as String));
    });

    test('when the panel sends exactly what was filled in, the answer is kept whole all the same: the next start does not ask again', () async {
      final short = panelColorsFixture(); // its primary_edge is its primary: the panel's answer changes nothing in force
      (short['light'] as Map).remove('primary_edge');
      await HiveManager().saveData(KeysManager.USER_BOX, KeysManager.PANEL_PALETTE_KEY, jsonEncode(short));
      await storeTexts();
      await start();
      panel.answer = panelColorsFixture();

      expect(await gate(<String>[]), isFalse);

      String keptLight() => '${(jsonDecode(HiveManager().getData<String>(KeysManager.USER_BOX, KeysManager.PANEL_PALETTE_KEY) ?? '{"light":{}}') as Map)['light']}';
      await _until(() => keptLight().contains('primary_edge'));
      expect(panel.asked, 1);

      PanelColors.resetForTest(); // the process is gone
      await start();
      expect(PanelColors.keptAnswerWasShort, isFalse);
      expect(await gate(<String>[]), isFalse);
      expect(panel.asked, 1, reason: 'a whole answer on the phone: nothing to ask');
    });

    test('without the network it goes straight in all the same, asks once, and does not keep asking', () async {
      await keepShortColours();
      await storeTexts();
      panel.answer = null;
      dio.online = false;
      await start();

      final log = <String>[];
      expect(await gate(log), isFalse);
      expect(log.where((e) => e.startsWith('boot screen')), isEmpty, reason: 'offline, a phone that holds colours still opens');

      await _until(() => panel.asked == 1);
      await Future<void>.delayed(const Duration(milliseconds: 100)); // twenty retry intervals: a loop would ask again
      expect(panel.asked, 1, reason: 'one ask in the background; the next start asks again');
      expect(dio.asked, isEmpty, reason: 'the texts are on the phone');
      expect(PanelColors.isLoaded, isTrue);
      expect(PanelColors.keptAnswerWasShort, isTrue, reason: 'the stand-in stays until the panel can be reached');
      expect(reports, isEmpty, reason: 'a network that is away is not a fault to report');
    });

    test('the texts missing too: the boot screen is up for them, the colours are not asked behind it, and the panel is asked after', () async {
      await keepShortColours();
      await start();
      expect(await AppBoot.isReady(), isFalse, reason: 'the texts are not on the phone');

      final log = <String>[];
      expect(await gate(log), isTrue);
      expect(log.first, 'boot screen AppBootScreen');
      await _until(() => panel.asked == 1);
      expect(log.where((e) => e == 'ask colours').length, 1, reason: 'asked once, in the background, after the boot');
      expect(await LanguageBundles.has('ar'), isTrue);
    });

    test('a background ask that throws is reported and nothing else happens', () async {
      await keepShortColours();
      await storeTexts();
      await start();

      final booted = await AppBoot.gate(
        show: (_) => fail('the app opens, no boot screen'),
        fetchColors: () async => throw StateError('the colours layer broke'),
        dio: dio,
        retryEvery: _quick,
      );

      expect(booted, isFalse);
      await _until(() => reports.isNotEmpty);
      expect(reports, ['boot: the panel colours could not be refreshed']);
      expect(PanelColors.isLoaded, isTrue);
    });

    test('a background ask that never answers does not hold the app: it opens at once, no boot screen', () async {
      await keepShortColours();
      await storeTexts();
      await start();
      final never = Completer<bool>();
      var asked = 0;
      final log = <String>[];

      final booted = await AppBoot.gate(
        show: (_) => log.add('boot screen'),
        fetchColors: () {
          asked++;
          return never.future;
        },
        dio: dio,
        retryEvery: _quick,
      ).timeout(const Duration(seconds: 2));

      expect(booted, isFalse);
      expect(log, isEmpty);
      expect(asked, 1, reason: 'the panel is asked all the same, in the background');
      expect(PanelColors.isLoaded, isTrue);
    });

    test('with the texts missing too, a background ask that never answers does not hold the boot screen either', () async {
      await keepShortColours();
      await start();
      final never = Completer<bool>();
      var asked = 0;
      final log = <String>[];

      final booted = await AppBoot.gate(
        show: (_) => log.add('boot screen'),
        fetchColors: () {
          asked++;
          return never.future;
        },
        dio: dio,
        retryEvery: _quick,
      ).timeout(const Duration(seconds: 10)); // the boot stores the texts it fetched: real file work, unlike the test before

      expect(booted, isTrue, reason: 'the boot screen was up for the texts, and goes down when they are in');
      expect(log, ['boot screen']);
      expect(asked, 1, reason: 'the colours are on the phone: asked once, after the boot, in the background');
      expect(await LanguageBundles.has('ar'), isTrue);
    });
  });

  group('a panel that cannot give the colours: three tries, then the retry icon, never a loop', () {
    test('the boot asks three times before it stops (after 3 tries, an error state with a retry button)', () {
      expect(AppBoot.tries, 3);
    });

    test('its reports go to the crash log, unless a test names another place', () {
      expect(reportWas, same(Methods.recordNonFatal));
    });

    test('with no pause named the tries are three seconds apart, and the retry icon is up the moment the third has failed', () async {
      await storeTexts();
      await start();
      var asks = 0;

      fakeAsync((time) {
        late AppBootScreen up;
        unawaited(AppBoot.gate(
          show: (put) => up = put as AppBootScreen,
          fetchColors: () async {
            asks++;
            return false;
          },
          dio: dio,
        ));

        time.flushMicrotasks();
        expect(asks, 1, reason: 'the first try is made at once');
        time.elapse(const Duration(milliseconds: 2999));
        expect(asks, 1, reason: 'the second one waits for three seconds');
        time.elapse(const Duration(milliseconds: 1));
        expect(asks, 2);
        expect(up.failed!.value, isFalse);
        time.elapse(const Duration(milliseconds: 2999));
        expect(asks, 2, reason: 'and the third waits three more');
        time.elapse(const Duration(milliseconds: 1));
        expect(asks, 3);
        expect(up.failed!.value, isTrue, reason: 'no pause after the last try: the icon is up as soon as it has failed');
        time.elapse(const Duration(hours: 1));
        expect(asks, 3, reason: 'it has stopped asking');
      });
    });

    final replies = <String, Map<String, dynamic>>{
      'an older backend answers HTTP 200 with no palette block': {
        'background': {'value': '', 'type': ''},
        'nav_icons': <dynamic>[],
      },
      'the answer carries the brand colour only, no surface and no text in either look': {
        'palette': {'version': 'v1', 'light': {'primary': '#C81E5A'}, 'dark': {'primary': '#C81E5A'}},
      },
      'the answer is a palette whose looks are empty': {
        'palette': {'version': 'empty', 'light': <String, dynamic>{}, 'dark': <String, dynamic>{}},
      },
    };

    for (final reply in replies.entries) {
      test(reply.key, () async {
        await storeTexts();
        panel.body = reply.value;
        await start();
        var opened = false;
        final booting = gate(<String>[]).then((_) => opened = true);

        await _until(stopped);
        expect(panel.asked, AppBoot.tries, reason: 'the retry icon comes after the third try, not before');
        await Future<void>.delayed(const Duration(milliseconds: 100)); // twenty retry intervals: a loop would ask again
        expect(panel.asked, AppBoot.tries, reason: 'it stopped asking');
        expect(opened, isFalse);
        expect(PanelColors.isLoaded, isFalse);
        expect(reports, ['boot: the panel answered without colours'], reason: 'once, though it was answered three times');

        panel.body = null; // the backend is mended: the tap ends it
        panel.answer = serverAnswer();
        tap();
        await booting.timeout(const Duration(seconds: 10));
        expect(PanelColors.isLoaded, isTrue);
        expect(panel.asked, AppBoot.tries + 1);
        expect(stopped(), isFalse);
        expect(reports.length, 1);
      });
    }

    test('a tap on the retry icon starts three new tries; the report does not come again', () async {
      await storeTexts();
      panel.body = {'nav_icons': <dynamic>[]};
      await start();
      final booting = gate(<String>[]);

      await _until(stopped);
      expect(panel.asked, AppBoot.tries);

      tap();
      await _until(() => panel.asked == 2 * AppBoot.tries && stopped());
      await Future<void>.delayed(const Duration(milliseconds: 100));
      expect(panel.asked, 2 * AppBoot.tries, reason: 'the second round is three tries too, then it stops again');
      expect(reports.length, 1, reason: 'once per boot, not once per round');

      panel.body = null;
      panel.answer = serverAnswer();
      tap();
      await booting.timeout(const Duration(seconds: 10));
      expect(panel.asked, 2 * AppBoot.tries + 1);
    });

    test('a second tap on the icon while the boot starts again does nothing', () async {
      await storeTexts();
      panel.answer = null;
      await start();
      final booting = gate(<String>[]);

      await _until(stopped);
      tap();
      tap();
      await _until(() => panel.asked == 2 * AppBoot.tries && stopped());
      await Future<void>.delayed(const Duration(milliseconds: 100));
      expect(panel.asked, 2 * AppBoot.tries, reason: 'one round for two taps');

      panel.answer = serverAnswer();
      tap();
      await booting.timeout(const Duration(seconds: 10));
    });

    test('the tries are a pause apart, so a failing panel is not hammered', () async {
      await storeTexts();
      panel.answer = null;
      await start();
      const pause = Duration(milliseconds: 80);
      final booting = gate(<String>[], retryEvery: pause);

      await _until(stopped);
      expect(panel.askedAt.length, AppBoot.tries);
      for (var i = 1; i < panel.askedAt.length; i++) {
        expect(panel.askedAt[i] - panel.askedAt[i - 1], greaterThanOrEqualTo(pause - const Duration(milliseconds: 15)), reason: 'try ${i + 1} came after the pause');
      }

      panel.answer = serverAnswer();
      tap();
      await booting.timeout(const Duration(seconds: 10));
    });
  });

  group('no network', () {
    test('the first start tries three times, then offers the retry icon, and goes on when the network is back and the icon is tapped', () async {
      panel.answer = null;
      dio.online = false;
      await start();

      final log = <String>[];
      var opened = false;
      final booting = gate(log).then((_) => opened = true);

      await _until(stopped);
      expect(panel.asked, AppBoot.tries);
      expect(dio.asked.length, AppBoot.tries, reason: 'the language list, once per try');
      await Future<void>.delayed(const Duration(milliseconds: 100));
      expect(panel.asked, AppBoot.tries, reason: 'no network is no loop either');
      expect(dio.asked.length, AppBoot.tries);
      expect(opened, isFalse, reason: 'no colours, no texts: the gate stays shut');
      expect(PanelColors.isLoaded, isFalse);
      expect(log.where((e) => e.startsWith('boot screen')).length, 1, reason: 'one screen, not one per try');
      expect(reports, isEmpty, reason: 'a network that is away is not a fault to report');

      panel.answer = serverAnswer();
      dio.online = true;
      tap();
      await booting.timeout(const Duration(seconds: 10));
      expect(opened, isTrue);
      expect(PanelColors.of(Brightness.light).primary, const Color(0xFFC81E5A));
      expect(await LanguageBundles.has('ar'), isTrue);
      expect(reports, isEmpty);
    });

    test('the colours that came while the texts did not are not asked for again', () async {
      dio.online = false;
      await start();
      final booting = gate(<String>[]);

      await _until(stopped);
      expect(PanelColors.isLoaded, isTrue);
      expect(panel.asked, 1, reason: 'only what is still missing is asked');
      expect(dio.asked.length, AppBoot.tries);

      dio.online = true;
      tap();
      await booting.timeout(const Duration(seconds: 10));
      expect(panel.asked, 1);
    });

    test('the texts that are on the phone are not asked for while only the colours are missing', () async {
      await storeTexts();
      panel.answer = null;
      await start();
      var opened = false;
      final booting = gate(<String>[]).then((_) => opened = true);

      await _until(stopped);
      expect(panel.asked, AppBoot.tries);
      expect(opened, isFalse);
      expect(dio.asked, isEmpty, reason: 'the language is not the one that is missing');

      panel.answer = serverAnswer();
      tap();
      await booting.timeout(const Duration(seconds: 10));
    });

    test('a colours fetch that throws is a try that failed, reported, and the next try still comes', () async {
      var asks = 0;
      await storeTexts();
      await start();
      final booting = AppBoot.gate(
        show: (_) {},
        fetchColors: () async {
          if (++asks < 3) throw StateError('the colours layer broke');
          return colorsBloc.fetchAndApplyColors(forceRefresh: true);
        },
        dio: dio,
        retryEvery: _quick,
      );
      await booting.timeout(const Duration(seconds: 10));
      expect(asks, 3, reason: 'two tries threw, the third was answered');
      expect(PanelColors.isLoaded, isTrue);
      expect(reports, ['boot: the panel colours could not be applied', 'boot: the panel colours could not be applied']);
    });
  });

  group('the boot screen', () {
    testWidgets('is white on a light phone and black on a dark one, fills the screen and reads no role', (tester) async {
      addTearDown(tester.platformDispatcher.clearAllTestValues);
      expect(PanelColors.isLoaded, isFalse, reason: 'it has to paint with nothing in force');

      for (final (mode, expected) in [(Brightness.light, Colors.white), (Brightness.dark, Colors.black)]) {
        tester.platformDispatcher.platformBrightnessTestValue = mode;
        await tester.pumpWidget(const AppBootScreen());
        expect(tester.widget<ColoredBox>(find.byType(ColoredBox)).color, expected, reason: '$mode');
        expect(tester.getSize(find.byType(ColoredBox)), tester.view.physicalSize / tester.view.devicePixelRatio);
        expect(tester.takeException(), isNull);
      }
    });

    testWidgets('shows a loading circle in the middle, so an empty screen does not read as a crash: the other of the two screen colours', (tester) async {
      addTearDown(tester.platformDispatcher.clearAllTestValues);
      for (final (mode, ground, circle) in [
        (Brightness.light, Colors.white, Colors.black),
        (Brightness.dark, Colors.black, Colors.white),
      ]) {
        tester.platformDispatcher.platformBrightnessTestValue = mode;
        await tester.pumpWidget(const AppBootScreen());
        final spinner = find.byType(CircularProgressIndicator);
        expect(spinner, findsOneWidget, reason: '$mode');
        expect(tester.widget<CircularProgressIndicator>(spinner).color, circle, reason: 'worked out from the ground, $mode');
        expect(AppBootScreen.circleOn(ground), circle);
        expect(tester.getCenter(spinner), tester.getCenter(find.byType(ColoredBox)), reason: 'in the middle of the screen');
        await tester.pump(const Duration(milliseconds: 700));
        expect(tester.takeException(), isNull, reason: 'it turns');
      }
    });

    testWidgets('writes nothing else: no text, no logo, no icon while it is asking', (tester) async {
      await tester.pumpWidget(const AppBootScreen());
      expect(find.byType(Text), findsNothing);
      expect(find.byType(Image), findsNothing);
      expect(find.byType(Icon), findsNothing);
    });

    testWidgets('once the boot has stopped asking the circle gives way to a retry icon, in the circle\'s colour, with its sentence; a tap asks again', (tester) async {
      addTearDown(tester.platformDispatcher.clearAllTestValues);
      final failed = ValueNotifier<bool>(false);
      var taps = 0;
      for (final (mode, circle) in [(Brightness.light, Colors.black), (Brightness.dark, Colors.white)]) {
        tester.platformDispatcher.platformBrightnessTestValue = mode;
        failed.value = false;
        await tester.pumpWidget(AppBootScreen(failed: failed, onRetry: () => taps++));
        expect(find.byType(CircularProgressIndicator), findsOneWidget, reason: '$mode: asking');
        expect(find.byIcon(Icons.refresh_rounded), findsNothing, reason: '$mode: asking');

        failed.value = true;
        await tester.pump();
        expect(find.byType(CircularProgressIndicator), findsNothing, reason: '$mode: stopped');
        final icon = find.byIcon(Icons.refresh_rounded);
        expect(icon, findsOneWidget, reason: '$mode: stopped');
        expect(tester.widget<Icon>(icon).color, circle, reason: '$mode: the colour that stands apart from the ground');
        expect(tester.getCenter(find.byType(Column)), tester.getCenter(find.byType(ColoredBox)), reason: 'the icon and its sentence together in the middle');
        expect(find.byType(Text), findsOneWidget, reason: 'the one sentence of the code, beside the icon');
        expect(tester.takeException(), isNull);

        final before = taps;
        await tester.tap(icon);
        expect(taps, before + 1, reason: '$mode: a tap asks again');

        failed.value = false;
        await tester.pump();
        expect(find.byType(CircularProgressIndicator), findsOneWidget, reason: '$mode: asking again');
        expect(find.byIcon(Icons.refresh_rounded), findsNothing);
      }
    });

    testWidgets('the retry icon is the size of the circle it replaces, inside a target of 56, and a tap anywhere on the target asks again', (tester) async {
      var taps = 0;
      await tester.pumpWidget(AppBootScreen(failed: ValueNotifier<bool>(true), onRetry: () => taps++));

      expect(tester.getSize(find.byIcon(Icons.refresh_rounded)), const Size.square(32));
      final target = tester.getRect(find.byType(GestureDetector));
      expect(target.width, greaterThanOrEqualTo(48), reason: 'a finger needs 48 logical pixels at the least');
      expect(target.height, greaterThanOrEqualTo(48));
      final inside = target.deflate(2);
      for (final corner in [inside.topLeft, inside.topRight, inside.bottomLeft, inside.bottomRight]) {
        await tester.tapAt(corner);
      }
      expect(taps, 4, reason: 'the target is the whole square, not only the strokes of the icon');
    });

    testWidgets('the retry icon is a button for the screen reader, and says nothing a language would have to translate', (tester) async {
      final handle = tester.ensureSemantics();
      await tester.pumpWidget(AppBootScreen(failed: ValueNotifier<bool>(true), onRetry: () {}));
      final node = tester.getSemantics(find.byType(GestureDetector));
      expect(node.flagsCollection.isButton, isTrue);
      expect(node.getSemanticsData().hasAction(SemanticsAction.tap), isTrue);
      expect(node.label, isEmpty);
      handle.dispose();
    });

    testWidgets('the screen the gate puts up turns into the retry icon after the third try, and back into the circle on a tap', (tester) async {
      panel.body = {'nav_icons': <dynamic>[]};
      final shown = <Widget>[];
      late Future<bool> booting;
      await tester.runAsync(() async {
        await storeTexts();
        await start();
        booting = AppBoot.gate(
          show: shown.add,
          fetchColors: () => colorsBloc.fetchAndApplyColors(forceRefresh: true),
          dio: dio,
          retryEvery: const Duration(milliseconds: 200),
        );
        await _until(() => shown.isNotEmpty && (shown.single as AppBootScreen).failed!.value, within: const Duration(seconds: 20));
      });
      await tester.pumpWidget(shown.single);
      expect(find.byType(CircularProgressIndicator), findsNothing);
      expect(find.byIcon(Icons.refresh_rounded), findsOneWidget);

      await tester.tap(find.byIcon(Icons.refresh_rounded));
      await tester.runAsync(() => _until(() => panel.asked == AppBoot.tries + 1));
      await tester.pump();
      expect(find.byType(CircularProgressIndicator), findsOneWidget, reason: 'asking again');
      expect(find.byIcon(Icons.refresh_rounded), findsNothing);

      await tester.runAsync(() => _until(() => (shown.single as AppBootScreen).failed!.value, within: const Duration(seconds: 20)));
      await tester.pump();
      expect(find.byIcon(Icons.refresh_rounded), findsOneWidget, reason: 'stopped again after three more tries');

      panel.body = null;
      panel.answer = serverAnswer();
      await tester.tap(find.byIcon(Icons.refresh_rounded));
      await tester.runAsync(() => booting.timeout(const Duration(seconds: 10)));
      expect(PanelColors.isLoaded, isTrue);
    });
  });
}

Future<void> _until(bool Function() condition, {Duration within = const Duration(seconds: 10)}) async {
  final deadline = DateTime.now().add(within);
  while (!condition()) {
    if (DateTime.now().isAfter(deadline)) fail('waited ${within.inSeconds}s for a condition that never came');
    await Future<void>.delayed(const Duration(milliseconds: 5));
  }
}

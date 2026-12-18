import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/look.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/setting/presentation/appearance/appearance_screen.dart';

/// The three choices: the screen offers them, a pick is kept in Hive and drives
/// [AppThemeMode], and the system pick follows the device.
void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  late Directory hiveDir;

  setUpAll(() async {
    hiveDir = await Directory.systemTemp.createTemp('appgo_appearance_test');
    Hive.init('${hiveDir.path}/hive');
    await Hive.openBox(KeysManager.USER_BOX);
  });

  tearDownAll(() async {
    await Hive.close();
    try {
      hiveDir.deleteSync(recursive: true);
    } on FileSystemException {
      // left for the OS temp cleanup
    }
  });

  setUp(() async {
    await Hive.box(KeysManager.USER_BOX).clear();
    AppThemeMode.setForTest(ThemeChoice.system);
  });

  tearDown(() {
    AppThemeMode.setForTest(null);
    Look.reset();
  });

  Future<void> show(WidgetTester tester, {VoidCallback? onApplied}) async {
    await tester.pumpWidget(
      ScreenUtilInit(
        designSize: const Size(390, 844),
        builder: (_, __) =>
            MaterialApp(home: AppearanceScreen(onApplied: onApplied ?? () {})),
      ),
    );
    await tester.pump();
  }


  testWidgets('a pick is kept in Hive and becomes the look', (tester) async {
    var applied = 0;
    await show(tester, onApplied: () => applied++);

    // The tap starts a real file write: run it (and wait for it) outside fake time.
    await tester.runAsync(() async {
      await tester.tap(find.byKey(const ValueKey('appearance_dark')));
      await Future<void>.delayed(const Duration(milliseconds: 200));
    });
    await tester.pump();

    expect(AppThemeMode.choice, ThemeChoice.dark);
    expect(AppThemeMode.brightness, Brightness.dark);
    expect(
      Hive.box(KeysManager.USER_BOX).get(KeysManager.THEME_CHOICE_KEY),
      'dark',
    );
    expect(applied, 1);

    await tester.runAsync(() async {
      await tester.tap(find.byKey(const ValueKey('appearance_light')));
      await Future<void>.delayed(const Duration(milliseconds: 200));
    });
    await tester.pump();
    expect(AppThemeMode.brightness, Brightness.light);
    expect(
      Hive.box(KeysManager.USER_BOX).get(KeysManager.THEME_CHOICE_KEY),
      'light',
    );
  });

  testWidgets('a theme that says `light` makes the system pick read light on a dark device; a pick of the user still wins', (tester) async {
    tester.platformDispatcher.platformBrightnessTestValue = Brightness.dark;
    addTearDown(tester.platformDispatcher.clearPlatformBrightnessTestValue);
    expect(AppThemeMode.brightness, Brightness.dark, reason: 'no theme: the device');

    Look.apply({themesModePoint: themesModeLight});
    expect(AppThemeMode.brightness, Brightness.light);

    AppThemeMode.setForTest(ThemeChoice.dark);
    expect(AppThemeMode.brightness, Brightness.dark, reason: 'the user picked dark');

    AppThemeMode.setForTest(ThemeChoice.system);
    Look.apply({themesModePoint: 'follow'});
    expect(AppThemeMode.brightness, Brightness.dark, reason: 'any other answer follows the device');
  });

  testWidgets('a look that arrives late redraws the app (the colours notifier ticks), and a light theme is kept for the first screen of the next start', (tester) async {
    await tester.runAsync(() => Hive.box(KeysManager.USER_BOX).put(KeysManager.THEME_LIGHT_DEFAULT_KEY, true));
    tester.platformDispatcher.platformBrightnessTestValue = Brightness.dark;
    addTearDown(tester.platformDispatcher.clearPlatformBrightnessTestValue);
    await tester.runAsync(AppThemeMode.initialise);
    expect(AppThemeMode.brightness, Brightness.light, reason: 'kept from the last start, before the answer');

    // the write the change starts is a real file write: run it (and wait for it) outside fake time
    final before = ConstantsManager.colorsNotifier.value;
    await tester.runAsync(() async {
      Look.apply({'layout.bottom_bar': 'mico'});
      await Future<void>.delayed(const Duration(milliseconds: 100));
    });
    expect(ConstantsManager.colorsNotifier.value, before + 1, reason: 'a look arrived: draw again');
    expect(AppThemeMode.brightness, Brightness.dark, reason: 'the answer has no light mode: the phone');
    expect(Hive.box(KeysManager.USER_BOX).get(KeysManager.THEME_LIGHT_DEFAULT_KEY), false);

    await tester.runAsync(() async {
      Look.apply({themesModePoint: themesModeLight});
      await Future<void>.delayed(const Duration(milliseconds: 100));
    });
    expect(AppThemeMode.brightness, Brightness.light);
    expect(Hive.box(KeysManager.USER_BOX).get(KeysManager.THEME_LIGHT_DEFAULT_KEY), true);
  });
}

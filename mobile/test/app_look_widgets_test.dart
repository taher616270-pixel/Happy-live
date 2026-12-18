import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

/// The pieces that carry the look from the setting to the screen: the app's look scope
/// (theme mode, system bars).
void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  late Directory hiveDir;

  setUpAll(() async {
    hiveDir = await Directory.systemTemp.createTemp('appgo_look_widgets');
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
  });

  tearDown(() {
    AppThemeMode.setForTest(null);
  });

  Widget scaled(Widget child) => ScreenUtilInit(
    designSize: const Size(390, 844),
    builder: (_, __) => child,
  );

  group('AppLook (what the MaterialApp is built from)', () {
    Future<List<AppLookData>> pumpLook(WidgetTester tester) async {
      final seen = <AppLookData>[];
      await tester.pumpWidget(
        scaled(
          AppLook(
            builder: (context, look) {
              seen.add(look);
              return const SizedBox();
            },
          ),
        ),
      );
      return seen;
    }

    testWidgets('it rebuilds when the look changes, and only then', (
      tester,
    ) async {
      AppThemeMode.setForTest(ThemeChoice.light);
      final seen = await pumpLook(tester);
      final before = seen.length;
      await tester.pump();
      expect(seen.length, before);

      AppThemeMode.setForTest(ThemeChoice.dark);
      ConstantsManager.colorsNotifier.value++;
      await tester.pump();
      expect(seen.length, before + 1);
      expect(seen.last.themeMode, ThemeMode.dark);
    });
  });
}

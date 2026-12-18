import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';

void main() {
  late Directory tmp;
  setUpAll(() async {
    tmp = await Directory.systemTemp.createTemp('bar_role_test');
    Hive.init(tmp.path);
    await Hive.openBox(KeysManager.USER_BOX);
  });
  tearDownAll(() async {
    await Hive.close();
    await tmp.delete(recursive: true);
  });
  tearDown(() async {
    await Hive.box(KeysManager.USER_BOX).clear();
    AppThemeMode.setForTest(null);
  });

  forEveryLook('AppRole.bar: dark keeps the dark page as before; light is never black', (tester, look) async {
    await tester.pumpWidget(kitHost(const SizedBox()));
    if (look == 'dark') {
      expect(AppRole.bar, ColorManager.palette.background);
    } else {
      expect(AppRole.bar, isNot(ColorManager.black));
    }
  });

  for (final look in ['light', 'dark']) {
    testWidgets('a panel body theme keeps the AppScaffold bar transparent over the picture ($look)', (tester) async {
      AppThemeMode.setForTest(look == 'dark' ? ThemeChoice.dark : ThemeChoice.light);
      final box = Hive.box(KeysManager.USER_BOX);
      await tester.runAsync(() async {
        await box.put(KeysManager.IS_BODY_THEME_ENABLED_KEY, true);
        await box.put(KeysManager.BODY_THEME_TYPE_KEY, 'image');
      });
      tester.view.physicalSize = const Size(375, 812);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      await tester.pumpWidget(kitHost(const AppScaffold(title: 'Name', body: SizedBox()), scaffold: false));
      expect(ColorManager.hasBodyThemeDesign, isTrue);
      final bar = tester.widget<AppBar>(find.byType(AppBar));
      expect(bar.backgroundColor, ColorManager.transparent);
      expect(AppRole.bar.a, 0);
    });
  }
}

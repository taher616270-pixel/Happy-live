import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

/// While a panel body design (image/gradient) paints the page, the ink follows the panel's dark-mode flag and is the
/// plain white or black it always was; a dark page keeps its field opaque.
void main() {
  late Directory tmp;

  setUpAll(() async {
    tmp = await Directory.systemTemp.createTemp('appgo_body_inks');
    Hive.init(tmp.path);
    await Hive.openBox(KeysManager.USER_BOX);
  });

  tearDownAll(() async {
    await Hive.close();
    if (tmp.existsSync()) tmp.deleteSync(recursive: true);
  });

  Future<void> bodyDesign({required bool dark}) async {
    final box = Hive.box(KeysManager.USER_BOX);
    await box.put(KeysManager.IS_BODY_THEME_ENABLED_KEY, true);
    await box.put(KeysManager.BODY_THEME_TYPE_KEY, 'gradient');
    await box.put(KeysManager.IS_DARK_MODE_ENABLED_KEY, dark);
  }

  tearDown(() => Hive.box(KeysManager.USER_BOX).clear());

  test('a dark body design: white ink, opaque dark field', () async {
    await bodyDesign(dark: true);
    expect(ColorManager.hasBodyThemeDesign, isTrue);
    expect(ColorManager.textPrimary, ColorMath.white);
    expect(ColorManager.iconColor, ColorMath.white);
    expect(ColorManager.headerColor, ColorMath.white);
    expect(ColorManager.fieldFill, PanelColors.of(Brightness.dark).field);
    expect(ColorManager.surfaceCardColor, PanelColors.of(Brightness.dark).card);
  });

  test('a light body design: black ink', () async {
    await bodyDesign(dark: false);
    expect(ColorManager.textPrimary, ColorMath.black);
    expect(ColorManager.iconColor, ColorMath.black);
    expect(ColorManager.headerColor, ColorMath.black);
    expect(ColorManager.fieldFill.a, closeTo(0.7, 0.01));
  });
}

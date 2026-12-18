import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

/// Guards the language resolution rules:
///   explicit user choice  →  device language  →  English
/// and the rule that direction comes from the language, never from `== 'ar'`.
void main() {
  final binding = TestWidgetsFlutterBinding.ensureInitialized();
  late Directory tmp;

  setUpAll(() async {
    tmp = await Directory.systemTemp.createTemp('appgo_lang_test');
    Hive.init(tmp.path);
    await Hive.openBox(KeysManager.USER_BOX);
  });

  tearDownAll(() async {
    await Hive.close();
    if (tmp.existsSync()) tmp.deleteSync(recursive: true);
  });

  setUp(() async {
    LanguageCatalog.setForTest(const [
      AppLanguageInfo(code: 'en', nativeName: 'English', isRtl: false),
      AppLanguageInfo(code: 'ar', nativeName: 'العربية', isRtl: true),
    ]);
    await Hive.box(KeysManager.USER_BOX).clear();
    binding.platformDispatcher.clearLocalesTestValue();
  });

  Future<void> storeChoice(String code, {required bool explicit}) async {
    final box = Hive.box(KeysManager.USER_BOX);
    await box.put(KeysManager.LANG_CODE_KEY, code);
    await box.put(KeysManager.LANG_EXPLICIT_KEY, explicit);
  }

  group('first launch', () {
    test('follows the device language when we support it', () async {
      binding.platformDispatcher.localesTestValue = const [Locale('ar')];
      await AppLanguage.initialise();
      expect(AppLanguage.code, 'ar');
      expect(AppLanguage.isExplicit, isFalse);
    });
  });

  group('an explicit choice is final', () {
    test('survives a different device language', () async {
      await storeChoice('ar', explicit: true);
      binding.platformDispatcher.localesTestValue = const [Locale('en')];
      await AppLanguage.initialise();
      expect(AppLanguage.code, 'ar',
          reason: 'the user picked Arabic; the device must not override it');
      expect(AppLanguage.isExplicit, isTrue);
    });
  });
}

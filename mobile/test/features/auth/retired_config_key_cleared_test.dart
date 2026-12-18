import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/presentation/splash/config_app/config_app_bloc.dart';

/// A key an older app wrote (the stored look of the retired way of choosing a theme) is cleared from the phone once, by [applyCachedConfig];
/// the keys that are still read stay.
void main() {
  late Directory tmp;
  setUpAll(() async {
    tmp = Directory.systemTemp.createTempSync('retired_key_hive');
    Hive.init(tmp.path);
    await Hive.openBox(KeysManager.USER_BOX);
  });
  tearDownAll(() async {
    await Hive.close();
    try {
      tmp.deleteSync(recursive: true);
    } catch (_) {}
  });

  test('applyCachedConfig clears the retired keys and leaves the live ones', () async {
    expect(KeysManager.RETIRED_CONFIG_KEYS, isNotEmpty);
    final box = Hive.box(KeysManager.USER_BOX);
    for (final k in KeysManager.RETIRED_CONFIG_KEYS) {
      await box.put(k, 'something an old app wrote');
    }
    await box.put(KeysManager.APP_URL_KEY, 'https://example.test');

    applyCachedConfig();
    await Future<void>.delayed(const Duration(milliseconds: 50));

    for (final k in KeysManager.RETIRED_CONFIG_KEYS) {
      expect(box.containsKey(k), isFalse, reason: '$k is cleared');
    }
    expect(box.get(KeysManager.APP_URL_KEY), 'https://example.test');
    applyCachedConfig(); // a second start has nothing left to clear and changes nothing
    expect(box.get(KeysManager.APP_URL_KEY), 'https://example.test');
  });
}

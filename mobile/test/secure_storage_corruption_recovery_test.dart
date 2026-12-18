import 'dart:io';

import 'package:flutter_secure_storage_platform_interface/flutter_secure_storage_platform_interface.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

/// A `flutter_secure_storage` read that throws on
/// EVERY call, reproducing Android's `KeyPermanentlyInvalidatedException`
/// after a screen-lock change. Before this fix, that exception propagated
/// straight out of `warmUpPrimaryTokenCache()`/`_readMap()`, the in-memory
/// cache stayed unset, and the user landed on the login screen with zero
/// explanation — a silent logout.
class _AlwaysThrowsOnRead extends FlutterSecureStoragePlatform {
  int readCalls = 0;
  int deleteAllCalls = 0;
  final Map<String, String> _data = {};

  @override
  Future<String?> read({
    required String key,
    required Map<String, String> options,
  }) async {
    readCalls++;
    throw PlatformException(
      code: 'KeyPermanentlyInvalidatedException',
      message: 'screen lock changed, Keystore key invalidated',
    );
  }

  @override
  Future<void> write({
    required String key,
    required String value,
    required Map<String, String> options,
  }) async {
    _data[key] = value;
  }

  @override
  Future<void> delete({
    required String key,
    required Map<String, String> options,
  }) async {
    _data.remove(key);
  }

  @override
  Future<bool> containsKey({
    required String key,
    required Map<String, String> options,
  }) async =>
      _data.containsKey(key);

  @override
  Future<Map<String, String>> readAll({
    required Map<String, String> options,
  }) async =>
      _data;

  @override
  Future<void> deleteAll({required Map<String, String> options}) async {
    deleteAllCalls++;
    _data.clear();
  }
}

/// Fails the first [failCount] reads of a key, then behaves normally —
/// reproduces a transient platform-channel hiccup, which must NOT wipe the
/// store or show the security-reset notice.
void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  late Directory tmp;

  setUpAll(() async {
    tmp = await Directory.systemTemp.createTemp('appgo_secure_corrupt_test');
    Hive.init(tmp.path);
    await Hive.openBox(KeysManager.USER_BOX);
  });

  tearDownAll(() async {
    await Hive.close();
    if (tmp.existsSync()) tmp.deleteSync(recursive: true);
  });

  setUp(() async {
    await Hive.box(KeysManager.USER_BOX).clear();
  });

  group('a store that throws on every read ', () {
    test('warmUpPrimaryTokenCache() never throws — resolves to no token',
        () async {
      final fake = _AlwaysThrowsOnRead();
      FlutterSecureStoragePlatform.instance = fake;

      await SecureTokenStore.warmUpPrimaryTokenCache();

      expect(SecureTokenStore.getCachedPrimaryToken(), isNull);
    });

  });

}

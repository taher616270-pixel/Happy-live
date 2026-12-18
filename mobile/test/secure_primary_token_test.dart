import 'dart:io';

import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:general/src/core/index.dart';

/// The primary session token (`TOKEN_KEY`) must live in the OS
/// Keystore/Keychain, not plain Hive, while staying readable SYNCHRONOUSLY
/// via an in-memory cache warmed once at boot — every hot path across the
/// app (Dio interceptors, AuthService, SplashBloc) reads it that way.
void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  late Directory tmp;

  setUpAll(() async {
    tmp = await Directory.systemTemp.createTemp('appgo_primary_token_test');
    Hive.init(tmp.path);
    await Hive.openBox(KeysManager.USER_BOX);
  });

  tearDownAll(() async {
    await Hive.close();
    if (tmp.existsSync()) tmp.deleteSync(recursive: true);
  });

  setUp(() async {
    await Hive.box(KeysManager.USER_BOX).clear();
    FlutterSecureStorage.setMockInitialValues({});
    // saveUserToken starts the session's notification setup, which clears a
    // SharedPreferences flag (WearGrantFlag); unmocked, that channel throws.
    SharedPreferences.setMockInitialValues({});
    // Reset the in-memory cache to match the now-empty secure store, the
    // same way a fresh cold start would.
    await SecureTokenStore.warmUpPrimaryTokenCache();
  });

  group('cache-backed write and read', () {
    test('a saved token is readable back synchronously', () async {
      await SecureTokenStore.savePrimaryToken('5|session-token');
      expect(SecureTokenStore.getCachedPrimaryToken(), '5|session-token');
      expect(Methods.getUserToken(), '5|session-token');
    });

  });

  group('migration from the old unencrypted Hive token', () {
    test('moves the token into secure storage and warms the cache',
        () async {
      // Reproduces the exact pre-fix shape: a plain string under TOKEN_KEY.
      await Hive.box(KeysManager.USER_BOX)
          .put(KeysManager.TOKEN_KEY, '5|old-plaintext-token');

      await SecureTokenStore.migratePrimaryTokenFromHiveIfNeeded();

      expect(SecureTokenStore.getCachedPrimaryToken(), '5|old-plaintext-token');
      expect(Methods.getUserToken(), '5|old-plaintext-token');
    });

  });
}

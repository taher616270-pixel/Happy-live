import 'dart:convert';

import 'package:general/src/core/index.dart';

/// The token this device last saved for each account it signed into, kept in the
/// OS Keystore/Keychain (app#115). `switch-account` re-verifies the token belongs
/// to the target account and is under 14 days old server-side, so a stale or
/// missing entry surfaces as that call's own "token not valid" error.
class AccountTokens {
  AccountTokens._();

  /// Deliberately not the old plain-Hive [_hiveKey], so grepping tells the stores apart.
  static const String _secureKey = 'secure_login_accounts';
  static const String _hiveKey = 'login_accounts';

  static Future<Map<String, String>> _readMap() async {
    final raw = await SecureTokenStore.readSecret(_secureKey);
    if (raw == null || raw.isEmpty) return {};
    final decoded = jsonDecode(raw) as Map<String, dynamic>;
    return decoded.map((key, value) => MapEntry(key, value.toString()));
  }

  static Future<void> _writeMap(Map<String, String> map) =>
      SecureTokenStore.writeSecret(_secureKey, jsonEncode(map));

  /// Saves/updates the token for one account without disturbing the others.
  static Future<void> save({
    required String accountId,
    required String token,
  }) async {
    final map = await _readMap();
    map[accountId] = token;
    await _writeMap(map);
  }

  static Future<String?> get(String accountId) async {
    final map = await _readMap();
    return map[accountId];
  }

  static Future<Map<String, String>> all() => _readMap();

  /// One-time move of the old, unencrypted Hive map into secure storage, then the
  /// Hive key is deleted. Idempotent; never touches the primary session token.
  static Future<void> migrateFromHiveIfNeeded() async {
    final rawOld = HiveManager().getData(KeysManager.USER_BOX, _hiveKey);
    if (rawOld == null) return;

    if (rawOld is Map && rawOld.isNotEmpty) {
      final oldMap = <String, String>{
        for (final entry in rawOld.entries)
          entry.key.toString(): entry.value.toString(),
      };
      final currentSecureMap = await _readMap();
      // Old Hive data first, then whatever is already secured wins on conflict.
      await _writeMap({...oldMap, ...currentSecureMap});
    }

    await HiveManager.instance.deleteData(KeysManager.USER_BOX, _hiveKey);
  }
}

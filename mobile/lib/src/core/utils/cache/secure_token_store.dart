
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:general/src/core/index.dart';

/// Stores secrets in the OS Keystore/Keychain instead of the plain Hive
/// `USER_BOX`:
/// - any named secret a module keeps ([readSecret] / [writeSecret]).
/// - the primary single-session token (`KeysManager.TOKEN_KEY`).
///   Read SYNCHRONOUSLY across the app (Dio interceptors, widgets,
///   `AuthService.isAuthenticated`, `SplashBloc`), so it is backed by an
///   in-memory cache warmed once at boot ([warmUpPrimaryTokenCache]) rather
///   than read from `flutter_secure_storage` (async-only) on every access.
class SecureTokenStore {
  SecureTokenStore._();

  static const FlutterSecureStorage _storage = FlutterSecureStorage(
    aOptions: AndroidOptions(encryptedSharedPreferences: true),
  );

  /// The primary token's key, vs. [KeysManager.TOKEN_KEY] (the old plain Hive one).
  static const String _primaryTokenKey = "secure_primary_token";

  static String? _cachedPrimaryToken;

  /// Total read attempts before giving up on a single key (1 try +
  /// this many retries) — covers a transient platform-channel hiccup. A
  /// `KeyPermanentlyInvalidatedException` (Android, thrown after the screen
  /// lock changes and invalidates the Keystore key backing
  /// EncryptedSharedPreferences) is NOT transient and fails identically every
  /// attempt; [_readWithRecovery] is what handles that case once retries are
  /// exhausted.
  static const int _maxReadRetries = 2;
  static const Duration _retryDelay = Duration(milliseconds: 150);

  /// True exactly once, right after a corrupted keystore was wiped — consumed by
  /// [consumeSecurityReauthNotice] so the next screen can tell the user WHY
  /// they were signed out instead of a silent logout.
  static bool _needsSecurityReauthNotice = false;

  /// Reads and clears the flag in one step, so it is shown at most once per
  /// occurrence even if this is checked from more than one place.
  static bool consumeSecurityReauthNotice() {
    final value = _needsSecurityReauthNotice;
    _needsSecurityReauthNotice = false;
    return value;
  }

  /// Reads [key] with limited retries. On final failure, the whole keystore is
  /// treated as corrupted — one invalidated Keystore key takes every entry in
  /// it down together, not just [key] — so it is wiped via `deleteAll()` and
  /// left empty for a fresh write later. Deliberately never falls back to
  /// Hive: that would resurrect the exact plaintext-token exposure
  /// closed. Sets [_needsSecurityReauthNotice] so the caller's "no token"
  /// result is distinguishable, upstream, from an ordinary logged-out state.
  static Future<String?> _readWithRecovery(String key) async {
    var attempt = 0;
    while (true) {
      try {
        return await _storage.read(key: key);
      } catch (_) {
        attempt++;
        if (attempt <= _maxReadRetries) {
          await Future.delayed(_retryDelay);
          continue;
        }
        try {
          await _storage.deleteAll();
        } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'SecureTokenStore._readWithRecovery');
          // Best-effort: even the wipe can throw on a wedged Keystore. Either
          // way there is nothing left to trust, so fall through and report
          // "no token" + the reauth notice.
        }
        _needsSecurityReauthNotice = true;
        return null;
      }
    }
  }

  /// A named secret a module keeps in the Keystore/Keychain, read with the same
  /// retry-and-recover as the primary token.
  static Future<String?> readSecret(String key) => _readWithRecovery(key);

  static Future<void> writeSecret(String key, String value) =>
      _storage.write(key: key, value: value);

  /// Synchronous read of the primary session token, backed by the in-memory
  /// cache. Every hot-path caller across the app (Dio interceptors, widgets,
  /// `AuthService.isAuthenticated`, `SplashBloc`) needs a sync answer;
  /// [warmUpPrimaryTokenCache] must have run once at boot before any of them
  /// fire, which `main.dart` guarantees (called in Phase 2, before the first
  /// frame).
  static String? getCachedPrimaryToken() => _cachedPrimaryToken;

  /// Loads the primary token from secure storage into the in-memory cache.
  /// Called once at boot, and again internally whenever the migration or a
  /// save/clear changes what's stored.
  static Future<void> warmUpPrimaryTokenCache() async {
    _cachedPrimaryToken = await _readWithRecovery(_primaryTokenKey);
  }

  /// Persists the primary token and updates the in-memory cache. The cache
  /// is set BEFORE the `await`, so a synchronous reader (e.g. the next Dio
  /// request built on the same call stack) sees the new value immediately
  /// even though the disk write is still in flight.
  static Future<void> savePrimaryToken(String token) async {
    _cachedPrimaryToken = token;
    await _storage.write(key: _primaryTokenKey, value: token);
  }

  /// Clears the primary token from secure storage and the cache. Same
  /// synchronous-first ordering as [savePrimaryToken]: a caller that doesn't
  /// await this (existing logout call sites are fire-and-forget) still sees
  /// `isAuthenticated == false` the instant this function is entered.
  static Future<void> clearPrimaryToken() async {
    _cachedPrimaryToken = null;
    await _storage.delete(key: _primaryTokenKey);
  }

  /// One-time migration: moves whatever is in the old, unencrypted Hive
  /// `TOKEN_KEY` into secure storage, then deletes the Hive key, and warms
  /// the in-memory cache either way so [getCachedPrimaryToken] is always
  /// correct immediately after this returns.
  ///
  /// Idempotent — once the Hive key is gone, this only re-warms the cache
  /// from whatever secure storage already holds. Never emits a "logged out"
  /// gap: the cache is written from the migrated value directly, never left
  /// null while the old key still exists.
  static Future<void> migratePrimaryTokenFromHiveIfNeeded() async {
    final oldToken = HiveManager()
        .getData<String>(KeysManager.USER_BOX, KeysManager.TOKEN_KEY);

    if (oldToken == null) {
      await warmUpPrimaryTokenCache();
      return;
    }

    if (oldToken.isNotEmpty) {
      await savePrimaryToken(oldToken);
    } else {
      await warmUpPrimaryTokenCache();
    }

    await HiveManager.instance.deleteData(
      KeysManager.USER_BOX,
      KeysManager.TOKEN_KEY,
    );
  }
}

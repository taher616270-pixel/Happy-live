import 'package:flutter/foundation.dart' show kIsWeb;
import 'package:general/src/core/services/firebase_config_store.dart';
import 'package:general/src/core/utils/cache/hive_manager.dart';
import 'package:general/src/core/utils/cache/keys_manager.dart';
import 'package:google_sign_in/google_sign_in.dart';

/// Single construction point for [GoogleSignIn] (white-label).
///
/// The Google OAuth SERVER (web) client id - the `aud` of the id_token the backend verifies against the panel's
/// `google_client_id` - is resolved at RUNTIME from the panel instead of being baked into the APK. Resolution order (first
/// non-empty wins):
///
///  1. `google_client_id` from the authed `/config/settings` payload (applied via [applyFromSettings] each fetch).
///  2. `googleClientId` from the pre-auth `/firebase-config` payload (the login screen of a fresh install, where no auth token
///     exists yet).
///  3. The last panel value persisted to Hive (the post-logout login screen before any fresh fetch).
///  4. EMPTY -> [GoogleSignIn] is built WITHOUT `serverClientId`, i.e. the bundled google-services.json / Info.plist identity.
///
/// No client id is ever hardcoded here.
class GoogleSignInFactory {
  GoogleSignInFactory._();

  /// The persisted copy of the panel value. `_v2` since 2026-09-30 (the old key held a suspended project's id).
  static const String cacheKey = 'google_server_client_id_v2';

  /// Panel value from the CURRENT session's `/config/settings` fetch.
  static String _panelServerClientId = '';

  /// Apply the `google_client_id` field of a `/config/settings` response. Empty or absent values are ignored so a late or blank
  /// config can never wipe an already-applied id.
  static void applyFromSettings(dynamic id) {
    if (id is! String) return;
    final trimmed = id.trim();
    if (trimmed.isEmpty) return;
    _panelServerClientId = trimmed;
    HiveManager().saveData(KeysManager.USER_BOX, cacheKey, trimmed);
  }

  /// The panel-driven server client id, or '' when the panel field is blank everywhere (then the bundled identity is used).
  static String get effectiveServerClientId {
    if (_panelServerClientId.isNotEmpty) return _panelServerClientId;
    final preAuthConfig = FirebaseConfigStore.instance.config;
    final preAuth =
        (preAuthConfig?['googleClientId'] ?? preAuthConfig?['google_client_id'])?.toString().trim() ?? '';
    if (preAuth.isNotEmpty) return preAuth;
    final cached = HiveManager().getData<String>(KeysManager.USER_BOX, cacheKey);
    return cached?.trim() ?? '';
  }

  /// Build the [GoogleSignIn] instance every sign-in and sign-out call site uses. On web `serverClientId` is unsupported by the
  /// plugin (asserts); the panel's web client id is the browser OAuth client
  /// there, so it is passed as `clientId` instead (the web origin must also
  /// be an authorized JavaScript origin on that OAuth client).
  static GoogleSignIn create() {
    final id = effectiveServerClientId;
    if (kIsWeb) {
      // The web plugin needs the OAuth web client id as clientId;
      // serverClientId is a native-only option.
      return GoogleSignIn(clientId: id.isEmpty ? null : id);
    }
    return GoogleSignIn(serverClientId: id.isEmpty ? null : id);
  }
}

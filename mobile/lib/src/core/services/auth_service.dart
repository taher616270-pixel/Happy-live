import 'package:general/src/core/index.dart';

class AuthService {
  static final AuthService _instance = AuthService._internal();
  factory AuthService() => _instance;
  AuthService._internal();

  static final Set<String> _publicEndpoints = {
    EndPoints.login,
    EndPoints.configApp,
    EndPoints.colors,
    // Signed-out screens: email sign-up/recovery, the legal texts.
    EndPoints.emailRegister,
    EndPoints.emailVerify,
    EndPoints.emailForgot,
    EndPoints.emailReset,
    EndPoints.legalPrivacy,
    EndPoints.legalTerms,
    EndPoints.i18nLanguages,
  };

  /// A feature that has a screen before sign-in opens its path here (the base lists only its own).
  static void allowPublic(String path) => _publicEndpoints.add(path);

  bool get isAuthenticated {
    // Reads the in-memory cache warmed at boot from secure storage,
    // not plain Hive — stays synchronous for this hot path (Dio gating).
    final token = SecureTokenStore.getCachedPrimaryToken();
    return token != null && token.isNotEmpty;
  }

  /// The app texts (`/i18n/languages`, `/i18n/bundle/<code>`, `/i18n/delta/<code>`) are public: the first
  /// start downloads them before anybody has signed in.
  bool isPublicEndpoint(String path) =>
      _publicEndpoints.contains(path) || path.startsWith('/i18n/');

  bool canMakeRequest(String path) =>
      isAuthenticated || isPublicEndpoint(path);

  void clearToken() {
    // Fire-and-forget like the Hive delete it replaces: SecureTokenStore
    // clears the in-memory cache synchronously as soon as this is called, so
    // isAuthenticated already reads false before the disk delete completes.
    SecureTokenStore.clearPrimaryToken();
    // Auth scope is changing (logout / delete-account / 401-505 teardown).
    // Purge the persistent HTTP cache so cached GETs written under this user —
    // which dio_cache_interceptor keys by URL only, NOT by Authorization —
    // can never be served to the next user on this device. Fire-and-forget:
    // the clean is best-effort and must not block the synchronous logout flow.
    DioFactory.clearHttpCache();
  }
}

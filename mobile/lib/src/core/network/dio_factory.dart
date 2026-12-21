import 'package:flutter/foundation.dart' show kIsWeb;
import 'package:general/src/core/base/first_info_gate.dart';
import 'package:general/src/core/base/request_headers.dart';
import 'package:general/src/core/base/sign_out_hooks.dart';
import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'dart:math';
import 'package:crypto/crypto.dart';
import 'package:dio/io.dart';
import 'package:dio_cache_interceptor/dio_cache_interceptor.dart';
import 'package:device_info_plus/device_info_plus.dart';
import 'package:dio_smart_retry/dio_smart_retry.dart';
import 'package:firebase_crashlytics/firebase_crashlytics.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/network/crash_report_rule.dart';
import 'package:general/src/core/network/server_message.dart';
import 'package:general/src/core/network/time_zone_header.dart';
import 'package:general/src/core/network/file_cache_store.dart';
import 'package:general/src/core/realtime/realtime_link.dart';
import 'package:general/src/core/services/auth_service.dart';
import 'package:platform_device_id_plus/platform_device_id.dart';
import 'package:uuid/uuid.dart';
import 'package:pretty_dio_logger/pretty_dio_logger.dart';

class DioFactory {
  static final DioFactory _instance = DioFactory._internal();

  factory DioFactory() => _instance;

  static String? _cachedDeviceId;
  static String? _deviceModel;
  static String? _osVersion;

  static final Random _requestIdRandom = Random();

  /// Persistent HTTP response cache, backed by a file-per-entry cache under the
  /// app-support dir. Pure-Dart (dart:io + path_provider), no native code and
  /// no Hive dependency. Responses survive app restarts. On weak devices this lets opted-in catalog
  /// GETs serve instantly from disk on cold start
  /// instead of re-hitting the network. Caching is still strictly opt-in (the
  /// interceptor default below is [CachePolicy.noCache]), so writes and untagged
  /// GETs are never persisted.
  static CacheStore _cacheStore = FileCacheStore();

  /// Swaps the persisted response cache (tests install a fake).
  @visibleForTesting
  static set cacheStore(CacheStore value) => _cacheStore = value;

  /// Wipes every persisted HTTP response from [_cacheStore].
  ///
  /// dio_cache_interceptor keys entries by URL only — the Authorization header
  /// is NOT part of the cache key — so a cached GET written under one signed-in
  /// user would otherwise be served to the next user on the same device (and,
  /// now that the cache is persistent, across restarts). Calling this on every
  /// auth-scope change (logout / 401 / 505 teardown) guarantees one user's
  /// cached entries never leak into another user's session. Best-effort: a
  /// failed clean degrades to stale cache, never blocks the logout flow.
  static Future<void> clearHttpCache() async {
    try {
      // priorityOrBelow: CachePriority.high (the default) removes ALL keys.
      await _cacheStore.clean(priorityOrBelow: CachePriority.high);
    } catch (_) {}
  }

  /// Deletes every cached HTTP entry whose URL matches [pathPattern] —
  /// targeted invalidation for a server cache signal (e.g. app-check's
  /// cache_update.<name>) without nuking the whole cache. Best-effort like
  /// [clearHttpCache]: a failure degrades to serving a stale entry until its
  /// own maxStale expires.
  static Future<void> invalidateHttpCachePath(RegExp pathPattern) async {
    try {
      await _cacheStore.deleteFromPath(pathPattern);
    } catch (_) {}
  }

  /// Stable per-user scope folded into every cache key (defense by
  /// construction). dio_cache_interceptor keys entries by URL only — the
  /// Authorization header is NOT part of the default key — so without this a
  /// cached GET written under user A's token could be served under user B's
  /// token on the same device, regardless of which logout path ran or whether a
  /// purge fired. By prefixing the key with a hash of the CURRENT bearer token,
  /// an entry written under A's scope can NEVER be looked up under B's scope:
  /// the keys simply differ.
  ///
  /// The token is read via [Methods.getUserToken] — the EXACT same source the
  /// request interceptor uses to inject the Authorization header
  /// ([_addAuthorizationHeader]) — so the cache scope always matches the auth
  /// the request actually carried. Logged out (empty token) => fixed 'anon'
  /// scope. Hashing (sha256, crypto is a direct dep) keeps the raw token out of
  /// file names on disk; only the first 16 hex chars are used (collision-safe
  /// for scoping) to keep keys short.
  static String _authScope() {
    final token = Methods.getUserToken();
    if (token.isEmpty) return 'anon';
    final digest = sha256.convert(utf8.encode(token));
    return digest.toString().substring(0, 16);
  }

  /// Cache-key builder shared by BOTH the global interceptor options and every
  /// per-request [CacheOptions] (zero duplication). Computes the package's
  /// default URL-based key, then prefixes it with the current auth scope so
  /// entries are partitioned per signed-in user.
  ///
  /// Signature matches [CacheKeyBuilder] (http_cache_core): named {url, headers,
  /// body}. The default builder keys by url only; we prepend the per-user scope.
  static String _scopedCacheKey({
    required Uri url,
    Map<String, String>? headers,
    Object? body,
  }) =>
      cacheKeyFor(
        authScope: _authScope(),
        url: url,
        headers: headers,
        body: body,
      );

  /// The cache key, partitioned by signed-in user AND by response language.
  ///
  /// The server localises every payload by `X-localization` (it even sends
  /// `Vary: X-localization`), but the package keys by URL only. Without the
  /// language here, a catalog cached while the app was Arabic —
  /// countries, catalogs, colours, for up to 24h — kept being served in Arabic
  /// after the user switched to English.
  @visibleForTesting
  static String cacheKeyFor({
    required String authScope,
    required Uri url,
    Map<String, String>? headers,
    Object? body,
  }) {
    final base = CacheOptions.defaultCacheKeyBuilder(
      url: url,
      headers: headers,
      body: body,
    );
    return '$authScope|${_languageOf(headers)}|$base';
  }

  static String _languageOf(Map<String, String>? headers) {
    for (final entry in headers?.entries ?? const <MapEntry<String, String>>[]) {
      if (entry.key.toLowerCase() == 'x-localization') return entry.value;
    }
    return AppLanguage.code;
  }

  /// Methods that are safe to retry automatically. Retrying a write (POST/PUT/
  /// PATCH/DELETE) whose response was lost can double-apply the operation —
  /// e.g. a double send / double charge — because dio_smart_retry
  /// re-sends the body. So retries are restricted to idempotent reads.
  static const _idempotentMethods = {'GET', 'HEAD', 'OPTIONS'};

  /// Retry decision used by every [RetryInterceptor] in this factory.
  /// Never retries non-idempotent methods; for idempotent reads it falls back
  /// to the package's default (timeouts, connection errors, retryable 5xx/429).
  static FutureOr<bool> _retryEvaluator(DioException error, int attempt) => _evaluate(error, attempt, retryReceiveTimeout: false);

  /// The image/asset download client keeps retrying a slow read: its timeouts are generous on purpose.
  static FutureOr<bool> _downloadRetryEvaluator(DioException error, int attempt) => _evaluate(error, attempt, retryReceiveTimeout: true);

  /// A read that waited its whole [getReceiveTimeout] for an answer is not asked again: the second wait would double the
  /// spinner and the load on a server that is already not answering.
  static FutureOr<bool> _evaluate(DioException error, int attempt, {required bool retryReceiveTimeout}) async {
    final method = error.requestOptions.method.toUpperCase();
    if (!_idempotentMethods.contains(method)) {
      return false;
    }
    if (!retryReceiveTimeout && error.type == DioExceptionType.receiveTimeout) return false;
    // A 429 that says how long to wait is retried after that wait, if it is short; a longer one is shown, not slept on.
    if (error.response?.statusCode == 429) {
      final wait = NetworkExceptions.retryAfterOf(error.response);
      if (wait != null) {
        if (wait > maxRetryAfter) return false;
        await Future<void>.delayed(wait);
        return true;
      }
    }
    return RetryInterceptor.defaultRetryEvaluator(error, attempt);
  }

  /// How long a GET waits to connect and for the first answer. A caller that sets its own timeout keeps it; writes and
  /// uploads keep the client's 30 seconds.
  @visibleForTesting
  static const Duration getConnectTimeout = Duration(seconds: 10);
  @visibleForTesting
  static const Duration getReceiveTimeout = Duration(seconds: 15);

  /// The longest `Retry-After` a read waits for before its one retry.
  @visibleForTesting
  static const Duration maxRetryAfter = Duration(seconds: 10);

  @visibleForTesting
  static FutureOr<bool> downloadRetryEvaluatorForTest(DioException error, int attempt) => _downloadRetryEvaluator(error, attempt);

  @visibleForTesting
  static FutureOr<bool> retryEvaluatorForTest(DioException error, int attempt) => _retryEvaluator(error, attempt);

  /// Generates a locally-unique correlation id for a single request, sent as
  /// the 'X-Request-Id' header and mirrored to Crashlytics ('request_id') so a
  /// crash can be tied back to the exact server request. No package required.
  static String _generateRequestId() {
    final micros = DateTime.now().microsecondsSinceEpoch;
    final rand = _requestIdRandom.nextInt(0xFFFFFF);
    return '$micros-$rand';
  }

  /// Markers ensureDeviceId() will treat as "still need to retry".
  /// Never stored in [_cachedDeviceId] — only ever returned as a last
  /// resort by [ensureDeviceId] when every retry has been exhausted
  /// for that call. Keeping them out of the cache means the very next
  /// call will try again instead of being stuck on the marker forever.
  static const _deviceIdMarkers = {
    'failed_to_get_deviceId',
    'null_device_id',
  };

  /// Test seam: forget the device id, as a fresh start would.
  @visibleForTesting
  static void forgetDeviceIdForTest() => _cachedDeviceId = null;

  static bool _isReliableDeviceId(String? id) =>
      id != null && id.isNotEmpty && !_deviceIdMarkers.contains(id);

  /// Boot-time best-effort fetch. Stores the real id on success;
  /// leaves [_cachedDeviceId] null on failure so [ensureDeviceId]
  /// can retry later. Once a real id is held it is not read again: the read goes through the platform (a turn of the event loop,
  /// and it ran at every logout / account switch).
  static Future<void> initDeviceId() async {
    // Browser has no native device-id plugin; do not block dependency injection.
    if (kIsWeb) return;
    await _initDeviceInfo();
    if (_isReliableDeviceId(_cachedDeviceId)) return;
    try {
      final id = await PlatformDeviceId.getDeviceId;
      if (_isReliableDeviceId(id)) {
        _cachedDeviceId = id;
      }
    } on PlatformException {
      // leave _cachedDeviceId null; ensureDeviceId will retry on demand
    }
  }

  /// Reads the phone's model and OS version once, for the `X-Device-Model` and
  /// `X-OS-Version` headers. A failed read leaves them null and the headers are
  /// simply not sent.
  static Future<void> _initDeviceInfo() async {
    if (kIsWeb) return;
    if (_deviceModel != null && _osVersion != null) return;
    try {
      final plugin = DeviceInfoPlugin();
      if (Platform.isAndroid) {
        final info = await plugin.androidInfo;
        _deviceModel = _headerSafe('${info.brand} ${info.model}');
        _osVersion = _headerSafe('Android ${info.version.release}');
      } else if (Platform.isIOS) {
        final info = await plugin.iosInfo;
        final machine = info.utsname.machine;
        _deviceModel = _headerSafe(machine.isNotEmpty ? machine : info.localizedModel);
        _osVersion = _headerSafe('iOS ${info.systemVersion}');
      }
    } catch (_) {
      _deviceModel = null;
      _osVersion = null;
    }
  }

  /// A header value: printable ASCII on one line, at most 120 characters.
  static String? _headerSafe(String value) {
    final clean = value.replaceAll(RegExp(r'[^ -~]'), '').trim();
    if (clean.isEmpty) return null;
    return clean.length > 120 ? clean.substring(0, 120) : clean;
  }

  /// Returns a non-null, non-empty device id string for use in requests.
  ///
  /// If [_cachedDeviceId] already holds a real id, returns it
  /// immediately. Otherwise tries [PlatformDeviceId.getDeviceId] up to
  /// [attemptsPerCall] times with a small backoff, caching the first
  /// real id it gets so future calls are O(1).
  ///
  /// If every attempt fails, returns a marker string ('failed_to_get_deviceId')
  /// **without caching it** — so the next call to ensureDeviceId will
  /// retry from scratch. This is deliberate: device id can become
  /// available later (permissions granted, platform initialised),
  /// and we don't want to be permanently stuck on a marker.
  Future<String> ensureDeviceId({int attemptsPerCall = 3}) async {
    if (kIsWeb) {
      // Browser has no native device identifier. Keep a random, app-scoped
      // identifier in Hive so registration/login receive a stable device token
      // instead of the native-plugin failure marker.
      const webDeviceIdKey = 'web_device_id_v1';
      final stored = HiveManager().getData<String>(KeysManager.USER_BOX, webDeviceIdKey);
      if (_isReliableDeviceId(stored)) {
        _cachedDeviceId = stored;
        return stored!;
      }
      final generated = const Uuid().v4();
      _cachedDeviceId = generated;
      await HiveManager().saveData(KeysManager.USER_BOX, webDeviceIdKey, generated);
      return generated;
    }
    if (_isReliableDeviceId(_cachedDeviceId)) return _cachedDeviceId!;

    for (var attempt = 1; attempt <= attemptsPerCall; attempt++) {
      try {
        final fresh = await PlatformDeviceId.getDeviceId;
        if (fresh != null && fresh.isNotEmpty) {
          _cachedDeviceId = fresh;
          return fresh;
        }
      } on PlatformException {
        // fall through to backoff + retry
      }
      if (attempt < attemptsPerCall) {
        await Future.delayed(Duration(milliseconds: 100 * attempt));
      }
    }

    // All attempts in this call failed. Return marker for the request
    // but DON'T cache it, so the next request will retry from scratch.
    return 'failed_to_get_deviceId';
  }

  late Dio dio;
  CancelToken cancelToken = CancelToken();

  DioFactory._internal() {
    _configure(EndPoints.baseURL);
  }

  /// A factory of its own against [baseUrl], so a test can drive the real request path (the singleton
  /// needs the `API_BASE_URL` build define, which a test run does not carry).
  @visibleForTesting
  DioFactory.forTest({String baseUrl = 'http://test.invalid/api'}) {
    _configure(baseUrl);
  }

  void _configure(String baseUrl) {
    BaseOptions options = BaseOptions(
      baseUrl: baseUrl,
      connectTimeout: const Duration(seconds: 30),
      receiveTimeout: const Duration(seconds: 30),
      sendTimeout: const Duration(seconds: 30),
      headers: {
        'Accept': 'application/json',
        // No `br`: dart:io's HttpClient does not decompress Brotli, so
        // advertising it invites responses the app can't decode.
        'Accept-Encoding': 'gzip, deflate',
        'Content-Type': 'application/json; charset=utf-8',
        'X-localization': AppLanguage.code,
        'tz': timeZoneHeaderValue(),
        ...RequestHeaders.collect(),
      },
      responseType: ResponseType.json,
    );

    dio = Dio(options);
    _poolConnections(dio);

    dio.interceptors.add(
      RetryInterceptor(
        dio: dio,
        logPrint: kDebugMode ? print : null,
        retries: 1,
        retryEvaluator: _retryEvaluator,
      ),
    );
    if (kDebugMode) {
      dio.interceptors.add(
        PrettyDioLogger(
          requestHeader: false,
          requestBody: true,
          responseBody: true,
          responseHeader: false,
          error: true,
          compact: true,
          maxWidth: 90,
        ),
      );
    }

    dio.interceptors.add(
      InterceptorsWrapper(
        onRequest: (options, handler) {
          // No id yet = no header: a made-up value would make every such phone
          // look like one device to the server.
          if (_cachedDeviceId != null) options.headers["X-Device-Token"] = _cachedDeviceId!;
          final model = _deviceModel;
          final os = _osVersion;
          if (model != null) options.headers['X-Device-Model'] = model;
          if (os != null) options.headers['X-OS-Version'] = os;
          final requestId = _generateRequestId();
          options.headers['X-Request-Id'] = requestId;
          try {
            FirebaseCrashlytics.instance.setCustomKey('request_id', requestId);
          } catch (_) {}
          _addAuthorizationHeader(options);
          return handler.next(options);
        },
        onError: (DioException dioError, handler) async {
          final statusCode = dioError.response?.statusCode;
          final ban = BanNotice.fromResponse(statusCode, dioError.response?.data);
          if (ban != null) {
            BanService.onRefusal(ban);
            return handler.reject(dioError);
          }
          // A banned account's tokens are revoked server-side, so the next call
          // answers 401. That is the ban, not an expired session: the banned
          // screen stays up.
          if (const [401, 505].contains(statusCode) &&
              NavObserver.currentRoute.value != Routes.welcome &&
              NavObserver.currentRoute.value != Routes.banned) {
            // 505 is the server SAYING a newer token exists for this account
            // (CheckLatestToken). A 401 is only a dead token — expired, revoked,
            // or invalidated by a password change — and must not be reported as
            // somebody else signing in.
            final notice = statusCode == 505
                ? extractServerNotice(dioError.response?.data)
                : null;
            await _handleAuthFailure(
              notice: statusCode == 505
                  ? SessionEndNotice(
                      SessionEndReason.anotherDevice,
                      detail: extractServerMessage(dioError.response?.data),
                      title: notice?.title,
                      body: notice?.body,
                    )
                  : const SessionEndNotice(SessionEndReason.expired),
            );
            return handler.reject(dioError);
          }
          _recordApiError(dioError);
          return handler.next(dioError);
        },
      ),
    );

    // Opt-in HTTP response cache. Added LAST so the cache key/entry reflects the
    // final request (Authorization + localization headers already injected by
    // the wrapper above). The global default policy is [CachePolicy.noCache]:
    // a request is cached ONLY when it explicitly opts in by carrying a
    // per-request CacheOptions in its extra (see [_handleRequest]). This keeps
    // every write and every untagged GET uncached by construction.
    dio.interceptors.add(
      DioCacheInterceptor(
        options: CacheOptions(
          store: _cacheStore,
          policy: CachePolicy.noCache,
          keyBuilder: _scopedCacheKey,
        ),
      ),
    );
  }

  /// Guards against concurrent logouts. Several in-flight requests can each
  /// return 401/505 at once; without this flag every one of them would tear
  /// down the realtime connection and re-navigate to intro,
  /// firing the heavy teardown N times and stacking navigations. The first
  /// failure wins; the rest are ignored until the user is back on intro.
  static bool _isHandlingAuthFailure = false;

  /// Signs the user out on this device without calling the server. The server
  /// logout endpoint sits behind the ban middleware, so a banned account can
  /// never complete it; the local teardown is the same one a dead token runs.
  static Future<void> signOutLocally() => _handleAuthFailure(notice: null);

  static Future<void> _handleAuthFailure({required SessionEndNotice? notice}) async {
    if (_isHandlingAuthFailure) return;
    _isHandlingAuthFailure = true;
    try {
      // Close the realtime connection on auth failure. Best-effort: never block the logout flow.
      await RealtimeLinks.stop();
      AuthService().clearToken();
      BanService.clear();
      const MyDataModel().clearInstance();
      FirstInfoGate.reset();
      await SignOutHooks.run();
      navKey.currentContext?.pushNamedAndRemoveUntil(
        Routes.welcome,
        arguments: notice,
      );
    } finally {
      _isHandlingAuthFailure = false;
    }
  }

  /// Count of network timeouts since launch — kept internally (and as a
  /// Crashlytics custom key) instead of one recordError per timeout.
  static int _timeoutCount = 0;

  /// Reports a non-auth failure to Crashlytics as a non-fatal issue only when [NetworkCrashRule.recordsAsIssue]; every other failure is a log
  /// line, so it still shows next to any real crash. Only the endpoint path, HTTP method and status code are attached — never
  /// tokens or request/response bodies.
  static void _recordApiError(DioException dioError) {
    try {
      final requestOptions = dioError.requestOptions;
      // a retried GET comes back through this interceptor with the same options: it was recorded once already
      if (NetworkCrashRule.wasRecorded(dioError)) return;
      final statusCode = dioError.response?.statusCode;
      final crashlytics = FirebaseCrashlytics.instance;

      final isTimeout = dioError.type == DioExceptionType.connectionTimeout ||
          dioError.type == DioExceptionType.receiveTimeout ||
          dioError.type == DioExceptionType.sendTimeout;
      if (isTimeout) {
        _timeoutCount++;
        Methods.printLog(
            '⏱️ Dio ${dioError.type.name} #$_timeoutCount on ${requestOptions.method} ${requestOptions.path}');
        crashlytics.setCustomKey('api_timeout_count', _timeoutCount);
      }

      if (!NetworkCrashRule.recordsAsIssue(dioError)) {
        crashlytics.log(NetworkCrashRule.breadcrumbOf(dioError));
        return;
      }

      NetworkCrashRule.markRecorded(dioError);
      crashlytics.setCustomKey('api_endpoint', requestOptions.uri.path);
      crashlytics.setCustomKey('api_method', requestOptions.method);
      crashlytics.setCustomKey('api_status', statusCode?.toString() ?? 'none');
      crashlytics.recordError(
        dioError,
        dioError.stackTrace,
        fatal: false,
      );
    } catch (_) {}
  }

  /// A POST that goes out under [token] although this phone's session was already cleared (the server end of a
  /// sign-out, which runs after the person is already on the welcome screen). Nothing else may use it.
  Future<Response<dynamic>> postWithToken(String path, {required String token}) {
    return dio.post(path, options: Options(headers: {'Authorization': 'Bearer $token'}));
  }

  /// Adds Authorization headers to the request if token is present.
  ///
  /// Our bearer goes to OUR host only. A pre-signed upload URL carries its own
  /// signature in the query string, and object storage refuses a request that
  /// also presents an Authorization header ("Only one auth mechanism allowed",
  /// 400). A route on our own server is behind auth:sanctum and does need it.
  ///
  /// Sending it off-host was wrong regardless of who accepted it: the token is
  /// a credential for our API and has no business reaching a storage provider.
  void _addAuthorizationHeader(RequestOptions options) {
    if (!_isOwnHost(options.uri)) {
      return;
    }

    final token = Methods.getUserToken();
    if (token.isNotEmpty) {
      options.headers['Authorization'] = 'Bearer $token';
    }
  }

  /// Whether a request is going to the backend this app is built against.
  /// Relative paths resolve against baseUrl, so they are always ours.
  bool _isOwnHost(Uri uri) {
    if (!uri.hasAuthority) {
      return true;
    }

    final base = Uri.tryParse(EndPoints.domainURL);
    if (base == null || !base.hasAuthority) {
      return true; // no configured host to compare against — treat every host as ours
    }

    return uri.host.toLowerCase() == base.host.toLowerCase();
  }

  /// Tell the server which language to answer in.
  ///
  /// The server resolves the code against its own enabled languages, so the
  /// real code is sent as is.
  void updateLanguageHeader(String languageCode) {
    dio.options.headers["X-localization"] =
        AppLanguage.isSupported(languageCode)
            ? languageCode
            : AppLanguage.fallbackCode;
  }

  String? getDeviceId() => _cachedDeviceId;

  /// The download client the container holds (registered from [createDownloadDio]); callers use [downloadBytes] and
  /// [downloadToFile], never the client.
  static Dio get _downloadClient => di<Dio>(instanceName: 'downloadDio');

  /// Registers the download client in the container (called once at start-up).
  static void registerDownloadClient(GetIt container) => container.registerLazySingleton<Dio>(
        () => createDownloadDio(),
        instanceName: 'downloadDio',
      );

  /// GETs [url] on the download client (no base URL, no auth header, generous timeouts) and answers its bytes.
  static Future<Response<List<int>>> downloadBytes(String url) =>
      _downloadClient.get<List<int>>(url, options: Options(responseType: ResponseType.bytes));

  /// Downloads [url] into the file at [savePath] on the download client.
  static Future<Response<dynamic>> downloadToFile(
    String url,
    String savePath, {
    ProgressCallback? onReceiveProgress,
    CancelToken? cancelToken,
  }) =>
      _downloadClient.download(url, savePath, onReceiveProgress: onReceiveProgress, cancelToken: cancelToken);

  /// How long a connection that no request is using stays open for the next one. dart:io closes it after 15 s, so a person who taps
  /// every 20 s paid a new TCP + TLS handshake (about 136 ms) on every request; a server answers in about 15 ms on an open one. A minute
  /// stays inside the 75 s a stock nginx keeps a connection for, so the app closes first and never writes to one the server dropped.
  static const Duration connectionIdleTimeout = Duration(seconds: 60);

  /// One [HttpClient] per Dio (the factory's and the download client are one each, for the life of the process): its connection pool
  /// is what keeps the next request off a new handshake, so nothing here makes a client per request.
  static void _poolConnections(Dio client) {
    final adapter = client.httpClientAdapter;
    if (adapter is IOHttpClientAdapter) {
      adapter.createHttpClient = () => HttpClient()..idleTimeout = connectionIdleTimeout;
    }
  }

  /// GETs [url] on the download client as a stream (no body held in memory): the response carries the headers and `data.stream`.
  static Future<Response<ResponseBody>> downloadStream(String url, {CancelToken? cancelToken}) =>
      _downloadClient.get<ResponseBody>(
        url,
        // The caller checked that [url] is one of our hosts: no redirect is taken (zero allowed), or it would carry the download to a host
        // nobody checked; an answer that redirects is a failure.
        options: Options(responseType: ResponseType.stream, maxRedirects: 0),
        cancelToken: cancelToken,
      );

  static Dio createDownloadDio() {
    // Image/asset download client (isolated: no baseUrl, no auth header). On
    // very slow networks (single-digit KB/s) a full-size avatar/cover can take
    // a long time; these timeouts are generous so the download succeeds instead
    // of aborting to a placeholder. This never blocks the UI — downloads run
    // async and CacheImageWidget renders a shimmer meanwhile.
    final downloadDio = Dio(BaseOptions(
      connectTimeout: const Duration(seconds: 12),
      receiveTimeout: const Duration(seconds: 30),
      responseType: ResponseType.bytes,
    ));
    downloadDio.interceptors.add(
      RetryInterceptor(
        dio: downloadDio,
        logPrint: kDebugMode ? print : null,
        retries: 2,
        retryEvaluator: _downloadRetryEvaluator,
      ),
    );
    _poolConnections(downloadDio);
    return downloadDio;
  }

  /// Common get request handler.
  ///
  /// Caching is OPT-IN: a response is cached only when [cacheDuration] is
  /// explicitly provided (non-null). With no [cacheDuration] the request is
  /// never cached. [forceRefresh] bypasses any cached value, fetches from the
  /// network and refreshes the cache entry. Both apply to GET only.
  Future<Response<dynamic>> get(
    String path, {
    Map<String, dynamic>? queryParameters,
    Options? options,
    Map<String, dynamic>? headers,
    bool forceRefresh = false,
    Duration? cacheDuration,
    ProgressCallback? onSendProgress,
    CancelToken? cancelToken,
  }) {
    Future<Response<dynamic>> send() => _handleRequest(
          path,
          options: options,
          headers: headers,
          queryParameters: queryParameters,
          method: 'GET',
          forceRefresh: forceRefresh,
          cacheDuration: cacheDuration,
          onSendProgress: onSendProgress,
          cancelToken: cancelToken,
        );
    final key = _inFlightKey(path, queryParameters, options, headers, forceRefresh, cancelToken, onSendProgress);
    if (key == null) return send();
    final running = _inFlightGets[key];
    if (running != null) return running;
    final future = send();
    _inFlightGets[key] = future;
    future.then<void>((_) {}, onError: (_) {}).whenComplete(() {
      if (identical(_inFlightGets[key], future)) _inFlightGets.remove(key);
    });
    return future;
  }

  /// The GETs on the wire right now, by [_inFlightKey]: the same GET asked for again before the first answered gets that
  /// same future, so a screen (or six) that all want `/my-data` at once cost one request. The entry goes when the call settles, so
  /// the next ask is a fresh request.
  final Map<String, Future<Response<dynamic>>> _inFlightGets = {};

  /// Null (never shared) for a call that carries its own cancel token, scope or progress callback: its caller can cancel or watch it,
  /// and a joiner must not be cancelled with it. The key holds the signed-in user and the language (a user switch or a language
  /// change in the middle is a different request), the path, the sorted query and what the caller added to the headers.
  static String? _inFlightKey(
    String path,
    Map<String, dynamic>? query,
    Options? options,
    Map<String, dynamic>? headers,
    bool forceRefresh,
    CancelToken? cancelToken,
    ProgressCallback? onSendProgress,
  ) {
    if (cancelToken != null || onSendProgress != null) return null;
    if (options?.extra?[scopeCancelKey] != null) return null;
    // Each part is its own JSON value, maps in key order: a value that holds `&` or `|` can never run into the next key or value.
    Map<String, dynamic> sorted(Map<String, dynamic>? m) =>
        m == null ? const {} : {for (final k in (m.keys.toList()..sort())) k: m[k]};

    return jsonEncode([
      _authScope(),
      AppLanguage.code,
      path,
      sorted(query),
      sorted(headers),
      sorted(options?.headers),
      options?.responseType?.name ?? '',
      forceRefresh,
    ], toEncodable: (o) => o.toString());
  }

  /// Common post request handler
  Future<Response<dynamic>> post(
    String path, {
    dynamic data,
    Map<String, dynamic>? queryParameters,
    Options? options,
    Map<String, dynamic>? headers,
    ProgressCallback? onSendProgress,
  }) async {
    final response = await _handleRequest(
      path,
      options: options,
      headers: headers,
      queryParameters: queryParameters,
      data: data,
      method: 'POST',
      onSendProgress: onSendProgress,
    );
    return response;
  }

  /// Common put request handler
  Future<Response<dynamic>> put(
    String path, {
    dynamic data,
    Map<String, dynamic>? queryParameters,
    Options? options,
    Map<String, dynamic>? headers,
    ProgressCallback? onSendProgress,
    CancelToken? cancelToken,
  }) async {
    final response = await _handleRequest(
      path,
      options: options,
      headers: headers,
      queryParameters: queryParameters,
      data: data,
      method: 'PUT',
      onSendProgress: onSendProgress,
      cancelToken: cancelToken,
    );
    return response;
  }

  /// Common patch request handler
  Future<Response<dynamic>> patch(
    String path, {
    dynamic data,
    Map<String, dynamic>? queryParameters,
    Options? options,
    Map<String, dynamic>? headers,
    ProgressCallback? onSendProgress,
  }) async {
    final response = await _handleRequest(
      path,
      options: options,
      headers: headers,
      queryParameters: queryParameters,
      data: data,
      method: 'PATCH',
      onSendProgress: onSendProgress,
    );
    return response;
  }

  /// Common delete request handler
  Future<Response<dynamic>> delete(
    String path, {
    dynamic data,
    Map<String, dynamic>? queryParameters,
    Options? options,
    Map<String, dynamic>? headers,
    ProgressCallback? onSendProgress,
  }) async {
    final response = await _handleRequest(
      path,
      options: options,
      headers: headers,
      queryParameters: queryParameters,
      data: data,
      method: 'DELETE',
      onSendProgress: onSendProgress,
    );
    return response;
  }

  Future<Response<dynamic>> _handleRequest(
    String path, {
    required String method,
    dynamic data,
    Map<String, dynamic>? queryParameters,
    Options? options,
    Map<String, dynamic>? headers,
    bool forceRefresh = false,
    Duration? cacheDuration,
    ProgressCallback? onSendProgress,
    CancelToken? cancelToken,
  }) async {
    // Global guard: never issue a request with an empty/blank URL. An empty path
    // reaches Dio from null image URLs (getImage() -> '') or a missing signed
    // upload URL, and Dio.request/download throws an opaque error on it. Reject
    // early with a DioException so the normal Either/execute error paths handle
    // it as a failure instead of crashing the caller.
    if (path.trim().isEmpty) {
      throw DioException(
        requestOptions: RequestOptions(path: path),
        type: DioExceptionType.cancel,
        error: 'Empty request URL',
      );
    }
    if (AuthService().canMakeRequest(path)) {
      // The caller's Options (content type, timeouts) never carry the verb, and Dio reads a missing
      // method as GET: the verb is always the one the call named.
      final Options requestOptions = (options ?? Options()).copyWith(method: method);
      requestOptions.headers = requestOptions.headers ?? {};
      if (method == 'GET') {
        requestOptions.connectTimeout ??= getConnectTimeout;
        requestOptions.receiveTimeout ??= getReceiveTimeout;
      }

      if (headers != null) {
        requestOptions.headers?.addAll(headers);
      }

      // Opt-in caching: only GET requests that explicitly pass a cacheDuration
      // attach a per-request CacheOptions. Everything else (writes, untagged
      // GETs) carries no cache extra and falls to the global noCache default,
      // so it is never stored — dynamic endpoints are uncacheable by
      // construction. forceCache stores the response even when the server sends
      // no cache directives; maxStale bounds its lifetime to [cacheDuration].
      if (method == 'GET' && cacheDuration != null) {
        final cacheOptions = CacheOptions(
          store: _cacheStore,
          // Partition entries per signed-in user (see [_scopedCacheKey]).
          keyBuilder: _scopedCacheKey,
          policy: forceRefresh
              ? CachePolicy.refreshForceCache
              : CachePolicy.forceCache,
          maxStale: cacheDuration,
          // A transient server 5xx or a network failure is ridden out with the cache.
          hitCacheOnErrorCodes: const [500, 502, 503, 504],
          hitCacheOnNetworkFailure: true,
        );
        requestOptions.extra = {
          ...?requestOptions.extra,
          ...cacheOptions.toExtra(),
        };
      }

      Response<dynamic> response = await dio.request(
        path,
        data: data,
        queryParameters: queryParameters,
        options: requestOptions,
        cancelToken: cancelToken ?? _scopeTokenOf(requestOptions) ?? this.cancelToken,
        onSendProgress: onSendProgress,
      );

      return response;
    } else {
      // Signed out on a path that needs a session: a failure like any other, so the caller's error
      // path answers it. A quiet empty 401 reached callers as a body they then failed to parse.
      final request = RequestOptions(path: path, method: method);
      throw DioException(
        requestOptions: request,
        type: DioExceptionType.badResponse,
        response: Response<dynamic>(
          requestOptions: request,
          statusCode: 401,
          data: {'message': StringManager.sessionExpired.tr()},
        ),
      );
    }
  }

  /// The key under which [ApiClient] hands a [RequestScope]'s token to [_handleRequest] (carried in `Options.extra`, so the
  /// verbs keep one signature that every test double of this class implements).
  static const String scopeCancelKey = 'scope_cancel_token';

  static CancelToken? _scopeTokenOf(Options options) {
    final token = options.extra?[scopeCancelKey];
    return token is CancelToken ? token : null;
  }

  void refreshHeaders() {
    final headers = {
      'Accept': 'application/json',
      'Content-Type': 'application/json; charset=utf-8',
      'X-localization': AppLanguage.code,
      'tz': timeZoneHeaderValue(),
      ...RequestHeaders.collect(),
    };

    dio.options.headers.addAll(headers);

    Methods.printLog("[DioFactory] 🔁 Headers refreshed, tz: ${timeZoneHeaderValue()}");
  }
}

import 'dart:io';

import 'package:dio/dio.dart';
import 'package:dio/io.dart';
import 'package:flutter/foundation.dart';
import 'package:pretty_dio_logger/pretty_dio_logger.dart';

import '../core/kit_version.dart';
import '../core/token_refresh.dart';

/// HTTP client for the UTD Stream Engine API.
///
/// In-room operations (seats, speakers, bans, roles) use the grey-cloud engine host
/// `https://engine.udt-stream.com` (see [defaultBaseUrl]): the long-lived calls that hit the 0-byte room
/// timeouts on the edge. The device makes no token call: tokens come from the app's server (see `tokenProvider`).
/// All seat & speaker endpoints live under `/api/v1/rooms/:name/...`
class UTDApiClient {
  /// Default base URL for in-room engine operations (seats, speakers, bans, roles).
  static const String defaultBaseUrl = 'https://engine.udt-stream.com';

  /// For tests and for the kit's own development only: a host (`http://127.0.0.1:3200`) that replaces the engine host of [UTDRoomController.initApi]
  /// in a DEBUG build. A release build ignores it completely (the bearer and the app id never go to a host an app chose). A value that is not a
  /// plain `http(s)://host[:port]` (a user info, a query, a fragment, no host) is ignored too.
  @visibleForTesting
  static String? debugBaseUrl;

  /// The host [UTDRoomController.initApi] really uses for [requested]: [debugBaseUrl] in a debug build when it is valid, otherwise [requested]. Internal to the
  /// kit (it is not part of the supported API).
  static String resolveBaseUrl(String requested, {bool? debugMode}) {
    final d = debugBaseUrl;
    if (!(debugMode ?? kDebugMode) || d == null) return requested;
    final u = Uri.tryParse(d);
    final ok = u != null && (u.scheme == 'http' || u.scheme == 'https') && u.host.isNotEmpty && u.userInfo.isEmpty && !u.hasQuery && !u.hasFragment;
    return ok ? d : requested;
  }

  /// Process-wide HTTP transport shared by every [UTDApiClient]. One dart:io
  /// [HttpClient] kept alive across room enter/exit means a re-entry reuses
  /// the pooled TLS connection to the engine hosts instead of paying a fresh
  /// DNS+TCP+TLS handshake (~60-200ms on mobile) — the pool used to be
  /// per-controller and was closed on room exit. idleTimeout is raised from
  /// dart:io's 15s default so a leave→rejoin within a minute still hits a warm
  /// socket. Never closed: connection warm-up must survive [dispose].
  static final HttpClient sharedHttpClient = HttpClient()
    ..idleTimeout = const Duration(seconds: 60);

  final Dio _dio;
  final String baseUrl;

  /// Whether this instance rides [sharedHttpClient] (default-constructed Dio).
  /// An injected [Dio] (tests) keeps its own transport and is closed on dispose.
  final bool _usesSharedTransport;

  /// Creates a new [UTDApiClient].
  ///
  /// [baseUrl] defaults to [defaultBaseUrl] (`https://engine.udt-stream.com`).
  UTDApiClient({
    this.baseUrl = defaultBaseUrl,
    String? appId,
    Dio? dio,
  })  : _dio = dio ?? Dio(),
        _usesSharedTransport = dio == null && !kIsWeb {
    if (_usesSharedTransport) {
      _dio.httpClientAdapter =
          IOHttpClientAdapter(createHttpClient: () => sharedHttpClient);
    }
    _dio.options
      ..baseUrl = baseUrl
      ..headers = {
        'Accept': 'application/json',
        'Content-Type': 'application/json; charset=utf-8',
        // Which kit release this is. Unconditional and on BOTH clients: a device that only ever
        // mints and a device that only ever acts in-room must both be countable, and the whole
        // point is to know what is out there — a header that appears on some calls and not others
        // undercounts exactly the apps we most need to see.
        //
        // A label, not a credential: it names the library, nothing about the app, the user or the
        // project. Those have their own headers, and this one is safe in any log.
        'X-UTD-Kit': kitUserAgent,
        if (appId != null) 'X-App-Id': appId,
        // In-room calls authenticate with the per-user bearer your server minted (see updateToken).
      }
      // Fail fast into the caller's retry path: a hung engine must not eat
      // the whole join budget (15s/15s let one stuck call stall entry).
      ..connectTimeout = const Duration(seconds: 5)
      ..receiveTimeout = const Duration(seconds: 8)
      ..responseType = ResponseType.json;

    if (kDebugMode) {
      _dio.interceptors.add(
        PrettyDioLogger(
          // Headers and bodies stay off: requests carry the per-user bearer
          // and the token response carries the JWT — none may
          // be echoed to logs — and dumping bodies inflates debug join timings.
          requestHeader: false,
          requestBody: false,
          responseBody: false,
          responseHeader: false,
          error: true,
          compact: true,
          maxWidth: 90,
        ),
      );
    }
  }

  /// Update the API key (e.g. after re-authentication).
  void updateApiKey(String apiKey) {
    _dio.options.headers['X-API-Key'] = apiKey;
  }

  /// Update the authorization token.
  void updateToken(String token) {
    _dio.options.headers['Authorization'] = 'Bearer $token';
  }

  /// Marks a request that has already been retried after a token renewal, so
  /// one expiry can never turn into a retry loop.
  static const String _retriedFlag = 'utd_token_retried';

  /// Marks a request as BACKGROUND: something the kit sends on a timer, that no
  /// user is waiting on and that nothing depends on. Such a request is never
  /// worth renewing a token for — see [setTokenExpiryHandler].
  static const String backgroundFlag = 'utd_background';

  /// Teaches this client to recover from an expired user token.
  ///
  /// [onExpired] must produce a FRESH bearer (or null when it could not); the
  /// refused request is then replayed once with it. Without this the kit kept
  /// sending a dead token at its normal cadence — measured at 715 refusals for
  /// one user in a day, with every seat, role and moderation call in that
  /// window failing while the room looked fine.
  ///
  /// Exactly one replay per request: a second 401 is the caller's answer. Only
  /// the engine's expiry refusal triggers it (see [utdIsTokenExpiredResponse]);
  /// a revoked or wrong-project token is a 401 that re-minting cannot fix.
  void setTokenExpiryHandler(Future<String?> Function() onExpired) {
    _dio.interceptors.add(
      InterceptorsWrapper(
        onError: (error, handler) async {
          final response = error.response;
          final alreadyRetried =
              error.requestOptions.extra[_retriedFlag] == true;
          // Telemetry must never drive session recovery. A quality report is
          // worth nothing the moment it fails, but it arrives on a 15-second
          // timer — so on a dead session it called the refresher four times a
          // minute, restarting a backoff chain built to space five attempts
          // over 2.5 minutes. The renewal that might have recovered the session
          // never got the quiet it needed to run; the report that could not
          // matter was starving the call that could.
          //
          // Measured over three days on production: 17,553 expiry refusals,
          // 17,506 of them `POST /api/v1/quality`, across 41 identities — one
          // refused 2,879 times over 44 hours. A user's own action still gets
          // its renewal, immediately, every time.
          final isBackground =
              error.requestOptions.extra[backgroundFlag] == true;
          if (alreadyRetried ||
              isBackground ||
              !utdIsTokenExpiredResponse(
                statusCode: response?.statusCode,
                body: response?.data,
                headers: response?.headers.map,
              )) {
            return handler.next(error);
          }

          final freshToken = await onExpired();
          if (freshToken == null || freshToken.isEmpty) {
            return handler.next(error);
          }

          final options = error.requestOptions
            ..extra[_retriedFlag] = true
            ..headers['Authorization'] = 'Bearer $freshToken';
          try {
            handler.resolve(await _dio.fetch<dynamic>(options));
          } on DioException catch (e) {
            handler.next(e);
          }
        },
      ),
    );
  }

  /// Whether a per-user bearer has been applied.
  ///
  /// The privileged in-room routes reject a request without one, so a caller that
  /// polls (quality telemetry) can check first instead of sending requests that are
  /// certain to 401 — measured at 995 rejected reports in a single day, every one of
  /// them paid for out of a user's battery and data plan.
  bool get hasUserToken => _dio.options.headers['Authorization'] != null;

  // ---------------------------------------------------------------------------
  // HTTP Methods
  // ---------------------------------------------------------------------------

  Future<Map<String, dynamic>> get(
    String path, {
    Map<String, dynamic>? queryParameters,
  }) async {
    final response = await _dio.get(
      path,
      queryParameters: queryParameters,
    );
    return _parseResponse(response);
  }

  /// [background] marks a timer-driven call no user is waiting on: it is still
  /// sent and still authenticated, but an expired token will NOT be renewed for
  /// it. See [setTokenExpiryHandler].
  ///
  /// [headers] are sent on this request only (for example `Idempotency-Key`).
  /// [timeout] replaces the receive/send timeout of this request only.
  Future<Map<String, dynamic>> post(
    String path, {
    Map<String, dynamic>? data,
    bool background = false,
    Map<String, String>? headers,
    Duration? timeout,
  }) async {
    final response = await _dio.post(
      path,
      data: data,
      options: (background ||
              (headers != null && headers.isNotEmpty) ||
              timeout != null)
          ? Options(
              extra: background ? {backgroundFlag: true} : null,
              headers: headers,
              receiveTimeout: timeout,
              sendTimeout: timeout,
            )
          : null,
    );
    return _parseResponse(response);
  }

  Future<Map<String, dynamic>> put(
    String path, {
    Map<String, dynamic>? data,
  }) async {
    final response = await _dio.put(path, data: data);
    return _parseResponse(response);
  }

  Future<Map<String, dynamic>> delete(
    String path, {
    Map<String, dynamic>? data,
  }) async {
    final response = await _dio.delete(path, data: data);
    return _parseResponse(response);
  }

  // ---------------------------------------------------------------------------
  // Private
  // ---------------------------------------------------------------------------

  Map<String, dynamic> _parseResponse(Response response) {
    if (response.data is Map<String, dynamic>) {
      return response.data as Map<String, dynamic>;
    }
    return {'data': response.data};
  }

  /// Dispose resources. When riding the shared transport, the Dio is NOT
  /// closed — closing it would tear down [sharedHttpClient]'s warm connections,
  /// which must survive room exit → re-entry. Injected Dios close as before.
  void dispose() {
    if (!_usesSharedTransport) _dio.close();
  }
}

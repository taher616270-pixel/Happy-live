import 'package:general/src/core/index.dart';

/// The one door a feature sends a request through. It rides [DioFactory] (token, language and device headers, GET
/// timeouts and retry, the cache, 401/505 sign-out, the ban handler, Crashlytics) and answers in one shape:
/// `Right(response)` or `Left(NetworkExceptions)`, never a thrown [DioException]. The failure's [FailureKind] and
/// translated [NetworkFailureX.message] come from [NetworkExceptions].
class ApiClient {
  ApiClient([DioFactory? factory]) : _factory = factory ?? DioFactory();

  final DioFactory _factory;

  ResultFuture<Response<dynamic>> get(
    String path, {
    Map<String, dynamic>? queryParameters,
    Options? options,
    bool forceRefresh = false,
    Duration? cacheDuration,
    RequestScope? scope,
  }) =>
      execute(() => _factory.get(
            path,
            queryParameters: queryParameters,
            options: scope.attach(options),
            forceRefresh: forceRefresh,
            cacheDuration: cacheDuration,
          ));

  ResultFuture<Response<dynamic>> post(
    String path, {
    dynamic data,
    Map<String, dynamic>? queryParameters,
    Options? options,
    ProgressCallback? onSendProgress,
    RequestScope? scope,
  }) =>
      execute(() => _factory.post(
            path,
            data: data,
            queryParameters: queryParameters,
            options: scope.attach(options),
            onSendProgress: onSendProgress,
          ));

  ResultFuture<Response<dynamic>> put(
    String path, {
    dynamic data,
    Map<String, dynamic>? queryParameters,
    Options? options,
    ProgressCallback? onSendProgress,
    RequestScope? scope,
  }) =>
      execute(() => _factory.put(
            path,
            data: data,
            queryParameters: queryParameters,
            options: scope.attach(options),
            onSendProgress: onSendProgress,
          ));

  ResultFuture<Response<dynamic>> patch(
    String path, {
    dynamic data,
    Map<String, dynamic>? queryParameters,
    Options? options,
    RequestScope? scope,
  }) =>
      execute(() => _factory.patch(
            path,
            data: data,
            queryParameters: queryParameters,
            options: scope.attach(options),
          ));

  ResultFuture<Response<dynamic>> delete(
    String path, {
    dynamic data,
    Map<String, dynamic>? queryParameters,
    Options? options,
    RequestScope? scope,
  }) =>
      execute(() => _factory.delete(
            path,
            data: data,
            queryParameters: queryParameters,
            options: scope.attach(options),
          ));
}

/// Cancels the requests a screen started when it goes away: create one in the bloc or state, pass it as `scope:`,
/// call [cancel] in `close()` / `dispose()`. A cancelled request answers `Left(RequestCancelled)`, which shows nothing.
class RequestScope {
  final CancelToken token = CancelToken();

  void cancel() {
    if (!token.isCancelled) token.cancel('scope closed');
  }
}

extension _ScopeOptions on RequestScope? {
  /// The caller's options with this scope's token riding in `extra` (read by [DioFactory]); untouched when there is no scope.
  Options? attach(Options? options) {
    final scope = this;
    if (scope == null) return options;
    final base = options ?? Options();
    return base.copyWith(extra: {...?base.extra, DioFactory.scopeCancelKey: scope.token});
  }
}

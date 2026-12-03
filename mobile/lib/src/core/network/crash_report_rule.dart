import 'dart:io';

import 'package:dio/dio.dart';

/// The one rule for what a failed request leaves in Crashlytics, used by the HTTP layer, the app's last error handlers and the
/// realtime link: an issue only for a fault of the server or of the contract; every other failure is a log line.
abstract final class NetworkCrashRule {
  /// The `Options.extra` key a request sets to `false` to keep its failures out of the Crashlytics issues (they stay a log line).
  static const String optOutExtra = 'crashlytics';

  /// Set on a request whose failure was already recorded, so a caller that catches it (or the zone, or the retry that comes back
  /// with the same options) does not record it twice.
  static const String _recordedExtra = 'crashlytics_recorded';

  /// Statuses that are not a fault of the app: answers the server gives on purpose and the app handles (400, 401, 403, 404,
  /// 409, 422, 429, 505), and the server being deployed or down (502, 503, 504), which its own monitoring shows.
  static const Set<int> _quietStatuses = {400, 401, 403, 404, 409, 422, 429, 502, 503, 504, 505};

  /// Whether a failed request is an issue of its own in Crashlytics: a fault of the server (500 and any 5xx but 502/503/504), a
  /// status the contract does not have (405, 413...), a body that did not parse, a bad certificate. Not the phone's network (a
  /// timeout, no connection, no DNS, a cancel), not the answers in [_quietStatuses], not a request that opted out
  /// ([optOutExtra] = false).
  static bool recordsAsIssue(DioException dioError) {
    if (dioError.requestOptions.extra[optOutExtra] == false) return false;
    switch (dioError.type) {
      case DioExceptionType.connectionTimeout:
      case DioExceptionType.sendTimeout:
      case DioExceptionType.receiveTimeout:
      case DioExceptionType.transformTimeout:
      case DioExceptionType.connectionError:
      case DioExceptionType.cancel:
        return false;
      case DioExceptionType.unknown:
        return dioError.error is! IOException;
      case DioExceptionType.badCertificate:
        return true;
      case DioExceptionType.badResponse:
        final status = dioError.response?.statusCode;
        return status == null || !_quietStatuses.contains(status);
    }
  }

  /// Whether whoever caught [error] (a feature, the zone, the platform handler) should still make it a Crashlytics issue: not a
  /// [DioException] that is no issue under [recordsAsIssue], and not one already recorded. Any other error: yes.
  static bool needsIssue(Object error) {
    if (error is! DioException) return true;
    return recordsAsIssue(error) && !wasRecorded(error);
  }

  /// The failure of this request was recorded already.
  static bool wasRecorded(DioException dioError) => dioError.requestOptions.extra[_recordedExtra] == true;

  /// Marks the failure of this request as recorded.
  static void markRecorded(DioException dioError) => dioError.requestOptions.extra[_recordedExtra] = true;

  /// The log line a failed request leaves in Crashlytics: type, status, method and path, never the query (it carries user ids).
  static String breadcrumbOf(DioException dioError) {
    final o = dioError.requestOptions;
    final status = dioError.response?.statusCode;
    return 'dio ${dioError.type.name}${status == null ? '' : ' $status'}: ${o.method} ${o.uri.path}';
  }
}

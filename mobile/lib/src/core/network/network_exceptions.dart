import 'dart:io';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/network/server_error.dart';

class NetworkExceptions {
  const NetworkExceptions({this.server});

  /// What the server's error body said (`code`, `message`, `fields`), when the
  /// answer was the API's one error shape. Null for an answer in the old shape
  /// and for failures that never reached the server (offline, timeout).
  final ServerError? server;

  /// The machine-readable reason (`insufficient_balance`): screens
  /// branch on this, never on [serverMessage].
  String? get serverCode => server?.code;

  /// The server's text in the user's language, shown as it is.
  String? get serverMessage => server?.message;

  /// Per-field problems of a failed validation.
  Map<String, List<String>> get fields => server?.fields ?? const {};

  /// The wait a `Retry-After` header asks for: seconds, or an HTTP date. Null when absent or unreadable.
  static Duration? retryAfterOf(Response? response, {DateTime? now}) {
    final value = response?.headers.value('retry-after')?.trim();
    if (value == null || value.isEmpty) return null;
    final seconds = int.tryParse(value);
    if (seconds != null) return seconds < 0 ? null : Duration(seconds: seconds);
    try {
      final wait = HttpDate.parse(value).difference(now ?? DateTime.now().toUtc());
      return wait.isNegative ? Duration.zero : wait;
    } catch (_) {
      return null;
    }
  }

  static NetworkExceptions handleResponse(Response? response) {
    List<String> errors = [];
    final data = response?.data;
    final server = ServerError.fromBody(data);
    if (data is Map<String, dynamic>) {
      if (data.containsKey("errors")) {
        final errorsData = data["errors"];
        if (errorsData is Map<String, dynamic>) {
          errorsData.forEach((key, value) {
            errors.add("${value.first}\n");
          });
        }
      } else {
        errors.add(data["message"] ?? StringManager.errUnknown.tr());
      }
    }

    String error = errors
        .toString()
        .replaceAll("[", "")
        .replaceAll("]", "")
        .replaceAll(",", "")
        .trim();
    // The API's own error shape: its message is shown as it is (the join above
    // would eat its commas).
    if (server != null && server.message.isNotEmpty) error = server.message;
    // An answer that is not the API's JSON (a proxy's HTML page, a 413/502 from in front of it) has
    // nothing to read: say so in words instead of an empty toast.
    final saidNothing = error.isEmpty;
    if (saidNothing) error = FailureMessage.unexpectedErrorOccurred.tr();

    int statusCode = response?.statusCode ?? 0;
    final ban = BanNotice.fromResponse(statusCode, data);
    if (ban != null) return UserBanned(ban);
    switch (statusCode) {
      case 377:
        return BadRequest(error, server: server);
      case 400:
        return BadRequest(error, server: server);
      case 403:
        return BadRequest(error, server: server);
      case 401:
        // Logout/token teardown is owned solely by DioFactory._handleAuthFailure
        // (single-flight guarded). Clearing the token here too caused a
        // double logout on 401. This branch only maps the error for display.
        return UnauthorizedRequest(error, server: server);
      case 404:
        return NotFound(error, server: server);
      case 405:
        // The server words a refusal itself (translated); keep it so the user
        // reads why instead of a generic "Method Not Allowed".
        final serverMessage = data is Map ? data["message"] : null;
        return MethodNotAllowed(
          serverMessage is String && serverMessage.trim().isNotEmpty
              ? serverMessage
              : null,
          server,
        );
      case 408:
        return RequestTimeout(server: server);
      case 409:
        // `data.code` tells one kind of conflict (an id already owned) from a
        // duplicate request (idempotency), which share the status.
        final body = data is Map ? data['data'] : null;
        final code = body is Map ? body['code'] : null;
        return Conflict(error,
            code: code is String ? code : null, server: server);
      case 410:
        return PasswordWrong(error, server: server);
      case 422:
        return UnprocessableEntity(error, server: server);
      case 429:
        // Said in words, with how long the server asked to wait (`Retry-After`) when it did.
        return TooManyRequests(saidNothing ? StringManager.errTooManyRequests.tr() : error,
            server: server, retryAfter: retryAfterOf(response));
      case 444:
        return TooManyRequests(error, server: server);
      case 407:
        return DefaultError(error, server: server);
      case 500:
        return InternalServerError(error, server: server);
      case 503:
        return ServiceUnavailable(server: server);
      case 505:
        return AnotherDeviceLoggedIn(error, server: server);
      default:
        int responseCode = statusCode;
        return DefaultError(
            StringManager.errInvalidStatusCode
                .tr(namedArgs: {'code': '$responseCode'}),
            server: server);
    }
  }

  static NetworkExceptions getDioException(error) {
    try {
      // If the error is already a NetworkExceptions, return it directly
      if (error is NetworkExceptions) {
        return error;
      }

      // 🔵 Dio errors
      if (error is DioException) {
        switch (error.type) {
          case DioExceptionType.cancel:
            return const RequestCancelled();
          case DioExceptionType.connectionTimeout:
            return const RequestTimeout();
          case DioExceptionType.receiveTimeout:
          case DioExceptionType.sendTimeout:
          case DioExceptionType.transformTimeout:
            return const SendTimeout();
          case DioExceptionType.badResponse:
            return handleResponse(error.response);
          case DioExceptionType.connectionError:
            // The connection never produced a response, so there is no status
            // to read. Passing the null response to handleResponse read its
            // code as 0 and fell through to the default branch, so a phone on
            // a dying signal was told "Received invalid status code: 0" — a
            // message that says nothing to the user and points support at the
            // server, which was answering fine the whole time.
            return const NoInternetConnection();
          case DioExceptionType.badCertificate:
            // Also responseless, but NOT a connectivity problem: the server was
            // reached and its certificate was refused. Saying "no internet"
            // here would send everyone hunting the wrong thing.
            return const ServiceUnavailable();
          case DioExceptionType.unknown:
            // Dio wraps a dropped connection as `unknown` with the real cause
            // attached. Every dart:io failure of the transport is one: a socket
            // error, a TLS handshake that dropped, a connection closed before
            // the headers came. None of them got an answer, so a second try can
            // pass, and the splash only retries a failure that reads as this.
            return error.error is IOException
                ? const NoInternetConnection()
                : const UnexpectedError();
        }
      }

      // 🔴 Socket (no internet)
      if (error is SocketException) {
        return const NoInternetConnection();
      }

      // 🟠 Format issues
      if (error is FormatException) {
        return const FormatException();
      }

      // 🟣 Type casting / runtime mismatch
      if (error.toString().contains("is not a subtype of")) {
        Methods.printLog("⚠️ Type casting issue: $error");
        return const UnableToProcess();
      }

      // ⚫ Unknown fallback
      Methods.printLog("⚠️ Unknown error type: ${error.runtimeType}");
      return const UnexpectedError();
    } catch (e, stack) {
      Methods.printLog("⚠️ getDioException catch: $e\n$stack");
      return const UnexpectedError();
    }
  }

  static String getErrorMessage(NetworkExceptions networkExceptions) {
    // The server's own wording is shown as it is; the local texts below are for
    // failures that never got an answer and for the old error shape.
    final fromServer = networkExceptions.serverMessage;
    if (fromServer != null &&
        fromServer.isNotEmpty &&
        networkExceptions is! UserBanned) {
      return fromServer;
    }
    String message = "";
    if (networkExceptions is NotFound) {
      message = networkExceptions.error;
    } else if (networkExceptions is NoInternetConnection) {
      message = FailureMessage.noInternetConnection.tr();
    } else if (networkExceptions is RequestCancelled) {
      message = FailureMessage.requestCancelled.tr();
    } else if (networkExceptions is InternalServerError) {
      message = networkExceptions.error;
    } else if (networkExceptions is ServiceUnavailable) {
      message = FailureMessage.serviceUnavailable.tr();
    } else if (networkExceptions is MethodNotAllowed) {
      message = networkExceptions.error ?? FailureMessage.methodAllowed.tr();
    } else if (networkExceptions is BadRequest) {
      message = networkExceptions.error;
    } else if (networkExceptions is UnauthorizedRequest) {
      message = networkExceptions.error;
    } else if (networkExceptions is UnprocessableEntity) {
      message = networkExceptions.error;
    } else if (networkExceptions is UnexpectedError) {
      message = FailureMessage.unexpectedErrorOccurred.tr();
    } else if (networkExceptions is RequestTimeout) {
      message = FailureMessage.connectionRequestTimeout.tr();
    } else if (networkExceptions is Conflict) {
      message = networkExceptions.error;
    } else if (networkExceptions is SendTimeout) {
      message = FailureMessage.sendTimeoutInConnectionWithAPIServer.tr();
    } else if (networkExceptions is UnableToProcess) {
      message = FailureMessage.unableToProcessTheData.tr();
    } else if (networkExceptions is DefaultError) {
      message = networkExceptions.error;
    } else if (networkExceptions is FormatException) {
      message = FailureMessage.unexpectedErrorOccurred.tr();
    } else if (networkExceptions is AnotherDeviceLoggedIn) {
      message = networkExceptions.error;
    } else if (networkExceptions is PasswordWrong) {
      message = networkExceptions.error;
    } else if (networkExceptions is TooManyRequests) {
      message = networkExceptions.error;
    } else if (networkExceptions is UserBanned) {
      // The interceptor already shows the banned screen or the restriction
      // sheet; a toast with the same news on top would only repeat it.
      message = '';
    }

    return message;
  }
}

// ====== Network Exceptions ======
class RequestCancelled extends NetworkExceptions {
  const RequestCancelled();
}

class UnauthorizedRequest extends NetworkExceptions {
  final String error;
  const UnauthorizedRequest(this.error, {super.server});
}

class BadRequest extends NetworkExceptions {
  final String error;
  const BadRequest(this.error, {super.server});
}

class NotFound extends NetworkExceptions {
  final String error;
  const NotFound(this.error, {super.server});
}

class MethodNotAllowed extends NetworkExceptions {
  /// The server's own (translated) refusal text, when it sent one.
  final String? error;
  const MethodNotAllowed([this.error, ServerError? server]) : super(server: server);
}

class RequestTimeout extends NetworkExceptions {
  const RequestTimeout({super.server});
}

class SendTimeout extends NetworkExceptions {
  const SendTimeout();
}

class UnprocessableEntity extends NetworkExceptions {
  final String error;
  const UnprocessableEntity(this.error, {super.server});
}

class Conflict extends NetworkExceptions {
  final String error;
  final String? code;
  const Conflict(this.error, {this.code, super.server});
}

class InternalServerError extends NetworkExceptions {
  final String error;
  const InternalServerError(this.error, {super.server});
}

class ServiceUnavailable extends NetworkExceptions {
  const ServiceUnavailable({super.server});
}

class NoInternetConnection extends NetworkExceptions {
  const NoInternetConnection();
}

class FormatException extends NetworkExceptions {
  const FormatException();
}

class UnableToProcess extends NetworkExceptions {
  const UnableToProcess();
}

class DefaultError extends NetworkExceptions {
  final String error;
  const DefaultError(this.error, {super.server});
}

class UnexpectedError extends NetworkExceptions {
  const UnexpectedError();
}

class TooManyRequests extends NetworkExceptions {
  final String error;

  /// How long the server asked to wait before asking again, when it said.
  final Duration? retryAfter;
  const TooManyRequests(this.error, {super.server, this.retryAfter});
}

class PasswordWrong extends NetworkExceptions {
  final String error;
  const PasswordWrong(this.error, {super.server});
}

/// A ban refusal (whole app, or one action when [BanNotice.isRestriction]). The
/// Dio interceptor has already shown the banned screen or handed it to the partial-ban handler; this carries no message so no page adds a toast or an error view text.
class UserBanned extends NetworkExceptions {
  final BanNotice notice;
  const UserBanned(this.notice);
}

class AnotherDeviceLoggedIn extends NetworkExceptions {
  final String error;
  const AnotherDeviceLoggedIn(this.error, {super.server});
}

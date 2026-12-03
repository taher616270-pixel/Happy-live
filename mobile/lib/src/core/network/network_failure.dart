import 'package:general/src/core/index.dart';

/// What a failed request is, in the five words a screen decides on. [NetworkExceptions] keeps the detail
/// (status wording, server code, fields); this is the one grouping every screen reads instead of its own `is` chain.
enum FailureKind {
  /// The request never got an answer (no connection, a timeout). Asking again can pass.
  network,

  /// The server answered and could not do it (5xx, 404, 405, a body that did not parse, too many requests).
  server,

  /// The session or the account is the problem (401, 505, a wrong password, a ban).
  auth,

  /// The server refused what was sent (400/403/409/422): the message says what to change.
  validation,

  /// The caller cancelled it; nothing to show.
  cancelled,
}

extension NetworkFailureX on NetworkExceptions {
  FailureKind get kind {
    final self = this;
    if (self is NoInternetConnection || self is RequestTimeout || self is SendTimeout) return FailureKind.network;
    if (self is RequestCancelled) return FailureKind.cancelled;
    if (self is UnauthorizedRequest || self is AnotherDeviceLoggedIn || self is PasswordWrong || self is UserBanned) {
      return FailureKind.auth;
    }
    if (self is BadRequest || self is UnprocessableEntity || self is Conflict) return FailureKind.validation;
    return FailureKind.server;
  }

  /// The text to show, in the user's language: the server's own wording when it sent one, else the translated
  /// local copy. Empty when there is nothing to say (a ban already has its own screen, a cancel is silent).
  String get message => kind == FailureKind.cancelled ? '' : NetworkExceptions.getErrorMessage(this);

  /// Whether a "Try again" can change the outcome.
  bool get canRetry => kind == FailureKind.network || kind == FailureKind.server;
}

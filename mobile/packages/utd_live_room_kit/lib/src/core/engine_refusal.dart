/// The engine's machine-readable refusal contract.
///
/// A refusal carries two fields next to the human message:
///
/// ```json
/// { "message": "...", "code": "project_suspended", "retryable": false }
/// ```
///
/// This kit used to classify refusals by SEARCHING THE MESSAGE TEXT — a 403
/// was a ban if its message contained `ban`, and anything else was "service not
/// available". "Project is suspended" contains no `ban`, so a suspended project
/// was never recognised as final: the dialer kept redialing on its 30-second
/// ceiling, forever, and ONE suspended project produced 5,489 token requests.
///
/// Text is a presentation detail — it is translated, reworded, and rewritten by
/// gateways. `code` and `retryable` are the contract, so they are what this kit
/// reads. The text match survives only as a fallback for engines that predate
/// the contract and send neither field.
library;

/// Refusal codes this kit acts on. Any other code is still honoured through
/// [utdRefusalRetryable] — the kit does not need to know a code to obey
/// `retryable: false`.
class UTDRefusalCode {
  const UTDRefusalCode._();

  /// The customer's project is suspended (billing). Paying restores service —
  /// this is a message for the DEVELOPER, never for the end user.
  static const String projectSuspended = 'project_suspended';

  /// The customer account behind the project is suspended. Same shape as
  /// [projectSuspended], different owner of the fix.
  static const String clientSuspended = 'client_suspended';

  /// This end user is banned from the room. A decision about the PERSON.
  static const String userBanned = 'user_banned';

  /// Live streaming / audio rooms are not enabled for this project.
  static const String typeNotEnabled = 'type_not_enabled';
}

/// The engine's `code`, normalised (trimmed, lower-cased), or null when the
/// body carries none — which is exactly how an engine that predates the
/// contract answers, and the signal to fall back to the legacy text match.
String? utdRefusalCode(Object? body) {
  if (body is! Map) return null;
  final raw = body['code'];
  if (raw is! String) return null;
  final code = raw.trim().toLowerCase();
  return code.isEmpty ? null : code;
}

/// The engine's `retryable` verdict, or null when it sent none.
///
/// Null is NOT `true`: "the engine did not say" and "the engine said keep
/// trying" are different, and only the second one may re-arm a retry loop.
bool? utdRefusalRetryable(Object? body) {
  if (body is! Map) return null;
  final raw = body['retryable'];
  if (raw is bool) return raw;
  // A JSON body that reached us through a gateway or a form-encoded proxy can
  // carry the flag as a string or a number.
  if (raw is num) return raw != 0;
  if (raw is String) {
    final v = raw.trim().toLowerCase();
    if (v == 'true' || v == '1') return true;
    if (v == 'false' || v == '0') return false;
  }
  return null;
}

/// True when [code] is one of the suspension codes — a refusal the DEVELOPER
/// resolves (by paying), not the end user.
bool utdIsSuspensionCode(String? code) =>
    code == UTDRefusalCode.projectSuspended ||
    code == UTDRefusalCode.clientSuspended ||
    // `project_suspended_balance|unpaid|manual|abuse`: the same suspension with the cause known.
    (code != null && code.startsWith('project_suspended_'));

/// Implemented by every exception this kit raises for an engine refusal, so
/// one predicate can decide whether knocking again is worth a user's battery.
abstract class UTDEngineRefusal {
  /// The engine's own message. Written for the developer — see
  /// [isSuspension] before putting it in front of an end user.
  String get message;

  /// The engine's `code`, when it sent one.
  String? get code;

  /// The engine's final answer: no delay, no backoff and no number of retries
  /// can turn this refusal into a session.
  bool get isTerminal;

  /// The refusal is about the customer's ACCOUNT (billing), not about this
  /// user or this room.
  bool get isSuspension;
}

/// Whether [error] means "stop dialing", as opposed to "wait and try again".
///
/// Terminal: a ban, a suspended project or client, a service the project never
/// enabled, an explicit `retryable: false` — and a [StateError], which is the
/// kit telling itself it has no way to mint a token at all.
///
/// Not terminal: timeouts, 5xx, and 429 especially — backing off IS the answer
/// to a rate limit.
bool utdIsTerminalRefusal(Object error) {
  if (error is UTDEngineRefusal) return error.isTerminal;
  return error is StateError;
}

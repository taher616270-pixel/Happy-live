import '../core/log.dart';

import '../core/engine_refusal.dart';
import '../core/error_catalog.dart';
import '../models/ban_model.dart';

export '../models/token_response_model.dart';
export '../core/engine_refusal.dart';
export '../core/error_catalog.dart';

/// Thrown when token generation fails for a reason that is neither a ban nor a
/// refusal the engine named: network/timeout, engine 5xx, malformed body.
///
/// Carries the HTTP [statusCode] when available, plus the engine's [code] and
/// [retryable] when it sent them — a `retryable: false` here is as final as a
/// ban, whatever the status code was.
class UTDTokenException implements Exception, UTDEngineRefusal {
  final int? statusCode;

  @override
  final String message;

  @override
  final String? code;

  /// The engine's own verdict. Null means it said nothing, and the kit keeps
  /// its own reading (a transport failure is worth another attempt).
  final bool? retryable;

  UTDTokenException(
    this.message, {
    this.statusCode,
    this.code,
    this.retryable,
  });

  @override
  bool get isTerminal => retryable == false || utdIsFinalCode(code);

  @override
  bool get isSuspension => utdIsSuspensionCode(code);

  @override
  String toString() => 'UTDTokenException($statusCode): $message';
}

/// Your `tokenProvider` throws this to say "no, and do not ask again": the user may not enter this room (your own rule, a blocked account,
/// a closed room), and nothing about it is a failure of the network or of UTD. The kit stops at once: no retry, no redial, no ban dialog and
/// no error screen. The widget calls `onConnectError` (when set) and `onError` with `code`, and when there is no `onConnectError` it leaves
/// the room like the error screen's exit button does. [UTDBannedException] stays what it was (the ban flow).
class UTDTokenDeniedException implements Exception, UTDEngineRefusal {
  /// For the developer's log; never shown to the user by the kit.
  @override
  final String message;

  /// Your own reason code, reported through `onError` (the catalog gives `unknown` text for a code it does not know).
  @override
  final String? code;

  const UTDTokenDeniedException([this.message = 'The token was denied', this.code]);

  @override
  bool get isTerminal => true;

  @override
  bool get isSuspension => false;

  @override
  String toString() => 'UTDTokenDeniedException: $message';
}

/// Thrown on a `429` from the token endpoint — either the per-(project, identity,
/// device) issuance rate limit, or the single-session takeover cooldown (a session
/// is already active on another device and was claimed too recently to supersede).
/// Callers should back off and retry, NOT hammer the endpoint.
class UTDRateLimitedException implements Exception, UTDEngineRefusal {
  @override
  final String message;

  @override
  final String? code;

  const UTDRateLimitedException([
    this.message = 'Too many token requests',
    this.code,
  ]);

  /// Backing off IS the answer to a rate limit, so a 429 is not terminal, with one exception: the
  /// concurrent-room and concurrent-recording caps. Those only free up when the user ends another room, so
  /// redialing on a schedule can never succeed and only adds load (the engine and the catalog say doNotRetry).
  @override
  bool get isTerminal =>
      code == UTDErrorCode.maxConcurrentRooms || code == UTDErrorCode.maxConcurrentRecordings;

  @override
  bool get isSuspension => false;

  @override
  String toString() => 'UTDRateLimitedException: $message';
}

/// Thrown when the engine refuses for a reason no retry can change and that is
/// NOT about this user: the project never enabled this product type, or it is
/// suspended (see [UTDProjectSuspendedException]).
///
/// Distinct from [UTDBannedException] so the UI can say "not available" instead
/// of showing the ban flow.
class UTDServiceNotAvailableException implements Exception, UTDEngineRefusal {
  @override
  final String message;

  final int statusCode;

  /// The engine's refusal code, when it sent one. Null means the refusal came
  /// from an engine that predates the contract and was classified by text.
  @override
  final String? code;

  const UTDServiceNotAvailableException([
    this.message = 'This service is not enabled for this project',
    this.statusCode = 403,
    this.code,
  ]);

  @override
  bool get isTerminal => true;

  @override
  bool get isSuspension => utdIsSuspensionCode(code);

  @override
  String toString() => 'UTDServiceNotAvailableException($statusCode): $message';
}

/// The customer's project — or the customer account behind it — is SUSPENDED:
/// `code: project_suspended` / `code: client_suspended`.
///
/// A subtype of [UTDServiceNotAvailableException] on purpose: an app that
/// already handles "this service is not available" keeps working with no
/// change, while an app that wants to tell its own team to settle the bill can
/// catch this one.
///
/// [message] is written for the DEVELOPER — it explains that paying restores
/// service immediately. Do not put it in front of an end user as if it were a
/// personal block: that is precisely what the old `contains('ban')` match did.
class UTDProjectSuspendedException extends UTDServiceNotAvailableException {
  /// The cause (`balance_exhausted`, `unpaid_invoice`, `manual_admin`, `abuse`) when the engine
  /// sent one. It only reaches a request that proved the project's Server Secret, so an app
  /// build normally sees null. Null means unknown; never show it to an end user.
  final String? reason;

  const UTDProjectSuspendedException(
    String message, {
    String code = UTDRefusalCode.projectSuspended,
    int statusCode = 403,
    this.reason,
  }) : super(message, statusCode, code);

  /// The whole customer account is suspended, not just this project.
  bool get isClientSuspension => code == UTDRefusalCode.clientSuspended;

  @override
  String toString() => 'UTDProjectSuspendedException($statusCode): $message';
}

/// Turns what the engine answered to a token request (its HTTP [status] and JSON [body]) into the kit's own exceptions: a suspended
/// project, a ban, a product type that is not enabled, a rate limit, a refusal with its engine `code`. Use it in your [UTDTokenProvider]
/// when your server forwards the engine's answer, so the kit can tell a final refusal (it stops dialing) from a failure worth another try:
///
/// ```dart
/// final res = await myApi.post('/utd/token', request.toJson());          // your server
/// if (res.statusCode >= 300) throw utdTokenErrorFromResponse(res.statusCode, res.json);
/// return UTDTokenResponse.fromJson(res.json);
/// ```
Object utdTokenErrorFromResponse(int? status, Object? body, {String? fallbackMessage}) {
  final code = utdRefusalCode(body);
  final retryable = utdRefusalRetryable(body);
  final message = (body is Map && body['message'] != null) ? body['message'].toString() : null;

  // Semantics first: `code` is the contract, and it is read BEFORE any status-code branch so a refusal stays what the engine called it
  // no matter which status carried it.
  if (utdIsSuspensionCode(code)) {
    return UTDProjectSuspendedException(
      message ?? 'This service is suspended for this project',
      code: code!,
      statusCode: status ?? 403,
      reason: (body is Map && body['reason'] is String) ? body['reason'] as String : null,
    );
  }
  if (code == UTDRefusalCode.userBanned) {
    return UTDBannedException(message ?? 'User is banned', status ?? 403, code);
  }
  if (code == UTDRefusalCode.typeNotEnabled) {
    return UTDServiceNotAvailableException(message ?? 'This service is not enabled for this project', status ?? 403, code);
  }

  if (code == 'attributes_require_server_secret') {
    // Not a suspended or disabled service: the CALL is wrong. Display attributes are accepted only from a server that holds the Server
    // Secret, which is where the token is minted in 4.0: send them there.
    const why = 'The engine took participant attributes only from your SERVER (POST /api/v1/token with X-App-Secret). Add them to the '
        'body your server sends when it mints the token.';
    utdIntegrationError(why, name: 'UTDAudioRoomKit');
    return UTDTokenException(why, statusCode: status ?? 403, code: code, retryable: false);
  }

  if (status == 403) {
    final text = message ?? 'User is banned';
    // Legacy fallback: ONLY for an engine that sent no `code` at all. The 403 is overloaded there and the message text is the only signal
    // left, so this stays exactly as it was.
    if (code == null && text.toLowerCase().contains('ban')) {
      return UTDBannedException(text);
    }
    return UTDServiceNotAvailableException(text, status ?? 403, code);
  }

  if (status == 429) {
    return UTDRateLimitedException(message ?? 'Too many token requests', code);
  }

  return UTDTokenException(
    message ?? fallbackMessage ?? 'Token request failed',
    statusCode: status,
    code: code,
    retryable: retryable,
  );
}

import 'dart:async';

import '../models/token_response_model.dart';
import 'log.dart';

/// Recognises the engine's "this user token has expired" refusal.
///
/// The engine answers an expired user token with `401
/// {"code":"token_expired"}` and
/// `WWW-Authenticate: Bearer error="invalid_token", error_description="expired"`.
/// A kit that does not read either kept sending the dead token on every
/// privileged call — 715 refusals for a single user in one day, each one paid
/// for out of that user's battery and data, and every moderation action they
/// tried in that window silently failed.
///
/// Both signals are read: the body is the contract, the header is what a proxy
/// or a gateway leaves intact when it rewrites a body. A 401 that is NOT an
/// expiry (a revoked token, a wrong project) returns false — re-minting for
/// those would be an infinite loop, not a fix.
bool utdIsTokenExpiredResponse({
  int? statusCode,
  Object? body,
  Map<String, List<String>>? headers,
}) {
  if (statusCode != 401) return false;

  if (body is Map) {
    final code = body['code'];
    if (code is String && code.trim().toLowerCase() == 'token_expired') {
      return true;
    }
  }

  if (headers != null) {
    for (final entry in headers.entries) {
      if (entry.key.toLowerCase() != 'www-authenticate') continue;
      for (final value in entry.value) {
        final v = value.toLowerCase();
        if (v.contains('invalid_token') && v.contains('expired')) return true;
      }
    }
  }

  return false;
}

/// When to renew a user token that lives [expiresInSeconds] seconds.
///
/// At 80% of its life: late enough that a normal room visit renews nothing,
/// early enough that the renewal has a fifth of the lifetime to survive a bad
/// network before anything is refused. A non-positive or missing lifetime
/// yields null — nothing is scheduled on a number the engine did not send.
Duration? utdProactiveRefreshDelay(int? expiresInSeconds) {
  if (expiresInSeconds == null || expiresInSeconds <= 0) return null;
  final ms = (expiresInSeconds * 1000 * 0.8).round();
  return Duration(milliseconds: ms);
}

/// Owns re-minting the user token: once on an expiry refusal, and ahead of
/// time at 80% of the token's life.
///
/// Single-flight is the point. An expired token fails EVERY in-flight
/// privileged call at once (a seat update, a role read, a quality report), and
/// one re-mint answers all of them; minting per failed call would replace one
/// storm with another and, because the engine enforces a single active session
/// per identity, a burst of mints is itself disruptive.
class UTDTokenRefresher {
  UTDTokenRefresher({
    required Future<UTDTokenResponse> Function() mint,
    required void Function(UTDTokenResponse response) onToken,
    bool Function(Object error)? isRetryable,
    this.retryInitialDelay = const Duration(seconds: 5),
    this.retryMaxDelay = const Duration(seconds: 60),
    this.maxRetries = 5,
  })  : _mint = mint,
        _onToken = onToken,
        _isRetryable = isRetryable ?? _defaultIsRetryable;

  final Future<UTDTokenResponse> Function() _mint;
  final void Function(UTDTokenResponse response) _onToken;

  /// Whether a failed mint is worth another attempt. A network blip is; a ban,
  /// a project without live streaming, and "the kit has no mint source" are
  /// not — retrying those is a battery-funded no-op.
  final bool Function(Object error) _isRetryable;

  /// First retry wait; doubles per consecutive failure up to [retryMaxDelay].
  final Duration retryInitialDelay;
  final Duration retryMaxDelay;

  /// Ceiling on consecutive background retries. With the defaults the chain
  /// spans 5s+10s+20s+40s+60s ≈ 2.5 minutes — long enough to ride out a tunnel,
  /// short enough to stay inside the 20% of lifetime the proactive renewal
  /// leaves, and finite, so a permanently unreachable engine is not knocked on
  /// forever.
  final int maxRetries;

  Future<UTDTokenResponse?>? _inFlight;
  Timer? _proactiveTimer;
  Timer? _retryTimer;
  int _retryAttempt = 0;
  bool _disposed = false;

  /// Consecutive failed renewals since the last successful one. Exposed for
  /// tests and for an integrator that wants to surface "reconnecting".
  int get retryAttempt => _retryAttempt;

  /// Whether a backoff retry is armed.
  bool get hasPendingRetry => _retryTimer?.isActive ?? false;

  /// How many times the underlying mint actually ran. Exposed so an
  /// integrator (and this kit's tests) can assert the single-flight contract.
  int get mintCount => _mintCount;
  int _mintCount = 0;

  /// Re-mints the user token, collapsing concurrent callers onto one mint.
  ///
  /// Never throws: every caller is on a failure path already, and a failed
  /// renewal must surface as "still refused", not as a second exception on top
  /// of the first.
  Future<UTDTokenResponse?> refreshNow() {
    if (_disposed) return Future.value(null);
    final existing = _inFlight;
    if (existing != null) return existing;

    final future = _runMint();
    _inFlight = future;
    return future;
  }

  Future<UTDTokenResponse?> _runMint() async {
    try {
      _mintCount++;
      final response = await _mint();
      if (_disposed) return null;
      _retryAttempt = 0;
      _retryTimer?.cancel();
      _retryTimer = null;
      _onToken(response);
      scheduleProactiveRefresh(response.userTokenExpiresIn);
      return response;
    } catch (e) {
      utdLog(() => '[UTDTokenRefresher] re-mint failed: $e');
      _scheduleRetry(e);
      return null;
    } finally {
      _inFlight = null;
    }
  }

  /// Arms one backoff retry after a failed renewal.
  ///
  /// A renewal that fails once and is never tried again is the same outage as
  /// no renewal at all: the ahead-of-time attempt is the only one the user gets
  /// before the engine starts refusing. So failures back off (5s, 10s, 20s,
  /// 40s, 60s) instead of either giving up or hammering — and stop at
  /// [maxRetries], because an engine that has refused six times in two minutes
  /// is not going to answer the seventh knock any sooner.
  void _scheduleRetry(Object error) {
    if (_disposed) return;
    if (!_isRetryable(error)) {
      utdLog(() => '[UTDTokenRefresher] not retrying: $error');
      _reportChainEnded('the renewal failed in a way waiting cannot fix: $error');
      return;
    }
    if (_retryAttempt >= maxRetries) {
      utdLog(() => '[UTDTokenRefresher] giving up after $maxRetries retries; '
          'the next privileged refusal will try again');
      _reportChainEnded('$maxRetries consecutive renewals failed; '
          'last error: $error');
      return;
    }
    final delay = _backoffFor(_retryAttempt);
    _retryAttempt++;
    _retryTimer?.cancel();
    _retryTimer = Timer(delay, () {
      utdLog(() => '[UTDTokenRefresher] retry $_retryAttempt/$maxRetries');
      unawaited(refreshNow());
    });
  }

  /// Says, where a release build can still show it, that a chain of renewals
  /// ended without a token.
  ///
  /// This failure is almost always in the HOST APP's mint path — a
  /// `tokenProvider` that throws, or a backend that refuses — so it never
  /// reaches our servers and appears in no log we own. Production went three
  /// days with 17,553 expiry refusals against 41 identities and not one re-mint
  /// arriving here: from our side the renewals were simply invisible.
  ///
  /// Announced once per chain, not once per refusal, so it stays readable.
  void _reportChainEnded(String why) {
    utdIntegrationError(
      'The user token could not be renewed: $why. Privileged calls will be '
      'refused until a fresh token arrives. Check the mint path you supplied '
      '(tokenProvider / your backend) — this failure never reaches UTD.',
    );
  }

  Duration _backoffFor(int attempt) {
    final ms = retryInitialDelay.inMilliseconds * (1 << attempt);
    return ms >= retryMaxDelay.inMilliseconds
        ? retryMaxDelay
        : Duration(milliseconds: ms);
  }

  /// Arms the ahead-of-time renewal for a token that lives
  /// [expiresInSeconds] seconds. Replaces any previous schedule; a null or
  /// non-positive lifetime disarms it.
  void scheduleProactiveRefresh(int? expiresInSeconds) {
    _proactiveTimer?.cancel();
    _proactiveTimer = null;
    // A fresh token is in hand — whether this refresher minted it or the host
    // app adopted one of its own — so a retry armed for the previous failure is
    // now a request for a token nobody needs.
    _retryTimer?.cancel();
    _retryTimer = null;
    _retryAttempt = 0;
    if (_disposed) return;
    final delay = utdProactiveRefreshDelay(expiresInSeconds);
    if (delay == null) return;
    _proactiveTimer = Timer(delay, () {
      utdLog(() => '[UTDTokenRefresher] renewing the user token at 80% of its '
          'life (${expiresInSeconds}s)');
      unawaited(refreshNow());
    });
  }

  void dispose() {
    _disposed = true;
    _proactiveTimer?.cancel();
    _proactiveTimer = null;
    _retryTimer?.cancel();
    _retryTimer = null;
  }
}

/// A failed renewal is worth retrying unless the failure says otherwise.
///
/// [StateError] is the kit telling itself it has nothing to ask the token
/// provider with yet (no token was asked for) — no amount of waiting creates
/// one. Everything else (timeout, 5xx, 429) is transient by default; the
/// controller narrows this further with the engine's own refusals.
bool _defaultIsRetryable(Object error) => error is! StateError;

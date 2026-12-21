import 'dart:async';

import 'package:flutter/foundation.dart' show visibleForTesting;
import 'package:utd_stream_sdk/utd_stream_sdk.dart' as sdk;

import '../models/token_response_model.dart';
import 'log.dart';

// The two rules moved to the SDK (4.0); re-exported so the kit's own tests and `utd_api_client.dart` keep their import.
export 'package:utd_stream_sdk/utd_stream_sdk.dart' show utdIsTokenExpiredResponse, utdProactiveRefreshDelay;

/// Renews the user token: once per expiry refusal, and ahead of time at 80% of its life (sooner for a short one).
///
/// The renewal is the SDK's `UTDTokenRenewal` (S-02): ONE mint however many calls were refused at once, a failed mint
/// returns null instead of throwing, backoff 5, 10, 20, 40, 60 s, and the chain ends exactly once: after
/// [maxRetries] retries, or at the first failure [isRetryable] calls final. A chain that ended reports ONE
/// integration error (the channel that survives a release build), and the next refused call starts a new try. This
/// class is the kit's surface over it: the kit's token model in and out, and the integration error.
class UTDTokenRefresher {
  UTDTokenRefresher({
    required Future<UTDTokenResponse> Function() mint,
    required void Function(UTDTokenResponse response) onToken,
    bool Function(Object error)? isRetryable,
    Duration retryInitialDelay = const Duration(seconds: 5),
    Duration retryMaxDelay = const Duration(seconds: 60),
    int maxRetries = 5,
  }) {
    final retryable = isRetryable ?? _defaultIsRetryable;
    _renewal = sdk.UTDTokenRenewal(
      mint: () async {
        _mintEpoch = _epoch;
        _minting = true;
        try {
          final res = await mint();
          _last = res;
          return sdk.UTDTokenResponse(
            token: res.token,
            url: res.url,
            roomName: res.roomName,
            userToken: res.userToken,
            userTokenExpiresIn: res.userTokenExpiresIn,
          );
        } finally {
          _minting = false;
        }
      },
      // A mint that was running when the user left answers for a user who is out: it is dropped (and its re-arm undone below).
      onToken: (_) {
        if (_mintEpoch != _epoch) return;
        onToken(_last!);
      },
      isTerminal: (e) => !retryable(e),
      keepTrying: false,
      retryInitialDelay: retryInitialDelay,
      retryMaxDelay: retryMaxDelay,
      maxRetries: maxRetries,
    );
    _events = _renewal.events.listen((e) {
      // The SDK re-arms (or retries) itself when a mint ends; after [cancelSchedule] nothing may stay armed until a new token comes.
      if (_blocked && e.kind != sdk.UTDTokenRenewalKind.failed) _renewal.stop();
      if (e.kind == sdk.UTDTokenRenewalKind.failed) _reportChainEnded('the renewal failed: ${e.error}');
      if (e.kind == sdk.UTDTokenRenewalKind.retrying) utdLog(() => '[UTDTokenRefresher] re-mint failed, retrying: ${e.error}');
    });
  }

  /// Counts [cancelSchedule] calls; [_mintEpoch] is the count a running mint started under; [_blocked] holds from a cancel until the
  /// next token arms the schedule again.
  int _epoch = 0;
  int _mintEpoch = 0;
  bool _blocked = false;
  bool _minting = false;

  late final sdk.UTDTokenRenewal _renewal;
  late final StreamSubscription<sdk.UTDTokenRenewalEvent> _events;
  UTDTokenResponse? _last;

  /// Called with the text of the integration error when a chain ends. Tests read it; production leaves it null.
  @visibleForTesting
  void Function(String why)? debugOnChainEnded;

  /// Whether a retry after a failed renewal is waiting to fire.
  bool get hasPendingRetry => _renewal.hasPendingRetry;

  /// How many mints this refresher has started.
  int get mintCount => _renewal.mintCount;

  /// Mints a fresh token now, or joins the mint already running. Returns the response, or null when the mint failed
  /// (the failure is handled by the retry chain, never thrown at the caller).
  Future<UTDTokenResponse?> refreshNow() async {
    final epoch = _epoch;
    final token = await _renewal.refreshNow();
    if (epoch != _epoch) {
      _renewal.stop();
      return null;
    }
    if (token == null) return null;
    // The SDK re-arms on the lifetime it was given; an engine that sent none must leave nothing scheduled.
    scheduleProactiveRefresh(_last?.userTokenExpiresIn);
    return _last;
  }

  /// (Re)arms the proactive renewal for a token that lives [expiresInSeconds]. Engines that send no lifetime schedule
  /// nothing: the expiry-refusal path still covers them. A fresh token also cancels a retry armed for the last failure.
  void scheduleProactiveRefresh(int? expiresInSeconds) {
    // The answer of a mint that started before the user left re-arms through the controller's token adoption: that is not a new token.
    if (_minting && _mintEpoch != _epoch) return;
    _blocked = false;
    if (expiresInSeconds == null || expiresInSeconds <= 0) {
      _renewal.stop();
      return;
    }
    _renewal.start(expiresInSeconds);
  }

  /// Stops the renewals (the ahead-of-time one and a retry) without ending the refresher: the controller keeps it for the next room and
  /// arms it again with the next token.
  void cancelSchedule() {
    _epoch++;
    _blocked = true;
    _renewal.stop();
  }

  void _reportChainEnded(String why) {
    debugOnChainEnded?.call(why);
    utdIntegrationError(
      'The user token could not be renewed: $why. Privileged calls will be '
      'refused until a fresh token arrives. Check the mint path you supplied '
      '(tokenProvider / your backend) — this failure never reaches UTD.',
    );
  }

  void dispose() {
    unawaited(_events.cancel());
    _renewal.dispose();
  }
}

bool _defaultIsRetryable(Object error) => error is! StateError;

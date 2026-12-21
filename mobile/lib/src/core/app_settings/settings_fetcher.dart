import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:general/src/core/app_settings/remote_app_config.dart';
import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/core/services/connectivity_service.dart';
import 'package:general/src/core/network/swallowed.dart';

/// Asks for the server's app settings (`app.settings` place, op `fetch`) and
/// asks again, with a growing wait and a hard cap, until an answer has been
/// applied. A failed request (network, or no token yet) leaves the realtime
/// state unknown; it never turns it off.
abstract final class SettingsFetcher {
  const SettingsFetcher._();

  static Duration firstDelay = const Duration(seconds: 3);
  static const Duration maxDelay = Duration(seconds: 60);
  static const int maxAttempts = 6;

  /// Where the network coming back is heard; a test swaps it.
  @visibleForTesting
  static Stream<bool> Function() connectivity =
      () => ConnectivityService().connectionStream;

  static final ValueNotifier<bool> _exhausted = ValueNotifier<bool>(false);

  /// True when every try has gone unanswered (the server is down while the network is up): a screen
  /// shows a retry button instead of loading forever. Back to false when [request] runs again or an answer comes.
  static ValueListenable<bool> get exhausted => _exhausted;

  static Timer? _timer;
  static int _attempt = 0;
  static StreamSubscription<bool>? _network;

  /// Starts a bounded fetch cycle even when the token cache is not ready yet.
  /// The settings route is authenticated, so _fire sends only after a token
  /// appears; the retry timer still runs meanwhile and eventually exposes the
  /// retry state instead of leaving the chat tab loading forever.
  static void request() {
    _attempt = 0;
    _exhausted.value = false;
    _bindNetwork();
    _fire();
  }

  static void _fire() {
    _timer?.cancel();
    _timer = null;
    // Settings are optional for the first paint. Bound the request and
    // consume every failure so a missing settings table / offline API cannot
    // leave an unhandled async error or hold the UI on a loader.
    // RealtimeLinks.start() is called for an authenticated session. Do not
    // silently suppress this request based on a second, potentially stale
    // synchronous auth-cache read: the Dio interceptor attaches the current
    // bearer token and handles a genuinely missing/expired session (401).
    unawaited(PlaceActions.run('app.settings', {'op': 'fetch'})
        .timeout(const Duration(seconds: 12))
        .then((outcome) {
          if (!outcome.ok) {
            debugPrint('[SettingsFetcher] settings unavailable: ${outcome.error ?? 'no response'}');
          }
        }).catchError((Object error, StackTrace stack) {
          debugPrint('[SettingsFetcher] settings request failed: $error');
        }));
    if (RemoteAppConfig.settingsAnswered) return;
    final last = _attempt >= maxAttempts;
    var wait = firstDelay * (1 << _attempt);
    if (wait > maxDelay) wait = maxDelay;
    if (!last) _attempt++;
    _timer = Timer(wait, () {
      _timer = null;
      if (RemoteAppConfig.settingsAnswered) return;
      if (last) {
        _exhausted.value = true;
        return;
      }
      _fire();
    });
  }

  /// The settings answer has been applied: the retries stop and [exhausted] clears.
  static void answered() {
    _timer?.cancel();
    _timer = null;
    _exhausted.value = false;
  }

  static void _bindNetwork() {
    if (_network != null) return;
    try {
      _network = connectivity().listen((online) {
        if (online && !RemoteAppConfig.settingsAnswered) request();
      });
    } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'SettingsFetcher._bindNetwork'); }
  }

  /// Stops the retries and the network listening (the session ended).
  static void reset() {
    _timer?.cancel();
    _timer = null;
    _network?.cancel();
    _network = null;
    _attempt = 0;
    _exhausted.value = false;
  }
}

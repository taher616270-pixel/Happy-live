import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:general/src/core/app_settings/remote_app_config.dart';
import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/core/services/auth_service.dart';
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

  /// Signed out: nothing is asked (the route needs the token). Fires the request now (a new start: the attempts count from zero) and
  /// arms the retries.
  static void request() {
    if (!AuthService().isAuthenticated) return;
    _attempt = 0;
    _exhausted.value = false;
    _bindNetwork();
    _fire();
  }

  static void _fire() {
    _timer?.cancel();
    _timer = null;
    PlaceActions.fire('app.settings', {'op': 'fetch'});
    if (RemoteAppConfig.settingsAnswered) return;
    final last = _attempt >= maxAttempts;
    var wait = firstDelay * (1 << _attempt);
    if (wait > maxDelay) wait = maxDelay;
    if (!last) _attempt++;
    _timer = Timer(wait, () {
      _timer = null;
      if (RemoteAppConfig.settingsAnswered || !AuthService().isAuthenticated) return;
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

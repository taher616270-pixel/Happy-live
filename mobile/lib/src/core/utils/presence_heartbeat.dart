import 'dart:async';

import 'package:general/src/core/index.dart';

/// One app-wide presence beat: while the app is in the foreground it tells the
/// server "still here" so an idle open app is not shown as last seen minutes ago.
/// The server answers with `data.interval` (seconds) which becomes the next
/// delay; [defaultInterval] is used until it answers. Stops in the background
/// (the departure itself is reported by OfflineReporter). Fire and forget.
abstract final class PresenceHeartbeat {
  static const Duration defaultInterval = Duration(seconds: 60);
  static const int _maxIntervalSeconds = 3600;

  static Timer? _timer;
  static Duration _interval = defaultInterval;
  static bool _inFlight = false;
  static bool _running = false;
  static Future<int?> Function() _send = _post;
  static bool Function() _hasToken = () => Methods.getUserToken().isNotEmpty;

  static bool get isRunning => _running;

  static void onLifecycle(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) {
      _start();
    } else if (state == AppLifecycleState.paused ||
        state == AppLifecycleState.detached) {
      _stop();
    }
  }

  static void _start() {
    _running = true;
    _timer?.cancel();
    _timer = null;
    unawaited(_beat());
  }

  static void _stop() {
    _running = false;
    _timer?.cancel();
    _timer = null;
  }

  static Future<void> _beat() async {
    if (_inFlight) return;
    _inFlight = true;
    try {
      if (_hasToken()) {
        final seconds = await _send();
        if (seconds != null && seconds > 0 && seconds <= _maxIntervalSeconds) {
          _interval = Duration(seconds: seconds);
        }
      }
    } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'PresenceHeartbeat._beat'); } finally {
      _inFlight = false;
    }
    _arm();
  }

  static void _arm() {
    if (!_running) return;
    _timer?.cancel();
    _timer = Timer(_interval, () => unawaited(_beat()));
  }

  static Future<int?> _post() async {
    final answer = await ApiClient().post(EndPoints.presencePing);
    final res = answer.getOrElse(() => throw StateError('presence ping failed'));
    final body = res.data;
    final data = body is Map ? body['data'] : null;
    final v = data is Map ? data['interval'] : null;
    return v is num ? v.toInt() : null;
  }

  @visibleForTesting
  static void configureForTest({
    required Future<int?> Function() send,
    required bool Function() hasToken,
  }) {
    _send = send;
    _hasToken = hasToken;
  }

  @visibleForTesting
  static void resetForTest() {
    _timer?.cancel();
    _timer = null;
    _interval = defaultInterval;
    _inFlight = false;
    _running = false;
    _send = _post;
    _hasToken = () => Methods.getUserToken().isNotEmpty;
  }
}

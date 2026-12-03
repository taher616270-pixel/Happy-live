import 'dart:async';

import 'package:general/src/core/index.dart';

/// Tells the server the user left the app. Called once per departure: a move
/// from paused to detached with no resume between them is the same departure.
/// Any later request brings the user back online by itself, so there is no
/// "online" call. Fire and forget: a failure (no network, dead token) is
/// swallowed and never delays locking or leaving the app.
abstract final class OfflineReporter {
  static bool _reported = false;

  static void onLifecycle(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) {
      _reported = false;
      return;
    }
    if (state != AppLifecycleState.paused &&
        state != AppLifecycleState.detached) {
      return;
    }
    if (_reported || Methods.getUserToken().isEmpty) return;
    _reported = true;
    unawaited(_send());
  }

  static Future<void> _send() async {
    await ApiClient().post(EndPoints.offline);
  }
}

import 'dart:async';
import 'package:general/src/core/network/swallowed.dart';

/// Decides when the device's FCM token goes to the backend and
/// keeps the last token that was actually accepted, so the same token is not
/// re-posted on every call. Pure: all side effects are injected.
class FcmTokenSync {
  FcmTokenSync({
    required this.isAuthenticated,
    required this.send,
    required this.onError,
  });

  final bool Function() isAuthenticated;
  final Future<void> Function(String token) send;
  final void Function(Object error, StackTrace stack, String reason) onError;

  String? _lastSent;
  Future<void> _tail = Future<void>.value();

  bool shouldSend(String? token) =>
      token != null && token.isNotEmpty && token != _lastSent;

  /// A new session (login / switch / logout) must re-register even an
  /// unchanged token: the backend row belongs to the previous user.
  void resetSession() => _lastSent = null;

  /// Sends [token] if signed in and not already sent. Calls are serialised so
  /// a refresh racing a login cannot post twice. Failures are reported and the
  /// token stays unsent so the next trigger retries.
  Future<void> sync(String? token, {required String source}) {
    final run = _tail.then((_) async {
      if (!shouldSend(token) || !isAuthenticated()) return;
      try {
        await send(token!);
        _lastSent = token;
      } catch (e, stack) {
        onError(e, stack, 'fcm token register failed ($source)');
      }
    });
    _tail = run.catchError((swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'FcmTokenSync.sync'); });
    return run;
  }

  /// Fetches the current token with [getToken] then [sync]s it.
  Future<void> syncCurrent(
    Future<String?> Function() getToken, {
    required String source,
  }) async {
    String? token;
    try {
      token = await getToken();
    } catch (e, stack) {
      onError(e, stack, 'fcm getToken failed ($source)');
      return;
    }
    await sync(token, source: source);
  }
}

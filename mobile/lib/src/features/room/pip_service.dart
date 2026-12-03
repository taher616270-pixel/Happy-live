import 'package:flutter/services.dart';
import 'package:general/src/core/base/app_window.dart';

/// Tells Android whether leaving the app right now should shrink the current
/// screen into a floating window.
///
/// The native side owns the actual transition (`onUserLeaveHint` →
/// `enterPictureInPictureMode`); it only needs to know whether this screen is
/// one that should float. Audio rooms and live broadcasts say yes on entry and
/// no on exit, so pressing Home anywhere else in the app behaves normally.
class PipService {
  PipService._();

  static const MethodChannel _channel = MethodChannel('pip_state_channel');

  static Future<void> setEligible(bool eligible) async {
    try {
      await _channel.invokeMethod<void>('setPipEligible', {'eligible': eligible});
    } on PlatformException {
      // iOS has no equivalent entry point and old Androids have no PiP at all.
      // Losing the floating window must never break entering or leaving a room.
    } on MissingPluginException {
      // Same, for a platform that never registered the channel.
    }
  }

  static bool _listening = false;

  /// Receives the OS transition from the native side and publishes it as the app's
  /// floating-window flag; the room (and whoever follows the flag) reacts to that.
  static void listen() {
    if (_listening) return;
    _listening = true;
    _channel.setMethodCallHandler((call) async {
      if (call.method == 'enteredPiP') {
        AppWindow.floating.value = true;
      } else if (call.method == 'exitedPiP') {
        AppWindow.floating.value = false;
      }
    });
  }
}

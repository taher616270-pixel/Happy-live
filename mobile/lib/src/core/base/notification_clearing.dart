import 'package:general/src/core/network/swallowed.dart';

/// Takes the notifications of one conversation (or any group a push names with `tag`) out of the phone's
/// notification shade. The notification service provides the canceller; a feature that opens a screen calls
/// [cancelByTag] with the tag its pushes carry. It names no feature, and with no service (a test, a build without
/// push) it does nothing.
abstract final class NotificationClearing {
  static Future<void> Function(String tag)? _canceller;

  static void provide(Future<void> Function(String tag) canceller) => _canceller = canceller;

  static void clear() => _canceller = null;

  /// Never throws: clearing the shade must not break the screen that asked for it.
  static Future<void> cancelByTag(String tag) async {
    final canceller = _canceller;
    final clean = tag.trim();
    if (canceller == null || clean.isEmpty) return;
    try {
      await canceller(clean);
    } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'NotificationClearing.cancelByTag'); }
  }
}

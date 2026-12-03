import 'package:flutter/widgets.dart';

/// Something the signed-in user can be inside of (a screen with a live connection) that the
/// app must leave before it signs out, closes, or applies a ban. The feature registers one entry; the base asks
/// the registry and knows none of the features.
class ActiveSession {
  const ActiveSession({
    required this.id,
    required this.isActive,
    required this.leave,
    this.currentId,
  });

  final String id;

  /// True while the user is inside it.
  final bool Function() isActive;

  /// Leaves it; [then] runs when the exit is done.
  final Future<void> Function(BuildContext context, VoidCallback? then) leave;

  /// The id of the thing the user is inside of, null when none.
  final String? Function()? currentId;
}

abstract final class ActiveSessions {
  static final List<ActiveSession> _all = [];

  static void register(ActiveSession session) {
    _all.removeWhere((s) => s.id == session.id);
    _all.add(session);
  }

  static void clear() => _all.clear();

  static bool get any => _all.any((s) => s.isActive());

  /// The id of what the user is inside of, null when none.
  static String? get currentId {
    for (final s in _all) {
      if (s.isActive()) return s.currentId?.call();
    }
    return null;
  }

  /// Leaves every active session. Returns false when there was none (nothing ran, [then] was not called).
  static Future<bool> leave(BuildContext context, {VoidCallback? then}) async {
    final active = _all.where((s) => s.isActive()).toList();
    if (active.isEmpty) return false;
    for (final s in active) {
      await s.leave(context, then);
    }
    return true;
  }

}

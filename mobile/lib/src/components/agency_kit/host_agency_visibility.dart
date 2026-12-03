import 'package:flutter/foundation.dart';

/// Whether the host-agency doors (the profile entry, the theme menus, the
/// relation tab) are shown. The panel decides it, the agency feature reads the
/// answer and feeds it here, and the screens only read it: they never know who
/// feeds it. With no agency feature nobody feeds it, so it stays false and the
/// doors stay shut, which is what a build without agencies should show.
abstract final class HostAgencyVisibility {
  const HostAgencyVisibility._();

  static final ValueNotifier<bool> _visible = ValueNotifier<bool>(false);

  static bool get visible => _visible.value;

  /// For screens that must redraw when the panel flips it mid-session.
  static ValueListenable<bool> get listenable => _visible;

  static void set(bool value) => _visible.value = value;

  static void clear() => _visible.value = false;
}

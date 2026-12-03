import 'package:flutter/foundation.dart';

/// Whether the OS has shrunk the app into a small floating window. The base only
/// holds the flag: whoever receives that transition from the platform (a feature
/// with a playing surface) sets it, and anything that must stay out of a small
/// window (the overlay strips, a banner) or follow it (a player) reads it.
class AppWindow {
  const AppWindow._();

  static final ValueNotifier<bool> floating = ValueNotifier<bool>(false);
}

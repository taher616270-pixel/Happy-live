import 'package:flutter/widgets.dart';

/// The app-wide layer around every route (the strip, floating windows). A feature that owns such a layer sets [builder]; without
/// one the app draws the strip alone.
abstract final class AppShellLayer {
  const AppShellLayer._();

  static Widget Function(Widget? child)? builder;
}

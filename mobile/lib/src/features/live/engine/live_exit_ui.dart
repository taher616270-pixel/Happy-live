import 'package:flutter/widgets.dart';

/// The panel a room opens when its viewer leaves ("more rooms", minimize, exit),
/// drawn by whoever knows how a room is left. The audio room registers it; the
/// live stream opens it through here. With none registered (a build without the
/// audio room) opening it does nothing: the live's own exit confirmation stays.
abstract final class LiveExitUi {
  const LiveExitUi._();

  static Future<void> Function(BuildContext context)? _show;

  /// Registering again (a container rebuild runs the modules again) replaces it.
  static void provide(Future<void> Function(BuildContext context) show) =>
      _show = show;

  static void clear() => _show = null;

  static bool get available => _show != null;

  /// Opens the panel over the room. [context] must belong to the ROOM SCREEN: a
  /// minimize runs against it.
  static Future<void> show(BuildContext context) async =>
      _show?.call(context);
}

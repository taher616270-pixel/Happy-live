import 'package:flutter/widgets.dart';

/// "You need VIP level N for this": a screen that gates a switch behind VIP
/// sends the viewer to the VIP page, opened on that level. Whoever owns VIP
/// provides the opener; a build without it does nothing when called.
abstract final class VipUpsell {
  const VipUpsell._();

  static void Function(BuildContext context, int? level)? _opener;

  static bool get available => _opener != null;

  /// Providing again replaces it (a container rebuild runs the modules again).
  static void provide(void Function(BuildContext context, int? level) opener) =>
      _opener = opener;

  static void clear() => _opener = null;

  /// [level] is the VIP level the gated switch needs (null: not known).
  static void open(BuildContext context, {int? level}) =>
      _opener?.call(context, level);
}

import 'package:general/src/core/index.dart';

/// Colours of the looks of the "me" page: no colour of its own, only the panel's roles.
abstract final class MeColors {
  /// The coin balance banner: the `gold` and `gold_deep` roles.
  static List<Color> get coinGradient => [AppRole.gold, AppRole.goldDeep];

  /// The VIP chip: the `amber` and `amber_deep` roles.
  static List<Color> get vipGoldGradient => [AppRole.amber, AppRole.amberDeep];

  /// The wealth chip: the `orange` and `orange_deep` roles.
  static List<Color> get wealthGradient => [AppRole.orange, AppRole.orangeDeep];

  /// The accent ramp the chips look paints its CTAs with: flat on the `primary` role (the accent is the panel's).
  static List<Color> ctaRamp() => [AppRole.accent, AppRole.accent];
}

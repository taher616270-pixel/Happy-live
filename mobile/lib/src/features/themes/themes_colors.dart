import 'package:general/src/core/index.dart';

/// Colours of the themes feature: no colour of its own, only the panel's roles ([ColorManager.role]).
abstract final class ThemesColors {
  /// The accent ramp a themed shell paints its CTAs, chips and tabs with.
  ///
  /// Flat on the `primary` role: the accent is the panel's, a shell never paints one of its own, and two stops
  /// invented around it would be a third colour nobody picked.
  static List<Color> ctaRamp() => [ColorManager.primary, ColorManager.primary];
}

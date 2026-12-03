import 'package:general/src/core/base/theme_palette.dart';
import 'package:general/src/features/room/home_looks/shared/palette_home_colors.dart';

/// The colours of the Snapy home: the palette of the theme chosen (see [paletteHomeColors]).
ThemeColors snapyColors() => paletteHomeColors();

/// The search capsule on the header picture: the ink of the header at a fraction, so it takes its colour from the picture behind it (owner, 2026-11-27: "transparent a little, taking the
/// colour of the header image"). ONE place: the base's search field over a header will replace these numbers.
abstract final class SnapySearchOnHeader {
  const SnapySearchOnHeader._();

  static const double fill = 0.15;
  static const double border = 0.25;
  static const double text = 0.70;
}

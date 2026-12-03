import 'dart:ui';

import 'package:general/src/core/ui/ink_on_header.dart';
import 'package:general/src/core/ui/theme_header.dart';
import 'package:general/src/features/room/home_looks/mico/mico_palette.dart';

/// The ink on the mico header (owner decision 2026-11-23, measured on the real MICO Live: 8 stills and a screen recording, `mico-kit-1123/SPEC.md` item 2).
///
/// The header itself is the app's one [ThemeHeader] (the file the panel uploaded, else the one the theme brought, else the theme's colours): this folder keeps no
/// colour band of its own any more. What stays here is the ink laid on it: white, clean (no shadow); it holds [minTextSize] and [minIconSize] and a small mark
/// never sits on the header.
abstract final class MicoBand {
  /// A word on the header is at least this big and bold, an icon at least this big (measured at these sizes).
  static const double minTextSize = 18;
  static const double minIconSize = 22;

  /// The header is this tall, in screen widths (185 dp on the 411 dp phone it was measured on): the app header's own height.
  static const double heightInWidths = ThemeHeader.heightOfWidth;

  /// A page with a taller header keeps the file whole to the end of it and fades into the page over this part of the screen width.
  static const double pageFadeInWidths = 0.25;

  /// The ink of the header: the white of the real MICO on its own header (a file or a strip of colours), and on a plain wash the colour that reads 4.5:1 on its top ([inkOnHeader]),
  /// so a light header never gets white on white; its form for a tab that is not selected: that ink at 72%, as the real one draws the word beside the lit tab (measured).
  /// Read it when the page builds, not once: it follows the theme and the light or dark mode of the moment.
  static Color get ink => inkOnHeader(MicoPalette.onBand);
  static Color get fadedInk => ink.withValues(alpha: 0.72);

  /// No shadow under the white words and icons: the real MICO draws them clean on the colour (measured on its screenshots, owner decision 2026-11-24: "the words on the header are like MICO exactly").
  static List<Shadow> get shadows => const [];

  /// The glyph of the camera shown only when its picture cannot load.
  static Color get cameraInk => ink;
}

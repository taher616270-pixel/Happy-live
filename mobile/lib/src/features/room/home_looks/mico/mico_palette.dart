import 'dart:ui';

/// The mico theme's own colours, FIXED: they do not follow the panel (owner decision 2026-11-23: "the mico theme has fixed colours that do not change,
/// because it is several colours together"). This is the one documented exception in the app to "colours come from the panel roles": it covers this folder
/// only, every other theme and every other screen stays on the roles, and `fixed_colors_by_folder_test` counts this file's lines against the room folder.
///
/// The values are the real MICO Live's, sampled from its screenshots (`_ops/design/mico-real-1123`, `mico-kit-1123/SPEC.md`): the band along the top is ONE long
/// strip of seven colours, mirrored at both ends, that the screen shows four segments of and that slides left to right ([band], sky to apricot); the voice rows are
/// a thin wash from pink FAE6FA to sky EEFBFF; the ink on the band is white. White on the real band measures 1.85 to 2.93:1 and the real one draws it clean, with no shadow and no darkened colours (owner decision 2026-11-24: "the words on the header are like MICO exactly"): a deliberate exception, pinned by `mico_band_identities_test`, that stays this theme's.
abstract final class MicoPalette {
  /// The seven points of the strip, in the order the real one runs: sky, violet, magenta, pink, rose, coral, apricot.
  static const List<Color> band = [Color(0xFF7FA7FF), Color(0xFFB97BFC), Color(0xFFDC67E9), Color(0xFFF872B4), Color(0xFFFF6E96), Color(0xFFFF867A), Color(0xFFFFAC6C)];

  /// The ink on the band (white, no shadow).
  static const Color onBand = Color(0xFFFFFFFF);

  /// The mark on a picked country tile, measured on the real MICO Live (its picked country's frame and name): [mark] on a light surface, [markOnDark] on a dark one.
  static const Color mark = Color(0xFF8232FF);
  static const Color markOnDark = Color(0xFFAD79FF);

  /// The mark for a tile drawn on [surface].
  static Color markOn(Color surface) => surface.computeLuminance() < 0.5 ? markOnDark : mark;

  /// The voice row: the thin wash from the cover's side (pink) to the far one (sky), its edge, and the inks on it.
  static const Color rowPink = Color(0xFFFAE6FA);
  static const Color rowSky = Color(0xFFEEFBFF);
  static const Color rowEdge = Color(0x80F0B8E6);
  static const Color rowTitle = Color(0xFF1F1B2E);
  static const Color rowSubtitle = Color(0xFF5F5F70);
}

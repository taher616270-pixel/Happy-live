import 'dart:ui';

/// The colours of the `mico` look of the gift sheet, FIXED: they do not follow the panel (owner decision 2026-11-23: the mico theme has fixed colours that
/// do not change). This is the gift feature's one documented exception to "colours come from the panel roles", like the mico theme's own palette file in the home looks folder:
/// it covers this file only, and the other two looks (classic, modern) stay on the roles. Values are the real MICO Live's, measured from
/// `_ops/design/mico-real-1123/sheets-1123/08` and `09` (SPEC 5.1), except the two inks SPEC 5.2 corrects for contrast.
abstract final class GiftMicoPalette {
  static const Color surface = Color(0xFF100A1F);
  static const Color ink = Color(0xFFFFFFFF);
  static const Color pink = Color(0xFFFF5294);
  static const Color capsule = Color(0xFF282336);
  static const Color tabInactive = Color(0xFF9A98A6);
  static const Color presetInk = Color(0xFF93919A);
  static const List<Color> send = [Color(0xFFFA3082), Color(0xFFF954A8)];
}

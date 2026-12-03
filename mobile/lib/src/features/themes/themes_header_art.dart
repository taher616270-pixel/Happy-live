import 'package:flutter/material.dart' show Color;

import 'package:general/src/core/base/theme_header_arts.dart';
import 'package:general/src/features/themes/palettes/nuo_palette.dart';
import 'package:general/src/features/themes/themes_assets.dart';

/// The header file each theme brings (`themes.palette` = the id), drawn at the top of every page by the base's `ThemeHeader` when the panel uploaded none for the theme.
/// The motion and the colours are inside the file: nothing here draws. Idempotent.
void registerThemeHeaderArt() {
  ThemeHeaderArts.register('mico', ThemeHeaderArt(ThemesAssets.headerFile('mico')));
  // Naddy Star's ornate header (the gold arch, the stars, the crescent, the lantern, the mosque): one opaque picture, 1080 by 486; the page's fade is drawn over it, none inside it
  // The picture is light lavender, so the ink is the palette's own dark purple (as on Naddy Star: dark title and tabs), the tabs that are not lit the same ink at 85% (4.5:1 and over, measured in nuo_header_art_test).
  ThemeHeaderArts.register('nuo', ThemeHeaderArt(ThemesAssets.headerFile('nuo', ext: 'webp'), ink: nuoPalette.light.ink, idle: nuoPalette.light.ink.withValues(alpha: .85)));
}

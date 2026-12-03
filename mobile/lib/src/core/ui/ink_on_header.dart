import 'package:flutter/material.dart';
import 'package:general/src/core/base/theme_palette.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/ui/theme_header.dart';

/// The ink a word or an icon wears on the app header: [wanted] (the ink the theme asks for) unless the header is a plain wash and [wanted] does not read 4.5:1 on its top
/// colour, then the dark or the light ink that does. A header that is a file (the panel's, or the theme's picture) or a strip of colours is the theme's decision, its ink stays
/// as it is (owner 2026-11-24: the words on mico's header are white); the colour [ThemeHeader] draws for a wash is [themeColors] headerTop, or the panel's header colour when no
/// theme is named. One rule for every page that lays ink on the header (the me page and the home, the country page and the audio page of the mico look).
Color inkOnHeader(Color wanted) {
  final brightness = ColorManager.palette.isDark ? Brightness.dark : Brightness.light;
  final colors = themeColors(brightness);
  if (!ThemeHeader.sourceNow(brightness).isGradient || (colors?.headerBand?.length ?? 0) > 1) return wanted;
  final top = colors?.headerTop ?? (BackgroundImgWidget.bandGradient as LinearGradient).colors.first;
  return ColorManager.contrastRatio(wanted, top) >= 4.5 ? wanted : ColorManager.inkOn(top);
}

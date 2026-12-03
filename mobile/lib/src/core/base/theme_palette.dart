import 'package:flutter/foundation.dart';
import 'package:flutter/painting.dart';

import 'package:general/src/core/base/look.dart';

/// The fixed colours of a theme that brings its own (owner decision 2026-11-23: a gift theme made for one client keeps its colours, they are part of its
/// design). The point and these holders are the base's, the values are the themes feature's: it registers one [ThemePalette] per theme under [themesPalettePoint]
/// (look id = the theme's id), and the pages that wear a theme read it with [themeColors], so no feature imports another and each palette is one file.
///
/// `classic` (nothing registered) is the panel's own colours: [themeColors] answers null and the page reads its roles as always. Holders, no colour of their own.
const String themesPalettePoint = 'themes.palette';

/// The colours of one look (light or dark) of a theme.
@immutable
class ThemeColors {
  const ThemeColors({
    required this.page,
    required this.card,
    required this.row,
    required this.ink,
    required this.inkMuted,
    required this.headerTop,
    required this.headerEnd,
    required this.onHeader,
    required this.onHeaderIdle,
    required this.navBar,
    required this.navOn,
    required this.navOff,
    required this.accent,
    required this.onAccent,
    required this.link,
    required this.decor,
    this.headerBand,
    this.headerTitleSize,
    this.headerTitleWeight,
  });

  /// The page, the card laid on it, and a coloured row on either.
  final Color page;
  final Color card;
  final Color row;

  /// The ink on [page], [card] and [row], and its quieter form (held at 4.5:1 on all three by the theme's test).
  final Color ink;
  final Color inkMuted;

  /// The header wash: [headerTop] is held under the tabs (white ink reads on it), then it runs to [headerEnd] and the page. No ink sits on [headerEnd].
  final Color headerTop;
  final Color headerEnd;

  /// The ink of a tab on [headerTop], lit and idle (4.5:1 on it): white for a dark top, a deep brown for a pale one.
  final Color onHeader;
  final Color onHeaderIdle;

  /// The bar of the tabs, the colour of a lit tab and of an idle one (icons: 3:1 on the bar).
  final Color navBar;
  final Color navOn;
  final Color navOff;

  /// The accent (a chip, the lit tab, a button) and the ink on it (4.5:1), and the colour of a link or an icon on [card] (4.5:1).
  final Color accent;
  final Color onAccent;
  final Color link;

  /// A colour for ornament only (a rule, a star, a ring): never ink.
  final Color decor;

  /// The theme's header when it is a strip of colours across the width (mico's band): the bars of the inner pages are painted with it, still, instead of [headerTop] running into [headerEnd]. Null for a theme with a wash.
  final List<Color>? headerBand;

  /// The size and weight of a page title on the theme's header when the real design fixes them (mico: 20, medium); null leaves them to the bar.
  final double? headerTitleSize;
  final FontWeight? headerTitleWeight;
}

/// A theme's two looks.
@immutable
class ThemePalette {
  const ThemePalette({required this.light, required this.dark, this.lightRoles, this.darkRoles});

  final ThemeColors light;
  final ThemeColors dark;

  /// The panel roles the theme fixes, when it gives them one by one (a theme whose designer wrote every role): they are painted over the panel's as they are. A theme with none has them
  /// derived from its [ThemeColors] (`themeRoles`).
  final Map<String, Color>? lightRoles;
  final Map<String, Color>? darkRoles;

  Map<String, Color>? rolesOf(Brightness brightness) => brightness == Brightness.dark ? darkRoles : lightRoles;

  ThemeColors of(Brightness brightness) => brightness == Brightness.dark ? dark : light;
}

/// The colours of the theme chosen now for [brightness], or null (the panel's colours). Read where the widget builds, never in an initState or a static.
ThemeColors? themeColors(Brightness brightness) => Look.of<ThemePalette>(themesPalettePoint)?.of(brightness);

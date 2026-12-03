import 'package:flutter/painting.dart';

import 'package:general/src/core/base/theme_palette.dart';

/// The panel roles a named theme fixes (owner decision 2026-11-24: every theme that has a name keeps its own colours, the panel's colours reach the default theme only). A theme brings
/// one [ThemeColors] per look; these are the roles that give, painted over the panel's palette while the theme is chosen (`PanelColors.of`): the page and its tiers, the card, the
/// ink and its quiet form, the accent and the ink on it, the header, the bar of the tabs, the borders (the ink thinned over the card, held readable). A role the theme has no colour
/// for (danger, success, the golds, the scrim...) stays the panel's, so an alert still reads as an alert in every theme.
Map<String, Color> themeRoles(ThemeColors c) {
  Color ink(double alpha) => Color.alphaBlend(c.ink.withValues(alpha: alpha), c.card);
  return <String, Color>{
    'background': c.page,
    'background_alt': c.row,
    'background_end': c.page,
    'card': c.card,
    'surface_alt': c.row,
    'field': c.row,
    'border': ink(0.14),
    'border_strong': ink(0.55),
    'text': c.ink,
    'text_secondary': c.inkMuted,
    'icon': c.inkMuted,
    'primary': c.accent,
    'primary_edge': c.accent,
    'on_primary': c.onAccent,
    'secondary': c.link,
    'header': c.headerTop,
    'header_band': c.headerTop,
    'on_header': c.onHeader,
    'nav_background': c.navBar,
    'nav_active': c.navOn,
    'nav_inactive': c.navOff,
    'checkbox': c.accent,
    'checkbox_check': c.onAccent,
    'message_read_tick': c.link,
  };
}

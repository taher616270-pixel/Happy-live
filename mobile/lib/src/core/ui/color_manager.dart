import 'dart:math' as math;

import 'package:general/src/core/index.dart';

class ColorManager {
  const ColorManager._();

  /// Colours the features still name; the base never reads them (see [LegacyColors]).
  static const Color scaffoldBackgroundColor = LegacyColors.scaffoldBackgroundColor;
  static const Color green = LegacyColors.green;
  static const Color lightBlack = LegacyColors.lightBlack;
  static const Color yellow = LegacyColors.yellow;
  static const Color lightYellow = LegacyColors.lightYellow;
  static const Color gray = LegacyColors.gray;
  static const Color whiteGrey = LegacyColors.whiteGrey;
  static const Color white = LegacyColors.white;
  static const Color black = LegacyColors.black;
  static const Color plumTop = LegacyColors.plumTop;

  /// The welcome screen is always the dark look: its page runs `background` to `background_end` of the dark roles
  /// under three soft circles, `glow_1`..`glow_3`.
  static Color get welcomeInk => PanelColors.of(Brightness.dark).background;
  static Color get welcomeDeep => PanelColors.of(Brightness.dark).backgroundEnd;
  static List<Color> get welcomeGlow {
    final dark = PanelColors.of(Brightness.dark);
    return [dark.glow1, dark.glow2, dark.glow3];
  }

  static const Color grey = LegacyColors.grey;
  static const Color redAccount = LegacyColors.redAccount;
  static const Color warningInkLight = LegacyColors.warningInkLight;
  static const Color blue = LegacyColors.blue;
  static const Color lightGray = LegacyColors.lightGray;
  static const Color appBarTitlegrey = LegacyColors.appBarTitlegrey;
  static const Color grey2 = LegacyColors.grey2;
  static const Color pink = LegacyColors.pink;
  static const Color sandYellow = LegacyColors.sandYellow;
  static const Color redIndicator = LegacyColors.redIndicator;
  static const Color redIcons = LegacyColors.redIcons;
  static const Color gold = LegacyColors.gold;
  static const Color orange = LegacyColors.orange;
  static const Color lightGray1 = LegacyColors.lightGray1;
  static const Color hanPurple = LegacyColors.hanPurple;
  static const Color blue2 = LegacyColors.blue2;
  static const Color grayMouce4 = LegacyColors.grayMouce4;
  static const Color greyColor = LegacyColors.greyColor;
  static const Color amberAccent = LegacyColors.amberAccent;
  static const Color inactiveColor = LegacyColors.inactiveColor;
  static Color whiteColor = LegacyColors.whiteColor;
  static Color blackColor = LegacyColors.blackColor;
  static Color greyTextColor = LegacyColors.greyTextColor;
  static const Color red = LegacyColors.red;
  static const Color onDark = LegacyColors.onDark;
  static const Color transparent = Colors.transparent;

  /// The panel's roles for the look in force (light or dark).
  static PanelPalette get role => PanelColors.of(AppThemeMode.brightness);

  static Color get scaffoldBg {
    // [hasBodyThemeDesign] (NOT the raw flag): a stale flat-color body theme
    // must not blank the palette identity — only real image/gradient designs.
    if (hasBodyThemeDesign) return transparent;
    return role.background;
  }

  /// Opaque page-tier fill for modal sheets and overlays laid over a page.
  ///
  /// [scaffoldBg] cannot be used there: it goes transparent while the panel
  /// paints the page, and a modal painted with it shows the page underneath
  /// straight through its content. Under a body-theme design it follows the
  /// dark-mode flag like the inks do.
  static Color get sheetBg => _inks.background;

  /// The wide header band (the 220dp ramp behind a profile): the `header_band` role.
  static Color get headerBg => role.headerBand;

  static Color get scaffoldBgAlt {
    if (hasBodyThemeDesign) return transparent;
    return role.backgroundAlt;
  }

  /// The look the body-theme override follows: the panel's dark-mode flag, not the app's look.
  static PanelPalette get _inks => hasBodyThemeDesign
      ? PanelColors.of(isDarkModeFlag ? Brightness.dark : Brightness.light)
      : role;

  static AppPalette get palette => AppPalette.resolve(mode: AppThemeMode.brightness);

  /// Border of a control that has to read against its page.
  static Color get borderStrongColor => role.borderStrong;

  static Color get primary => palette.primary;
  static Color get background => palette.background;
  static Color get bottomNavColor => palette.navBg;
  static Color get bottomNavActiveColor => palette.navActive;
  /// An inactive tab reads at 4.5:1 on its bar: in the light look a panel grey that does not gives way to the secondary text colour
  /// (about 7:1 on white), the colour of text that already has to read there.
  static Color get bottomNavInactiveColor {
    final p = palette;
    if (p.isDark || contrastRatio(p.navInactive, p.navBg) >= 4.5) return p.navInactive;
    return fillForInk(role.textSecondary, p.navBg);
  }

  /// Ordered bottom-nav icon URLs from the admin panel, one per tab
  /// (for example Home, Explore, Profile). Each entry holds an
  /// active (selected) and inactive (unselected) URL. Empty list when the panel
  /// shipped no icons — the nav bar then falls back to the bundled generic set.
  /// Populated from the colors response and the Hive cache on cold start.
  static List<NavIconUrls> navIcons = const [];

  /// The panel URLs for a given nav tab index, or null when the panel shipped no
  /// icon for that tab (caller falls back to the bundled generic asset). A URL
  /// being '' (state unset) is treated as absent for that state.
  static NavIconUrls? navIconAt(int tabIndex) {
    if (tabIndex < 0 || tabIndex >= navIcons.length) return null;
    final icon = navIcons[tabIndex];
    if (icon.active.isEmpty && icon.inactive.isEmpty) return null;
    return icon;
  }

  /// Background descriptor for the bottom-nav region: the panel's, else the `nav_background` role painted flat in the
  /// light look. The dark bar keeps its own fallback (`nav_background` into the page).
  static RegionBackgroundData? get navRegion =>
      palette.isDark ? null : _flatRegion(role.navBackground);

  /// True in the light look: the band is the flat `header_band` role. The dark look keeps the night ramp
  /// (`backdrop_top` -> `backdrop_bottom` -> page) for every identity.
  static bool get barColorsAreExplicit => !palette.isDark;

  /// A chosen bar colour, expressed as a one-colour region.
  ///
  /// Both bars used to be painted by a helper that ramps the colour toward the
  /// PAGE — `[bar, lighten .3, lighten .6, page]`. That was decoration invented
  /// for palettes with no bar colour of their own, and lightening a light
  /// colour by 60% is very nearly white: a single chosen bar colour became a
  /// fade into white. Routing
  /// a chosen colour through the region path paints it flat, and puts it on the
  /// same seam as the gradients and images the panel can now set.
  static RegionBackgroundData? _flatRegion(Color? color) {
    if (color == null) return null;
    final hex = color.toARGB32().toRadixString(16).padLeft(8, '0').substring(2);
    return RegionBackgroundData(
      type: 'color',
      colors: ['#${hex.toUpperCase()}'],
    );
  }

  /// Black or white over [surface], whichever is actually readable on it.
  ///
  /// Every "text over an accent" in the app used to be a literal white, which
  /// is right for a dark accent and unreadable on a light one — and a buyer can
  /// now pick either. Compares both real contrast ratios instead of guessing
  /// from a brightness threshold, which is the comparison that has a provable
  /// floor of 4.58:1 whatever colour it is handed.
  static Color inkOn(Color surface) {
    final l = surface.computeLuminance();
    final onWhite = 1.05 / (l + 0.05);
    final onBlack = (l + 0.05) / 0.05;
    return onBlack >= onWhite ? ColorMath.black : ColorMath.white;
  }

  /// WCAG 2.x contrast ratio between two opaque colours (1.0 – 21.0).
  static double contrastRatio(Color a, Color b) {
    final la = a.computeLuminance();
    final lb = b.computeLuminance();
    final hi = la > lb ? la : lb;
    final lo = la > lb ? lb : la;
    return (hi + 0.05) / (lo + 0.05);
  }

  /// How far apart two opaque colours look: the CIE76 colour difference (ΔE) in CIELAB. 0 is the same colour, about 2 is the least a person
  /// can tell apart, 100 is black against white. The contrast ratio only sees luminance, so a yellow and a grey of the same lightness are
  /// 1.08:1 and 68 apart; this is the measure for "does it look different".
  static double colorDistance(Color a, Color b) {
    final (l1, a1, b1) = _lab(a);
    final (l2, a2, b2) = _lab(b);
    return math.sqrt(math.pow(l1 - l2, 2) + math.pow(a1 - a2, 2) + math.pow(b1 - b2, 2));
  }

  static (double, double, double) _lab(Color c) {
    double linear(double v) => v <= 0.04045 ? v / 12.92 : math.pow((v + 0.055) / 1.055, 2.4).toDouble();
    double f(double t) => t > 0.008856 ? math.pow(t, 1 / 3).toDouble() : 7.787 * t + 16 / 116;
    final r = linear(c.r), g = linear(c.g), b = linear(c.b);
    final fx = f((0.4124564 * r + 0.3575761 * g + 0.1804375 * b) / 0.95047);
    final fy = f(0.2126729 * r + 0.7151522 * g + 0.0721750 * b);
    final fz = f((0.0193339 * r + 0.1191920 * g + 0.9503041 * b) / 1.08883);
    return (116 * fy - 16, 500 * (fx - fy), 200 * (fy - fz));
  }

  /// The ring of a control that has focus. [edge] itself when it reads on every one of [over] at [minRatio] (3:1, the least WCAG 1.4.11
  /// asks of the edge of a control) and looks different from [apartFrom], the idle edge of the same control, by at least [minApart] (ΔE),
  /// so that focus shows. Otherwise the same hue and saturation with the lightness moved away from the surfaces, half a point at a time,
  /// until it does: deeper over light surfaces, lighter over dark ones. A pale colour of the buyer (a yellow, a pastel, a white) keeps its
  /// hue as far as the scale allows and gets a ring that can be seen; where nothing does it stops at pure black or white.
  static Color ringOver(
    Color edge, {
    required List<Color> over,
    required Color apartFrom,
    double minRatio = 3,
    double minApart = 20,
  }) {
    bool shows(Color c) =>
        over.every((s) => contrastRatio(c, s) >= minRatio) && colorDistance(c, apartFrom) >= minApart;
    if (over.isEmpty || shows(edge)) return edge;
    double floor(Color ink) => over.map((s) => contrastRatio(ink, s)).reduce(math.min);
    final deeper = floor(ColorMath.black) >= floor(ColorMath.white);
    final hsl = HSLColor.fromColor(edge);
    var candidate = edge;
    for (var step = 1; step <= 200; step++) {
      final lightness = (hsl.lightness + (deeper ? -1 : 1) * 0.005 * step).clamp(0.0, 1.0);
      candidate = hsl.withLightness(lightness).toColor();
      if (shows(candidate) || lightness == 0 || lightness == 1) break;
    }
    return candidate;
  }

  /// [ink] mixed toward [tint] by [share]; when that does not read on every one of [over] at [minRatio], less of the tint, in steps of
  /// 5%, until it does (the ink itself at the end). The tint stays in the colour as far as the surfaces allow.
  static Color tintedInk(Color ink, Color tint, {required double share, required List<Color> over, double minRatio = 4.5}) {
    for (var s = share; s > 0.001; s -= 0.05) {
      final mixed = Color.lerp(ink, tint, s)!;
      if (over.every((o) => contrastRatio(mixed, o) >= minRatio)) return mixed;
    }
    return ink;
  }

  /// [ink] where it reads [minRatio] on its OWN wash laid over every one of [over]: a label whose fill is the ink itself at [wash] (a mini label, a
  /// chip). The wash is a part of the ink, so it is the lighter of the two that has to give: [ink] as it is when it reads, else mixed toward [toward]
  /// (the text ink), 5% more at a time, until it does ([toward] itself at the end).
  static Color inkOnOwnWash(Color ink, Color toward, {required List<Color> over, double wash = 0.16, double minRatio = 4.5}) {
    bool reads(Color c) => over.every((s) => contrastRatio(c, Color.alphaBlend(c.withValues(alpha: wash), s)) >= minRatio);
    if (over.isEmpty || reads(ink)) return ink;
    for (var share = 0.05; share < 1; share += 0.05) {
      final mixed = Color.lerp(ink, toward, share)!;
      if (reads(mixed)) return mixed;
    }
    return toward;
  }

  /// [ink] at [alpha], the quiet strength of a tab that is not selected, or at the least stronger alpha (5% at a time, the ink itself at the end)
  /// that reads [minRatio] on every surface of [over] the ink can be laid on. An ink is only ever laid on a surface it reads on at full strength,
  /// so those are the surfaces of [over] it reads [minRatio] on: the white of a purple header is one for the purple and not for a white page, and
  /// a fixed 60% of it is 3.48:1 on that purple. With none of [over] under it (an ink made for a dark photo, a pale ink on a light page) there is
  /// no surface to read on and the alpha is [alpha] as it is.
  static Color fadedInk(Color ink, {required List<Color> over, double alpha = 0.6, double minRatio = 4.5}) {
    final under = [for (final s in over) if (contrastRatio(ink, s) >= minRatio) s];
    if (under.isEmpty) return ink.withValues(alpha: alpha);
    for (var percent = (alpha * 100).round(); percent < 100; percent += 5) {
      final faded = ink.withValues(alpha: percent / 100);
      if (under.every((s) => contrastRatio(Color.alphaBlend(faded, s), s) >= minRatio)) return faded;
    }
    return ink;
  }

  /// [preferred] when it clears [minRatio] on EVERY one of [surfaces];
  /// otherwise the most readable replacement across all of them.
  ///
  /// The panel's text colour is a free choice, and a free choice can be white
  /// ink on white pages (a panel once shipped this and every light screen went blank). The
  /// buyer's colour is kept whenever it is readable, so a deliberate brand ink
  /// still shows; it is only overruled when it would hide the text.
  ///
  /// Replacement order: black or white when one of them clears every surface
  /// (the better of the two); otherwise the grey with the best worst-case
  /// contrast — a dark page carrying white cards has no black/white answer,
  /// but a mid grey reads on both.
  static Color readableInk(
    Color preferred,
    List<Color> surfaces, {
    double minRatio = 4.5,
  }) {
    if (surfaces.isEmpty) return preferred;
    double floor(Color ink) => surfaces
        .map((s) => contrastRatio(ink, s))
        .reduce((a, b) => a < b ? a : b);
    if (floor(preferred) >= minRatio) return preferred;
    final fb = floor(ColorMath.black), fw = floor(ColorMath.white);
    final bw = fb >= fw ? ColorMath.black : ColorMath.white;
    if ((fb >= fw ? fb : fw) >= minRatio) return bw;
    var best = bw;
    var bestFloor = fb >= fw ? fb : fw;
    for (var v = 1; v < 255; v++) {
      final grey = Color.from(alpha: 1, red: v / 255, green: v / 255, blue: v / 255);
      final f = floor(grey);
      if (f > bestFloor) {
        best = grey;
        bestFloor = f;
      }
    }
    return best;
  }

  /// [fill] itself when [ink] reads on it at [minRatio] (WCAG 2.x); otherwise the same hue and saturation with the lightness moved
  /// away from the ink, half a point at a time, until it does: deeper under a light ink, lighter under a dark one. The fill stays
  /// the colour of the panel, a little deeper; the ink is not changed. Where nothing reads (the ink is as light as the fill at the
  /// end of the scale) it stops at pure black or white.
  static Color fillForInk(Color fill, Color ink, {double minRatio = 4.5}) {
    if (contrastRatio(fill, ink) >= minRatio) return fill;
    final hsl = HSLColor.fromColor(fill);
    final deeper = ink.computeLuminance() > fill.computeLuminance();
    var candidate = fill;
    for (var step = 1; step <= 200; step++) {
      final lightness = (hsl.lightness + (deeper ? -1 : 1) * 0.005 * step).clamp(0.0, 1.0);
      candidate = hsl.withLightness(lightness).toColor();
      if (contrastRatio(candidate, ink) >= minRatio || lightness == 0 || lightness == 1) break;
    }
    return candidate;
  }

  /// The app body's background as a [LinearGradient]: `background` down to `background_end`.
  static LinearGradient get bodyBackgroundGradient {
    final r = role;
    return LinearGradient(
      begin: Alignment.topCenter,
      end: Alignment.bottomCenter,
      colors: [r.background, r.backgroundEnd],
    );
  }

  // ─── Gradient direction → alignment (panel/back enum, single source) ───────
  // The panel/back enum is: vertical | horizontal | diagonal_down | diagonal_up
  // | radial. This is THE one place the enum maps to Flutter alignments so the
  // region painter, the body gradient and every per-color token getter all draw
  // along the exact axis that was saved.

  /// The (begin, end) alignment pair for a saved [direction], with [reverse]
  /// swapping the two ends. Unknown directions (and `radial`, which has no
  /// begin/end notion) default to the vertical top->bottom axis — callers that
  /// can render a true radial use [buildRegionGradient] instead.
  static (Alignment begin, Alignment end) gradientAlignment(
    String direction,
    bool reverse,
  ) {
    final Alignment begin;
    final Alignment end;
    switch (direction) {
      case 'horizontal':
        begin = Alignment.centerLeft;
        end = Alignment.centerRight;
        break;
      case 'diagonal_down':
        begin = Alignment.topLeft;
        end = Alignment.bottomRight;
        break;
      case 'diagonal_up':
        begin = Alignment.bottomLeft;
        end = Alignment.topRight;
        break;
      case 'vertical':
      case 'radial':
      default:
        begin = Alignment.topCenter;
        end = Alignment.bottomCenter;
        break;
    }
    return reverse ? (end, begin) : (begin, end);
  }

  /// Build the panel gradient for [colors] along [direction]. Returns a
  /// [RadialGradient] for `radial` (where [reverse] reverses the color order,
  /// since a radial has no begin/end to swap) and a [LinearGradient] otherwise.
  /// Callers pass already-parsed [Color]s (>= 1); a single color is duplicated so
  /// the gradient is always valid.
  /// Build the panel gradient for [colors] along [direction]. Returns a
  /// [RadialGradient] for `radial` (where [reverse] reverses the color order,
  /// since a radial has no begin/end to swap) and a [LinearGradient] otherwise.
  /// Callers pass already-parsed [Color]s (>= 1); a single color is duplicated
  /// so the gradient is always valid.
  static Gradient buildRegionGradient(
    List<Color> colors,
    String direction,
    bool reverse,
  ) {
    final stops = colors.length == 1 ? [colors.first, colors.first] : colors;
    if (direction == 'radial') {
      return RadialGradient(
        colors: reverse ? stops.reversed.toList(growable: false) : stops,
      );
    }
    final (begin, end) = gradientAlignment(direction, reverse);
    return LinearGradient(begin: begin, end: end, colors: stops);
  }

  /// A [BoxDecoration] for an ELEVATED card: the flat [surfaceCardColor]
  /// (a shape that is not a rectangle ignores [borderRadius]).
  static BoxDecoration cardDecoration({
    BorderRadiusGeometry? borderRadius,
    BoxBorder? border,
    List<BoxShadow>? boxShadow,
    BoxShape shape = BoxShape.rectangle,
  }) {
    return BoxDecoration(
      color: surfaceCardColor,
      borderRadius: shape == BoxShape.rectangle ? borderRadius : null,
      border: border,
      boxShadow: boxShadow,
      shape: shape,
    );
  }

  /// Restore the panel nav-icon URLs from the Hive cache (list of
  /// "active|inactive" strings) so the bar shows the custom icons on cold start
  /// before the colors response returns. No-op when nothing was cached.
  static void restoreCachedNavIcons() {
    final cached = HiveManager()
        .getData<List>(KeysManager.USER_BOX, KeysManager.NAV_ICON_URLS_KEY);
    if (cached == null) return;
    navIcons = cached.map<NavIconUrls>((e) {
      final parts = '$e'.split('|');
      return NavIconUrls(
        active: parts.isNotEmpty ? parts[0] : '',
        inactive: parts.length > 1 ? parts[1] : '',
      );
    }).toList(growable: false);
  }

  /// Header/top-bar ink (tab indicators, header labels): the `on_header` role.
  static Color get headerColor => hasBodyThemeDesign
      ? _bodyInk
      : role.onHeader;

  /// The ink over a panel body design: plain white on a dark page, plain black on a light one.
  static Color get _bodyInk => isDarkModeFlag ? ColorMath.white : ColorMath.black;

  /// Ink for content that sits ON the top-bar band. A chosen region decides by its stops; otherwise the contrast ink
  /// over the band colour.
  static Color inkOverHeaderBand(Color own) {
    if (barColorsAreExplicit) return inkOn(headerBg);
    return own;
  }

  /// Text ON primary-coloured buttons: the `on_primary` role.
  static Color get buttonTextColor => role.onPrimary;

  /// Tint for monochrome ICONS: the `icon` role.
  static Color get iconColor =>
      hasBodyThemeDesign ? _bodyInk : role.icon;

  /// Surface of ELEVATED cards: the `card` role. A tier distinct from [background].
  static Color get surfaceCardColor => hasBodyThemeDesign ? _inks.card : role.card;

  /// The panel's dark-mode flag (`is_dark_mode_enabled`), read by the body-theme override.
  static bool get isDarkModeFlag =>
      HiveManager().getData<bool>(
        KeysManager.USER_BOX,
        KeysManager.IS_DARK_MODE_ENABLED_KEY,
      ) ??
      false;

  /// Raw panel flag (is_body_theme_enabled).
  static bool get isEnabled =>
      HiveManager().getData<bool>(
        KeysManager.USER_BOX,
        KeysManager.IS_BODY_THEME_ENABLED_KEY,
      ) ??
      false;

  /// TRUE only when the panel body theme should actually paint the pages: the flag is on AND the cached background is
  /// a real DESIGN (image/gradient). While TRUE the page background is panel-driven ([scaffoldBg] goes transparent), so the
  /// ink/surface getters follow the panel's is_dark_mode_enabled flag.
  static bool get hasBodyThemeDesign {
    if (!isEnabled) return false;
    final type = HiveManager().getData<String>(
          KeysManager.USER_BOX,
          KeysManager.BODY_THEME_TYPE_KEY,
        ) ??
        '';
    return type == 'image' || type == 'gradient';
  }

  /// Fill for text fields / search boxes: the `field` role.
  static Color get fieldFill =>
      hasBodyThemeDesign ? (isDarkModeFlag ? _inks.field : _inks.field.withValues(alpha: 0.7)) : role.field;

  /// A recessed surface (disabled field, empty-state disc): the page colour with 6% of the ink over it.
  static Color get surfaceSunken =>
      Color.alphaBlend(role.text.withValues(alpha: 0.06), role.background);

  /// Hairline border on cards & rows: the `border` role.
  static Color get cardBorderColor => hasBodyThemeDesign ? _inks.border : role.border;

  /// Secondary/subtitle text colour: the `text_secondary` role.
  static Color get secondaryText =>
      hasBodyThemeDesign ? _inks.textSecondary : role.textSecondary;

  /// Primary text colour: the `text` role.
  static Color get textPrimary => hasBodyThemeDesign ? _bodyInk : role.text;

  /// Dim behind a modal dialog: the `scrim` role.
  static Color get dialogScrim => role.scrim;
}

/// Black and white, the two ends of every contrast calculation. They are the maths of [ColorManager.inkOn], not a
/// brand colour: nothing is painted with them but a shadow or an ink chosen by contrast.
abstract final class ColorMath {
  static const Color black = Color.from(alpha: 1, red: 0, green: 0, blue: 0);
  static const Color white = Color.from(alpha: 1, red: 1, green: 1, blue: 1);

  /// The scrim a control or a chip carries over a photo or a video: black at 45% / 55%, with a white 16% edge. The same in both looks (AppRole.coverScrim).
  static const Color coverScrim = Color.from(alpha: 0.45, red: 0, green: 0, blue: 0);
  static const Color coverScrimStrong = Color.from(alpha: 0.55, red: 0, green: 0, blue: 0);
  static const Color coverScrimBorder = Color.from(alpha: 0.16, red: 1, green: 1, blue: 1);
}

/// One complete set of screen colors, addressed by ROLE (`background`, `card`,
/// `textPrimary`, `primary`, `navBg`, ...) instead of by theme.
///
/// This is the app's COLOR axis. Which screens and blocks are drawn, and where, is the theme's business (a look per page): the two are fully
/// independent: no palette asks which theme is running, and no theme names
/// a color. So any layout painted in any palette is one id, not a code change.
///
/// The dark and light App Go palettes live here; a palette is chosen by id (`app_palette`), never by a theme.
class AppPalette {
  /// Stable id used to select this palette (backend config `app_palette`).
  final String id;

  /// True when this palette's pages are dark, so Material's own defaults
  /// (dialogs, sheets, dividers, overlays) must come from the dark set.
  /// It describes the PALETTE, not the theme.
  final bool isDark;

  // --- Page & surfaces ---

  /// Page fill ([ColorManager.background] / [ColorManager.scaffoldBg]).
  final Color background;

  /// Secondary page fill ([ColorManager.scaffoldBgAlt]).
  final Color backgroundAlt;

  /// `ThemeData.scaffoldBackgroundColor` - Material's own default page fill.
  /// Deliberately its own role rather than reusing [backgroundAlt]: the light
  /// palettes put their ALT fill here while the dark one puts its base
  /// [background] (unifying them would repaint every default-themed scaffold).
  final Color materialScaffold;

  /// Elevated card fill ([ColorManager.surfaceCardColor]).
  final Color card;

  /// Elevated surface for dialogs / bottom sheets / Material cards. Read only
  /// while [isDark]; light palettes let Material pick its own.
  final Color surface;

  /// A second elevated tier (popup menus, snack bars). Same read rule as
  /// [surface].
  final Color surfaceAlt;

  /// Hairline border on cards & rows ([ColorManager.cardBorderColor]).
  final Color cardBorder;

  /// Divider rule (`ThemeData.dividerTheme`). A separate role from
  /// [cardBorder] because the light palettes draw dividers in a much darker
  /// grey than their card hairlines.
  final Color divider;

  /// Text-field / search-box fill ([ColorManager.fieldFill]).
  final Color fieldFill;

  // --- Ink ---

  final Color textPrimary;
  final Color textSecondary;

  /// Header/top-bar ink ([ColorManager.headerColor]).
  final Color headerInk;

  /// Monochrome icon tint ([ColorManager.iconColor]).
  final Color iconInk;

  // --- Accent ---

  final Color primary;

  /// Second accent stop (`ColorScheme.secondary`, dark tab indicator). Null
  /// when the palette has a single accent - callers then keep their own default.
  final Color? accentSecondary;

  /// Page ramp. Null = derive the ramp from [background] (flat color fading to
  /// 85% alpha), which is what the light palettes have always done.
  final List<Color>? bodyGradient;

  /// Tab-bar ramp. Null = the legacy `base -> pale yellow -> base@50%` ramp
  /// built from the caller's own base color.
  final List<Color>? tabBarGradient;

  // --- Bottom nav ---

  /// The top bar's own fill.
  ///
  /// Null for the four shipped palettes, where the header band has always been
  /// drawn from [primary] — keeping it null is what keeps them pixel-identical.
  /// A panel-built palette sets it, because "the bar at the top" is one of the
  /// seven things a buyer is asked for and there was nothing to paint it with.
  final Color? headerBg;

  final Color navBg;
  final Color navActive;
  final Color navInactive;

  /// Colours a feature that draws its own surfaces on this palette reads by its
  /// own key; the base never reads them.
  final Map<String, Color> extras;

  // --- Overlay ---

  /// Dim painted behind a modal dialog. Null = the standard 40% black; a
  /// palette that opens its dialogs over an undimmed page ships
  /// [ColorManager.transparent] here.
  final Color? scrim;

  /// Border of a control that must read against its page (text fields, outlined
  /// buttons): a stronger rule than [cardBorder], which is only a hairline. Null =
  /// the palette has no separate one and controls keep [cardBorder].
  final Color? borderStrong;

  /// A third accent for small marks and secondary ones. Null = none.
  final Color? accentTertiary;

  const AppPalette({
    required this.id,
    required this.isDark,
    required this.background,
    required this.backgroundAlt,
    required this.materialScaffold,
    required this.card,
    required this.surface,
    required this.surfaceAlt,
    required this.cardBorder,
    required this.divider,
    required this.fieldFill,
    required this.textPrimary,
    required this.textSecondary,
    required this.headerInk,
    required this.iconInk,
    required this.primary,
    this.headerBg,
    required this.navBg,
    required this.navActive,
    required this.navInactive,
    this.accentSecondary,
    this.bodyGradient,
    this.tabBarGradient,
    this.extras = const {},
    this.scrim,
    this.borderStrong,
    this.accentTertiary,
  });

  /// The palette built from the panel's roles for one look. Every field is read off [PanelPalette]; none is invented.
  factory AppPalette.fromPanel(PanelPalette r, {required bool dark}) => AppPalette(
        id: dark ? 'panel_dark' : 'panel_light',
        isDark: dark,
        background: r.background,
        backgroundAlt: r.backgroundAlt,
        materialScaffold: r.background,
        card: r.card,
        surface: r.card,
        surfaceAlt: r.surfaceAlt,
        cardBorder: r.border,
        divider: r.border,
        fieldFill: r.field,
        textPrimary: r.text,
        textSecondary: r.textSecondary,
        headerInk: r.onHeader,
        iconInk: r.icon,
        primary: r.primary,
        accentSecondary: r.secondary,
        bodyGradient: [r.background, r.backgroundEnd],
        headerBg: r.header,
        navBg: r.navBackground,
        navActive: r.navActive,
        navInactive: r.navInactive,
        scrim: r.scrim,
        borderStrong: r.borderStrong,
        accentTertiary: r.tertiary,
      );

  /// Black or white on [surface], whichever actually contrasts more (see [ColorManager.inkOn]).
  static Color inkOn(Color surface) => ColorManager.inkOn(surface);

  static PanelPalette? _lightSrc;
  static PanelPalette? _darkSrc;
  static AppPalette? _light;
  static AppPalette? _dark;

  /// The palette of the look in force. Built once per answer of the panel; a null [mode] (unit tests that never start the
  /// app) is the dark look.
  static AppPalette resolve({Brightness? mode}) {
    final light = mode == Brightness.light;
    final roles = PanelColors.of(mode);
    if (light) {
      if (!identical(roles, _lightSrc)) {
        _lightSrc = roles;
        _light = AppPalette.fromPanel(roles, dark: false);
      }
      return _light!;
    }
    if (!identical(roles, _darkSrc)) {
      _darkSrc = roles;
      _dark = AppPalette.fromPanel(roles, dark: true);
    }
    return _dark!;
  }

  static AppPalette get defaultDark => resolve(mode: Brightness.dark);
}

/// Active/inactive bottom-nav icon URLs for one tab, sourced from the admin
/// panel.
class NavIconUrls {
  final String active;
  final String inactive;

  const NavIconUrls({this.active = '', this.inactive = ''});
}

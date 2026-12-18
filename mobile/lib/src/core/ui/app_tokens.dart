import 'package:general/src/core/index.dart';

/// Spacing scale. Raw logical pixels: scale at the call
/// site with `.w` / `.h` (e.g. `AppSpace.md.h`) like every other size.
abstract final class AppSpace {
  static const double xs = 4;
  static const double sm = 8;
  static const double md = 12;
  static const double lg = 16;
  static const double xl = 20;
  static const double xxl = 24;
  static const double xxxl = 32;
  static const double section = 40;
  static const double hero = 64;
}

/// Corner radii. Raw logical pixels: scale with `.r`.
abstract final class AppRadius {
  static const double sm = 8;

  /// Buttons and fields.
  static const double md = 14;

  /// Cards.
  static const double lg = 16;

  /// Large floating panels (the sign-in card).
  static const double xl = 28;

  /// Top corners of a bottom sheet.
  static const double sheet = 24;

  /// Avatars and chips.
  static const double full = 999;

  /// The picture of an entity (anything that is not a person): a square whose corner is this share of its side, the same at every size.
  /// A person's picture is a circle (`AvatarShape.person`), never this.
  static const double entityRatio = 0.22;
}

/// Fixed sizes of the kit. Raw logical pixels: scale with `.w` / `.h`.
abstract final class AppSize {
  /// Leading icon of a row.
  static const double icon = 24;
  static const double iconSm = 18;

  /// Minimum height of a list row.
  static const double rowMin = 48;
  static const double avatarSm = 40;
  static const double avatarMd = 56;
  static const double avatarLg = 64;
}

/// The one name a screen reads a colour by. Every colour of the app, a role of the
/// panel for the look in force or the ink worked out from one, is asked for here. [ColorManager], [PanelColors], [AppPalette] and [LegacyColors]
/// are the base's own machinery that turns the panel's answer into these values (lib/src/core/ui, core/theme, the boot): a screen of the base
/// names none of them, and a feature only as many times as test/architecture/colour_one_name_baseline.json still allows it (a ceiling that only
/// goes down). The kit never holds a colour of its own.
abstract final class AppRole {
  static PanelPalette get _r => ColorManager.role;

  static Color get surface => _r.card;
  static Color get surfaceSunken => ColorManager.surfaceSunken;
  static Color get border => ColorManager.cardBorderColor;
  static Color get borderStrong => ColorManager.borderStrongColor;
  static Color get textPrimary => ColorManager.textPrimary;
  static Color get textSecondary => ColorManager.secondaryText;
  static Color get accent => ColorManager.primary;

  /// The panel's `secondary` and `tertiary` roles.
  static Color get secondary => _r.secondary;
  static Color get tertiary => _r.tertiary;

  /// The palette's second accent when the look has one (a gradient's other end), else null.
  static Color? get accentSecondary => ColorManager.palette.accentSecondary;

  /// The stops of a tab bar's gradient when the look has one, else null.
  static List<Color>? get tabBarGradient => ColorManager.palette.tabBarGradient;

  /// The page of a screen: the `background` role, or the body theme's own when the panel paints the page.
  static Color get page => ColorManager.scaffoldBg;

  /// The page of a screen that sits one step apart from [page] (a second level, a list under a header).
  static Color get pageAlt => ColorManager.scaffoldBgAlt;

  /// The `background` role of the look in force, whatever the body theme paints.
  static Color get background => ColorManager.background;

  /// The fill of a bottom sheet.
  static Color get sheet => ColorManager.sheetBg;

  /// A card on [page]: the `card` role, or the body theme's own card when the panel paints the page. [surface] is the `card` role itself.
  static Color get card => ColorManager.surfaceCardColor;

  /// The fill of a field.
  static Color get field => ColorManager.fieldFill;

  /// The ink of an icon on [page] and on [card].
  static Color get icon => ColorManager.iconColor;

  /// [header] is the INK on the top bar of the home pages (the `on_header` role), not a fill: the fill is [bar]. [headerBand] is the band
  /// behind it (`header_band`).
  static Color get header => ColorManager.headerColor;
  static Color get headerBand => ColorManager.headerBg;

  /// The page as a gradient: `background` down to `background_end`.
  static LinearGradient get pageGradient => ColorManager.bodyBackgroundGradient;

  /// The two stops of the backdrop behind a dark page (`backdrop_top`, `backdrop_bottom`).
  static Color get backdropTop => _r.backdropTop;
  static Color get backdropBottom => _r.backdropBottom;

  /// The scrim behind a dialog.
  static Color get dialogScrim => ColorManager.dialogScrim;

  /// The base and the moving highlight of a loading shimmer.
  static Color get shimmerBase => _r.shimmerBase;
  static Color get shimmerHighlight => _r.shimmerHighlight;

  /// The discs of a picture-less avatar (initials), and the plain person mark.
  static List<Color> get avatarInitials => _r.avatarInitials;
  static Color get avatarPlaceholder => _r.avatarPlaceholder;

  /// The bottom bar: its fill, the ink of the open tab and of the others, and the region the panel paints it with (null: [navBar] flat).
  static Color get navBar => ColorManager.bottomNavColor;
  static Color get navActive => ColorManager.bottomNavActiveColor;
  static Color get navInactive => ColorManager.bottomNavInactiveColor;
  static RegionBackgroundData? get navRegion => ColorManager.navRegion;

  /// The panel set the colours of the bars itself (a chosen region): its ink is worked out from them, not from the page.
  static bool get barColorsAreExplicit => ColorManager.barColorsAreExplicit;

  /// The intro page without a video: its ink, its deep end and its three soft circles (the dark column of the panel).
  static Color get welcomeInk => ColorManager.welcomeInk;
  static Color get welcomeDeep => ColorManager.welcomeDeep;
  static List<Color> get welcomeGlow => ColorManager.welcomeGlow;

  /// True while the look in force is the dark one.
  static bool get isDark => ColorManager.palette.isDark;

  /// The whole palette of the look in force, and the one fixed dark palette, for a page that hands a palette around (the welcome card).
  static AppPalette get palette => ColorManager.palette;
  static AppPalette get darkPalette => AppPalette.defaultDark;

  /// The LIGHT column of the panel whatever the look in force is: only the files test/architecture/fixed_hue_guard_test.dart lists with a reason.
  static PanelPalette get fixedLight => PanelColors.of(Brightness.light);

  /// The ink worked out from a colour (WCAG contrast, CIELAB distance): the same functions as [ColorManager]'s, by this name.
  static const inkOn = ColorManager.inkOn;
  static const readableInk = ColorManager.readableInk;
  static const contrastRatio = ColorManager.contrastRatio;
  static const colorDistance = ColorManager.colorDistance;
  static const tintedInk = ColorManager.tintedInk;
  static const fadedInk = ColorManager.fadedInk;
  static const inkOnOwnWash = ColorManager.inkOnOwnWash;
  static const fillForInk = ColorManager.fillForInk;
  static const ringOver = ColorManager.ringOver;
  static const inkOverHeaderBand = ColorManager.inkOverHeaderBand;

  /// A [BoxDecoration] of an elevated [card], and a gradient of a region the panel paints (its stops, direction and order).
  static const cardDecoration = ColorManager.cardDecoration;
  static const regionGradient = ColorManager.buildRegionGradient;

  /// True while the panel paints the page itself (an image or gradient body theme): the bar then
  /// stays transparent over it, as the app theme makes every bar.
  static bool get pagePainted => ColorManager.hasBodyThemeDesign;
  static bool get _pagePainted => pagePainted;

  /// Fill of a page's top bar: the `header` role, transparent over a painted page.
  static Color get bar => _pagePainted ? ColorManager.transparent : _r.header;

  /// Title and icon ink on [bar]: the `on_header` role.
  static Color get onBar => !_pagePainted ? _r.onHeader : textPrimary;

  /// The surfaces the kit's ink can be laid on: the page, a card, the top bar and the band behind it (the `background`, `card`, `header` and
  /// `header_band` roles). A quiet ink is held to 4.5:1 on each of them that the ink itself reads on ([ColorManager.fadedInk]).
  static List<Color> get inkSurfaces => [_r.background, _r.card, _r.header, _r.headerBand];

  /// Dark glass behind a chip or a badge laid on a cover picture; its ink is [onDark].
  static Color get coverGlass => _r.coverGlass;

  /// A fixed black scrim (45%) inside a round control laid on a photo or a video, and its 1 px white (16%) edge. The same in both looks and
  /// not from the buyer's colours: over a light photo white ink on it reads (white 10% was 1.3:1).
  static const Color coverScrim = ColorMath.coverScrim;
  static const Color coverScrimBorder = ColorMath.coverScrimBorder;

  /// The same scrim at 55%, behind the text of a chip on media.
  static const Color coverScrimStrong = ColorMath.coverScrimStrong;

  /// Ink on a surface that stays dark in both looks (a photo, a video, a cover).
  static Color get onDark => _r.onDark;

  /// The tint of a drop shadow: the scrim colour at [alpha].
  static Color shadow(double alpha) => _r.scrim.withValues(alpha: alpha);

  /// The black of a full-screen picture or video and of the scrims laid on it: the scrim role at full strength.
  static Color get coverBlack => _r.scrim.withValues(alpha: 1);

  /// Ink on [coverGlass]: a count, a download mark, a play mark.
  static Color get onCover => _r.onDark;

  /// The surfaces a text can sit on: the card, the page, a field, a raised-alt surface and a recessed one (an empty-state disc, a disabled field). The
  /// ones the text ink itself reads 4.5:1 on: an ink made from the text ink cannot be asked to read where the text ink does not.
  static List<Color> get textSurfaces => _textSurfaces;
  static List<Color> get _textSurfaces => [
        for (final s in [_r.card, _r.background, _r.field, _r.surfaceAlt, surfaceSunken])
          if (ColorManager.contrastRatio(textPrimary, s) >= 4.5) s,
      ];

  /// Accent mixed toward the text ink so a customer colour stays readable (AA, 4.5:1 on every surface of [_textSurfaces]: the card, the page, a field,
  /// the alt and the recessed surface) when it is used as text (ghost buttons, links). 45% of the accent; less where that does
  /// not read (a white brand colour in the light look is 4.13:1 on a recessed surface at 45%).
  static Color get accentText => ColorManager.tintedInk(textPrimary, accent, share: 0.45, over: _textSurfaces);

  /// The ink of a text action (the actions of a dialog): the accent itself where it reads, 4.5:1 on the card and on the page, as the buyer chose it;
  /// where it does not (a yellow, a pastel, a white) the accent mixed toward the text ink as far as it takes, the same colour a little deeper.
  static Color get actionInk => ColorManager.tintedInk(textPrimary, accent, share: 1, over: [_r.card, _r.background]);
  static Color get accentSoft => ColorManager.primary.withValues(alpha: 0.22);
  static Color get onAccent => ColorManager.buttonTextColor;
  static Color get danger => _r.danger;

  /// [danger] as the FILL of a button, under the white [onDark] ink: the role itself when the ink reads on it (the light look, 6.1:1),
  /// else the same red a little deeper until it does. The dark look's `danger` is the lighter red that reads as an icon on a dark
  /// page, and white on it was 4.23:1.
  static Color get dangerFill => ColorManager.fillForInk(danger, onDark);

  /// Error text/icon on a surface (a lighter red on the dark look, from the panel).
  static Color get dangerText => _r.dangerInk;
  static Color get success => _r.success;

  /// Success as an icon/title colour on a surface.
  static Color get successText => _r.successInk;

  /// Warning and info: icon / bar / title.
  static Color get warning => _r.warning;
  static Color get info => _r.info;

  /// The edge of a `primary` chip / mic / switch (primary itself when it shows).
  static Color get primaryEdge => _r.primaryEdge;

  /// The brand colour for a part that is not text and has no ink on it: a line, an indicator, a ring, an arc, a mark, the track of a switch that is on.
  /// The panel's `primary_edge`, held at 3:1 on the card and on the page, which are the surfaces such a part is laid on. A pale brand colour (a yellow
  /// is 1.3:1 on a light page, a white 1.0:1) would be a line that is not there; this is the same colour a little deeper, and the brand colour itself
  /// where it already shows. A fill with a label on it is [accent] with [onAccent]; a text in the colour is [actionInk].
  static Color get accentEdge => ColorManager.ringOver(primaryEdge, over: [_r.card, _r.background], apartFrom: _r.card, minApart: 0);

  /// The ring a field shows when it has focus, and its caret: the panel's `primary_edge` (the accent where it shows against a pale surface, a
  /// deeper tone of it where it would not), kept at 3:1 on the field, the card and the page and at a visible distance (ΔE 20) from the idle
  /// edge, [borderStrong], so focus shows whichever colour the buyer picked and whatever the server sent: a white brand colour in the light
  /// look is a grey that is the idle edge's twin (ΔE 6), so it is taken deeper.
  static Color get focusRing => ColorManager.ringOver(primaryEdge, over: [_r.field, _r.card, _r.background], apartFrom: borderStrong);

  /// [focusRing] for the search box, whose fill is the sunken field colour (deeper than the page): the edge that is the only mark of focus there
  /// (no halo), so it is also kept at 3:1 on that fill.
  static Color get focusRingOnSunken => ColorManager.ringOver(primaryEdge, over: [surfaceSunken, _r.field, _r.card, _r.background], apartFrom: borderStrong);

  /// The "read" double tick on a message I sent.
  static Color get messageReadTick => _r.messageReadTick;

  /// The "no connection" strip, and the filled box and tick of a checkbox: the panel's own roles.
  static Color get alertStrip => _r.alertStrip;
  static Color get checkbox => _r.checkbox;
  static Color get checkboxCheck => _r.checkboxCheck;

  /// Gold, amber and orange pairs and the live-signal red: the panel's own roles (default = the values the themes painted).
  static Color get gold => _r.gold;
  static Color get goldDeep => _r.goldDeep;
  static Color get signal => _r.signal;
  static Color get amber => _r.amber;
  static Color get amberDeep => _r.amberDeep;
  static Color get orange => _r.orange;
  static Color get orangeDeep => _r.orangeDeep;

  // A screen that is dark in BOTH looks (a player, a camera, a full-screen viewer) reads the dark column whatever the
  // look in force is (see AppScaffold.fixedDark).
  static PanelPalette get _dark => PanelColors.of(Brightness.dark);
  static Color get fixedDarkBg => _dark.background;
  static Color get fixedDarkSurface => _dark.card;
  static Color get fixedDarkBorder => _dark.border;
  static Color get fixedDarkText => _dark.text;
  static Color get fixedDarkTextSecondary => _dark.textSecondary;
  // A page that is dark in both looks and paints its own cards (VIP): all four are worked out from the page the panel gives ([coverBlack]),
  // so a buyer's darker page keeps a card, an edge and a quiet line that can be told apart and read.

  /// The page of a dark-always screen: [coverBlack].
  static Color get darkPage => coverBlack;

  /// A card on [darkPage]: the page with 3.5% white, and more where that is less than 1.08:1 from the page.
  static Color get darkCard => _lift(darkPage, 0.035, 1.08);

  /// The edge of a card on [darkPage]: the page with 12% white, and more where that is less than 1.40:1 from the page.
  static Color get darkBorder => _lift(darkPage, 0.12, 1.40);

  /// The quiet line on [darkCard]: [onDark] at 64.5%, and more where that is less than 7:1 on the card.
  static Color get darkTextSecondary {
    final card = darkCard;
    var a = 0.645;
    Color c = Color.alphaBlend(onDark.withValues(alpha: a), card);
    while (ColorManager.contrastRatio(c, card) < 7 && a < 1) {
      a = (a + 0.01).clamp(0.0, 1.0);
      c = Color.alphaBlend(onDark.withValues(alpha: a), card);
    }
    return c;
  }

  static Color _lift(Color page, double share, double minRatio) {
    var w = share;
    Color c = Color.alphaBlend(ColorMath.white.withValues(alpha: w), page);
    while (ColorManager.contrastRatio(c, page) < minRatio && w < 1) {
      w = (w + 0.005).clamp(0.0, 1.0);
      c = Color.alphaBlend(ColorMath.white.withValues(alpha: w), page);
    }
    return c;
  }

  /// The accent of a fixed-dark screen: the dark column's primary, never the colour of the look in force.
  static Color get fixedAccent => _dark.primary;
}

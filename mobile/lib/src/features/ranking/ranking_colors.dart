import 'package:general/src/core/index.dart';

/// Colours of the ranking boards. Each is a role computed from the panel's six colours, so the boards follow the
/// look the panel sets; the feature holds no colour of its own. Gold, amber, orange and the status reds and greens
/// stay for what they mean (a coin, a VIP, an error) and are never a board's decoration
/// (`test/features/ranking/ranking_no_decor_hue_test.dart`).
abstract final class RankingColors {
  static PanelPalette get _r => ColorManager.role;

  /// Under every picture whose text is light: the text stays readable until the picture loads, or if it never does.
  static Color get underArt => AppRole.fixedDarkBg;

  /// The Naddy Star look writes its figures and its open period in the panel's second colour (the theme fixes it to its gold), and what sits on it in the ink that reads on it.
  static Color get naddyGold => _r.secondary;
  static Color get naddyOnGold => ColorManager.inkOn(_r.secondary);

  /// The title and the back arrow of the boards, and the podium's name and standing, are written over a picture or a banner of any brightness: the role the kit guarantees there.
  static Color get headerInk => AppRole.fixedDarkText;

  /// A board panel's colour: the role itself in the light look; in the dark look the role mixed toward the page, so
  /// the light ink on it keeps its contrast.
  static Color _panel(Color role) =>
      AppThemeMode.brightness == Brightness.dark
          ? Color.lerp(role, _r.background, 0.55)!
          : role;

  /// Page background of each board, by the board's legacy index (0..5).
  static List<Color> get boardBackgrounds => [
    _r.backdropTop,
    _panel(_r.glow1),
    _panel(_r.secondary),
    _panel(_r.tertiary),
    _panel(_r.primary),
    _panel(_r.secondary),
  ];
  static Color get boardBackgroundDefault => _r.backdropTop;

  /// The previous skin: the colour of each of its first three boards (the page, the tint over the art and the plate
  /// each podium name is written on), then the fallback.
  static List<Color> get oldBackgrounds => [_r.glow1, _r.glow2, _r.glow3];
  static Color get oldBackgroundDefault => _r.primary;

  /// The previous skin's sheet is white in both looks (`onDark`), so what is written on it is chosen against white:
  /// the "your standing" figure is the panel's first colour when that reads on white, else black; the step under it
  /// is plain black; the row number is the look's muted ink when that reads on white (the light look's does, the dark
  /// look's is a light grey that does not), else black.
  static Color get oldStanding =>
      ColorManager.readableInk(_r.glow1, [AppRole.onDark]);
  static Color get oldStandingStep => ColorManager.inkOn(AppRole.onDark);
  static Color get oldRowNumber =>
      ColorManager.readableInk(AppRole.textSecondary, [AppRole.onDark]);

  /// The home carousel's pictures are fixed art (pink, orange, green, sky: light in both looks), so what is written over them does not follow
  /// the look: the dark column's background, which keeps 4.5:1 on all four (`ranking_home_over_pictures_test.dart`).
  static Color get carouselInk => AppRole.fixedDarkBg;

  /// The plate under a home card's caption: the kit's scrim colour at the strength that leaves the white caption 4.5:1 over the card's
  /// picture, blue or purple, whatever the look (`ranking_home_over_pictures_test.dart`).
  static Color get homeCardCaptionPlate => AppRole.shadow(0.5);
}

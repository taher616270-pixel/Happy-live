/// Assets the look add-ons draw.
abstract final class ThemesAssets {
  static String get email => "lib/src/features/themes/assets/images/email.png";

  /// Naddy Star's own pictures of the four tabs (the customer's files, as sent), a lit one on its octagon and an idle one without it.
  static String naddyNav(String tab, {required bool active}) => "lib/src/features/themes/assets/nav/naddy_${tab}_${active ? 'active' : 'inactive'}.webp";

  /// Snapy's own pictures of a tab on its bar: the lit one is the customer's file as sent (`main_icon_nav_<name>_select`), the idle one is drawn by the studio in the same style
  /// because the customer asked for it (`main_icon_nav_<name>_normal`).
  static String snapyNav(String name, {bool active = true}) => "lib/src/features/themes/assets/snapy/main_icon_nav_${name}_${active ? 'select' : 'normal'}.webp";

  /// The header file of a theme, as its designer made it (a Lottie `json`, or a picture such as `webp`): what `ThemeHeader` draws when the panel uploaded none for the theme.
  static String headerFile(String name, {String ext = 'json'}) => "lib/src/features/themes/assets/header/${name}_header.$ext";
}

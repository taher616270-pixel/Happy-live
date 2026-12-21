/// The panel key of the games icon, read by the profile row, the home button, the tab and the loading screen. The
/// server declares it in `Modules/GamesUtd/feature.json`, slot `app_icons`.
const String gamesIconKey = 'games_utd.menu.icon';

abstract final class GamesAssets {
  /// The bundled games icon, shown until the panel uploads one for [gamesIconKey].
  static String get tab => "lib/src/features/games/assets/icons/games.webp";
  static String get gamesBackground => "lib/src/features/games/assets/videos/games_background.mp4";
  static String get coinPayment => "lib/src/features/games/assets/icons/coin_payment.png";
  static String get reward => "lib/src/features/games/assets/icons/family_detail_reward_cup_ic.png";
}

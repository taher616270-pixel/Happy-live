/// The daily prize's own picture. The file stays in assets/icons (the pubspec lists the folder); the name lives here,
/// so removing the feature takes the name with it and the base asset manager never mentions the feature.
abstract final class DailyPrizeAssets {
  static String get dailyPrize => "lib/src/features/daily_prize/assets/icons/daily_prize.webp";
}

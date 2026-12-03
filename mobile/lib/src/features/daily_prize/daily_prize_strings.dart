/// Translation keys the daily prize owns (the caller does `.tr()`, so the
/// language files resolve the same keys they always did).
abstract final class DailyPrizeStrings {
  static const String checkIn = 'Daily check-in';
  static const String noGift = 'There is no gift available now, please try again later.';
  static const String youHaveCheckedDays = "You have signed in for {day} days";
  static const String youGetYourPrizeSuccess = "You get your prize success";
  static const String loginPrize = "Daily login prize";
  static const String receivedGift =
      "You have already received the gift. Please try again another day.";
  static const String noGiftsToday = "No gifts today please try again later!!";
  /// The key is in the language bundle (it is one word shared by every feature that shows coins), not in this feature: not a copy.
  static const String coins = "Coins";
  static const String claim = "Claim today's prize";
}

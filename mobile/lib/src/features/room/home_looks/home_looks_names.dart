import 'package:general/src/core/index.dart';

/// The room's own values for the looks of the rooms home (`voice_rooms.home`): spacing steps beyond the kit's [AppSpace]. Raw logical
/// pixels: scale at the call site with `.w` / `.h`.
abstract final class HomeLooksSpace {
  static const double two = 2;
  static const double four = 4;
  static const double five = 5;
  static const double three = 3;
  static const double six = 6;
  static const double seven = 7;
  static const double eight = 8;
  static const double ten = 10;
  static const double twelve = 12;
  static const double fourteen = 14;
  static const double eighteen = 18;
  static const double thirtySix = 36;
  static const double forty = 40;
  static const double twentyTwo = 22;
  static const double sixty = 60;
  static const double ninety = 90;
}

/// Corner radii beyond the kit's [AppRadius] scale. Raw logical pixels: scale with `.r`.
abstract final class HomeLooksRadius {
  static const double two = 2;
  static const double ten = 10;
  static const double eighteen = 18;
  static const double twenty = 20;
  static const double twentyThree = 23;
}

/// Font sizes the home looks need. Raw logical pixels: scale with `.sp`.
abstract final class HomeLooksFont {
  static const double ten = 10;
  static const double eleven = 11;
  static const double twelve = 12;
  static const double thirteen = 13;
  static const double fourteen = 14;
  static const double fifteen = 15;
  static const double sixteen = 16;
  static const double seventeen = 17;
  static const double twentyOne = 21;
}

/// The wording of the home looks: translation keys, the caller still does `.tr()`.
abstract final class HomeLooksStrings {
  static const String discover = "Discover";
  static const String noLiveBroadcastsTitle = "No live broadcast right now";
  static const String goLiveNowLabel = "Go live now";
  static const String noRoomsMsg = "We couldn't find any rooms. Please try again later.";
  static const String noRooms = "No available rooms !!";
  static const String noLiveBroadcastsSubtitle = "When someone starts broadcasting it will appear here";
  static const String roomsEmptyLabel = "Empty";
  static const String trendingTabLabel = "Trending";
  static const String relatedTabLabel = "Related";
  static const String recommendLabel = "Recommend";
  static const String allLabel = "All";
  static const String joinedLabel = "Joined";
  static const String myFollowingLabel = "My Following";
  static const String recentlyLabel = "New rooms";
  static const String lv1Label = "Lv.1";

  /// The mico home's tab names: Follow / Trend / Explore, the video home's.
  static const String micoFollow = "Follow";
  static const String micoExplore = "Explore";
  static const String micoAudio = "Audio";
  static const String liveTab = "Live";
  static const String voiceRoomsTab = "Voice rooms";
  static const String noRoomsInCountryTitle = "No voice rooms here right now";
  static const String noRoomsInCountryMessage = "When a room opens in this country it will appear here";
  static const String noCountriesAvailable = "No countries available right now";
  static const String trend = "Trend";
  static const String global = "Global";
  static const String globalCountryRegion = "Country/Region";
  static const String nuoMine = "My rooms";
  static const String nuoParty = "Party";
  static const String nuoCountry = "Country tab";
  static const String nuoRecommendedCountry = "Recommended country";
  static const String nuoCardWealth = "Wealth";
  static const String nuoCardCp = "CP";
  static const String nuoCardGames = "Games";
  static const String nuoPopular = "Popular";
  static const String nuoNew = "New rooms";
  static const String snapyFollowing = "Following";
  static const String snapyForYou = "For You";
}

/// Colours of the home looks: no colour of its own, only the panel's roles.
abstract final class HomeLooksColors {
  /// The accent ramp a look paints its CTAs, chips and tabs with. Flat on the `primary` role: the accent is the panel's.
  static List<Color> ctaRamp() => [ColorManager.primary, ColorManager.primary];
}


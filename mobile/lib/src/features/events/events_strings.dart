/// Strings owned by the events feature (the events tab of the home). The keys are the feature's own names, never a sentence another feature
/// could also use: the English and the Arabic texts are on the server (Modules/Events/Resources/i18n/app/en.json and ar.json).
abstract final class EventsStrings {
  /// The tab's label.
  static const String events = "event_tab_title";

  // The groups of the list.
  static const String sectionLive = "event_section_live";
  static const String sectionUpcoming = "event_section_upcoming";
  static const String sectionEnded = "event_section_ended";

  // The chip of a card.
  static const String stateLive = "event_state_live";
  static const String stateUpcoming = "event_state_upcoming";
  static const String stateEnded = "event_state_ended";

  // The countdown line: {time} is two units at most ("6 days 19 hours").
  static const String endsIn = "event_countdown_ends_in";
  static const String startsIn = "event_countdown_starts_in";
  static const String endedAgo = "event_countdown_ended_ago";
  static const String lessThanAMinute = "event_countdown_less_than_a_minute";
  static const String timeJoin = "event_countdown_join";

  // Units. English has two shapes (one, and the rest: the "...Few" keys); Arabic has four (one, two, 3 to 10, 11 and more).
  static const String dayOne = "event_countdown_day_one";
  static const String dayTwo = "event_countdown_day_two";
  static const String days = "event_countdown_day_few";
  static const String daysMany = "event_countdown_day_many";
  static const String hourOne = "event_countdown_hour_one";
  static const String hourTwo = "event_countdown_hour_two";
  static const String hours = "event_countdown_hour_few";
  static const String hoursMany = "event_countdown_hour_many";
  static const String minuteOne = "event_countdown_minute_one";
  static const String minuteTwo = "event_countdown_minute_two";
  static const String minutes = "event_countdown_minute_few";
  static const String minutesMany = "event_countdown_minute_many";

  // Empty and failed.
  static const String noEvents = "event_tab_empty_title";
  static const String noEventsMsg = "event_tab_empty_message";
  static const String couldNotLoad = "event_tab_load_failed";
}

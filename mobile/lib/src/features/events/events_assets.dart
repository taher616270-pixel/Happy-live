/// The pictures of the events feature: the 3D icon of each kind of event on the events tab. The files stay in assets/icons (the pubspec
/// lists them); the names live here, so the base asset manager never mentions the feature.
abstract final class EventsAssets {
  static const String _dir = 'lib/src/features/events/assets/icons';
  static const String ranking = '$_dir/event_ranking.webp';
  static const String rewards = '$_dir/event_rewards.webp';
  static const String cp = '$_dir/event_cp.webp';
  static const String pk = '$_dir/event_pk.webp';
  static const String events = '$_dir/event_events.webp';
}

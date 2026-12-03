/// The entrance a user makes into a room (their entry banner and effect), played
/// without the room naming the feature that draws it. The feature registers how at
/// startup; with none registered (a build without it) an entrance plays nothing.
///
/// [play] takes the room's `userEntro` message as it came off the wire:
/// `{'messageContent': {...entry fields...}}`.
abstract final class UserEntryEffect {
  const UserEntryEffect._();

  static void Function(Map<String, dynamic> message)? _play;

  /// Registering again (a container rebuild runs the modules again) replaces it.
  static void provide(void Function(Map<String, dynamic> message) play) =>
      _play = play;

  static void clear() => _play = null;

  static void play(Map<String, dynamic> message) => _play?.call(message);
}

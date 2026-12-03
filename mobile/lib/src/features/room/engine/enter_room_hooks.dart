/// What the audio room does when an enter-room answer is parsed, without the
/// model knowing the audio room: the room registers it at startup, a build
/// without the audio room (a live-only app) leaves it empty and parsing does
/// nothing extra. Runs once per parsed payload, before the model is built.
abstract final class EnterRoomHooks {
  const EnterRoomHooks._();

  static void Function(Map<String, dynamic> json)? onParsed;

  /// Registering again (a container rebuild runs the modules again) replaces it.
  static void provide(void Function(Map<String, dynamic> json) hook) =>
      onParsed = hook;

  static void clear() => onParsed = null;
}

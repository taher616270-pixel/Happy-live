/// Live 1.0.112 engine bridge (web: Agora; other platforms: the native
/// kit is UTD Stream in the package, not wired here).
class AgoraLiveBridge {
  static Future<void> join(
      {required String appId,
      required String channel,
      required String token,
      required int uid,
      required bool publish}) async {
    throw UnsupportedError('Live video is not supported on this platform.');
  }

  static Future<void> leave() async {}
  static Future<void> flipCamera() async {}
  static Future<void> setMuted(bool muted) async {}
}

/// UTD Stream project id and host for the live stream. They come only from the
/// backend (admin panel -> DB -> `/config/settings`); the dart-define default is
/// an optional test-build injection. There is no app key: the stream's token
/// comes from the app's own server (the kit, 4.0, mints nothing).
class StreamConfig {
  const StreamConfig._();

  static String? appId;

  /// The stream host (no path suffix). When set, the live kit's initApi is
  /// re-pointed at it for the in-room operations.
  static String? host;

  static const String defaultAppId =
      String.fromEnvironment('UTD_STREAM_APP_ID', defaultValue: '');

  static String get effectiveAppId => appId ?? defaultAppId;

  static void applyFromSettings(Map<String, dynamic> json) {
    final id = json['utd_stream_app_id'];
    if (id is String && id.isNotEmpty) appId = id;
    final streamHost = json['utd_stream_host'];
    if (streamHost is String && streamHost.isNotEmpty) host = streamHost;
  }
}

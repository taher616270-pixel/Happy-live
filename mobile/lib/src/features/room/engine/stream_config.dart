import 'package:general/src/features/room/engine/agora_config.dart';

/// UTD Stream room project id and host. They come only from the backend
/// (admin panel -> DB -> `/config/settings`); the dart-define default is an
/// optional test-build injection. There is no app key: the room's token comes
/// from the app's own server (the kit, 4.0, mints nothing).
class StreamConfig {
  const StreamConfig._();

  static String? appId;

  /// The stream host (no path suffix). When set, the room kits' initApi is
  /// re-pointed at it for token minting and in-room operations.
  static String? host;

  static const String defaultAppId =
      String.fromEnvironment('UTD_STREAM_APP_ID', defaultValue: '');

  static String get effectiveAppId => appId ?? defaultAppId;

  static void applyFromSettings(Map<String, dynamic> json) {
    final id = json['utd_stream_app_id'];
    if (id is String && id.isNotEmpty) appId = id;
    final streamHost = json['utd_stream_host'];
    if (streamHost is String && streamHost.isNotEmpty) host = streamHost;
    // The same settings answer carries the Agora layer's public project id.
    AgoraConfig.applyFromSettings(json);
  }
}

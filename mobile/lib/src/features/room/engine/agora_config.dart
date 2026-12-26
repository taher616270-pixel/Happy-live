/// The Agora voice layer's project id. It comes only from the backend
/// (environment -> `/config/settings` -> `agora_app_id`); the dart-define
/// default is an optional test-build injection. Empty means the layer is
/// off and the room keeps the UTD engine exactly as before. There is no
/// certificate in the app: the room's RTC token comes from the app's own
/// server (`POST /agora/token`, signed there with the App Certificate).
class AgoraConfig {
  const AgoraConfig._();

  static String? appId;

  static const String defaultAppId =
      String.fromEnvironment('AGORA_APP_ID', defaultValue: '');

  static String get effectiveAppId => appId ?? defaultAppId;

  static bool get isConfigured => effectiveAppId.isNotEmpty;

  static void applyFromSettings(Map<String, dynamic> json) {
    final id = json['agora_app_id'];
    if (id is String) appId = id.isEmpty ? null : id;
  }
}

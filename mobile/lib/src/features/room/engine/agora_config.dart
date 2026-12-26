import 'package:flutter/foundation.dart';

import 'package:general/src/core/network/swallowed.dart';
import 'package:general/src/core/utils/cache/hive_manager.dart';
import 'package:general/src/core/utils/cache/keys_manager.dart';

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

  /// Flips when a settings answer turns the layer on (or off) after a room
  /// screen is already up. A session opened before the keys were set on the
  /// server, or a room entered before the settings fetch landed, must not
  /// stay on the UTD engine for the whole visit: the room screen listens
  /// here and rebuilds onto the Agora body the moment this turns true.
  static final ValueNotifier<bool> configured = ValueNotifier<bool>(false);

  static void _publish() {
    final value = isConfigured;
    if (configured.value != value) configured.value = value;
  }

  /// Restore the last server-given project id at feature registration, so a
  /// returning user enters rooms on the Agora layer from the first frame
  /// instead of racing the settings fetch. The authoritative value still
  /// arrives with each `/config/settings` fetch and overwrites this.
  static void restoreCached() {
    try {
      final cached = HiveManager()
          .getData<String>(KeysManager.USER_BOX, KeysManager.AGORA_APP_ID_KEY);
      if (cached != null && cached.isNotEmpty && appId == null) {
        appId = cached;
      }
    } catch (swallowedError, swallowedStack) {
      logSwallowed(swallowedError, swallowedStack, 'AgoraConfig.restoreCached');
    }
    _publish();
  }

  static void applyFromSettings(Map<String, dynamic> json) {
    final id = json['agora_app_id'];
    if (id is String) {
      appId = id.isEmpty ? null : id;
      try {
        HiveManager().saveData(
            KeysManager.USER_BOX, KeysManager.AGORA_APP_ID_KEY, id);
      } catch (swallowedError, swallowedStack) {
        logSwallowed(
            swallowedError, swallowedStack, 'AgoraConfig.applyFromSettings');
      }
    }
    _publish();
  }
}

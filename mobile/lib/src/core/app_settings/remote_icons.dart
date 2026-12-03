import 'dart:convert';

import 'package:general/src/core/base/remote_settings_listeners.dart';
import 'package:general/src/core/index.dart';

/// The pictures the admin panel uploaded in place of a feature's bundled icons: a map from an icon key (`<feature>.<place>.<name>`, `base.nav.slot_1.active`)
/// to its link, from the `app_icons` key of `/config/settings`. Only the uploads are in it; a key that is not there is drawn from the picture that ships with the
/// app. The last map is kept on the device (with `icons_version`), so the first frame of the next start already has it.
///
/// Drawn by [AppFeatureIcon]; a screen never reads a link itself.
abstract final class RemoteIcons {
  const RemoteIcons._();

  static const String settingKey = 'app_icons';
  static const String versionKey = 'icons_version';

  /// The name the server gives this cache in `cache_update` of the app-check answer.
  static const String staleName = 'icons';

  static const String _storedMap = 'app_icons_map';
  static const String _storedVersion = 'app_icons_version';

  static final ValueNotifier<Map<String, String>> _links = ValueNotifier<Map<String, String>>(const {});

  /// The links held now; listen to repaint the icons when the panel changed one.
  static ValueListenable<Map<String, String>> get links => _links;

  /// The version of the map held ([versionKey] of the last answer; 0 = none).
  static int get version => _version;
  static int _version = 0;

  /// Starts listening to the settings answer (called once at start).
  static void listen() => RemoteSettings.listen(apply);

  /// The link of [iconKey], '' when the panel uploaded none for it.
  static String urlFor(String iconKey) => _links.value[iconKey] ?? '';

  /// True when the app-check answer marked the icons stale (the settings are asked for again).
  static bool isStale(Set<String> staleCaches) => staleCaches.contains(staleName);

  /// A settings answer. A server that does not know icons sends no `app_icons`: what is held stays. `{}` clears it.
  static void apply(Map<String, dynamic> json) {
    final raw = json[settingKey];
    if (raw != null && raw is! Map) return;
    final v = json[versionKey];
    if (v is int) _version = v;
    if (raw == null) return;
    final next = <String, String>{
      for (final e in (raw as Map).entries)
        if (e.key is String && e.value is String && (e.value as String).trim().isNotEmpty) e.key as String: (e.value as String).trim(),
    };
    if (!mapEquals(_links.value, next)) _links.value = Map.unmodifiable(next);
    _keep(next);
  }

  /// Reads the last map from the device (after the boxes are open, before the first frame).
  static void restoreCached() {
    if (!keepOnDevice) return;
    try {
      final text = HiveManager().getData<String>(KeysManager.USER_BOX, _storedMap);
      final decoded = text == null || text.isEmpty ? null : jsonDecode(text);
      if (decoded is Map) {
        _links.value = Map.unmodifiable({
          for (final e in decoded.entries)
            if (e.key is String && e.value is String && (e.value as String).isNotEmpty) e.key as String: e.value as String,
        });
      }
      _version = HiveManager().getData<int>(KeysManager.USER_BOX, _storedVersion) ?? 0;
    } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'RemoteIcons.restoreCached'); }
  }

  static void _keep(Map<String, String> map) {
    if (!keepOnDevice) return;
    HiveManager().saveData(KeysManager.USER_BOX, _storedMap, jsonEncode(map));
    HiveManager().saveData(KeysManager.USER_BOX, _storedVersion, _version);
  }

  /// Tests turn the device storage off.
  @visibleForTesting
  static bool keepOnDevice = true;

  @visibleForTesting
  static void reset() {
    _links.value = const {};
    _version = 0;
    keepOnDevice = true;
  }
}

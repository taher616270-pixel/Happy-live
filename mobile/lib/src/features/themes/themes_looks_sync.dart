import 'dart:async';
import 'dart:convert';

import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/core/base/look.dart';
import 'package:general/src/core/base/payload_keys.dart';
import 'package:general/src/core/base/theme_images.dart';
import 'package:general/src/core/index.dart';

/// The active theme: the config answer's `theme` ({id, name, looks: {point: look}, version}) becomes the base's choice of looks
/// ([Look.apply]), and the last choice is kept on the phone so the first frame of the next start already draws it (no flash of
/// the defaults, and offline works).
///
/// An answer that has no `theme` (a server from before themes) keeps what the phone has. An answer with an empty `looks` is a
/// real "no theme": every page draws its default. With this feature's server switch closed nothing is chosen at all.
abstract final class ThemesLooksSync {
  static const String payloadKey = 'theme';
  static const String _stored = 'app_theme_looks';
  static const String _storedImages = 'app_theme_images';

  /// Tests turn the device storage off.
  @visibleForTesting
  static bool keepOnDevice = true;

  /// Called once by the module.
  static void listen() {
    Look.isOpen = () => AppFeatures.isEnabled('themes');
    Look.refreshGate();
    PayloadKeys.listen(payloadKey, apply, restore: restore, owner: 'themes');
  }

  static void apply(dynamic value) {
    // the answer is parsed before the server's switch table is applied: ask the gate again once that has been
    scheduleMicrotask(Look.refreshGate);
    if (value is! Map) return;
    final looks = _looksOf(value['looks']);
    Look.apply(looks);
    // the pictures of the theme come and go with it: an answer without them (an older server, or a theme with none) leaves the pages with none
    ThemeImages.apply(value['images']);
    if (keepOnDevice) {
      HiveManager().saveData(KeysManager.USER_BOX, _stored, jsonEncode(looks));
      HiveManager().saveData(KeysManager.USER_BOX, _storedImages, jsonEncode(value['images'] is Map ? value['images'] : const <String, Object?>{}));
    }
  }

  /// Cold start: the choice of the last answer.
  static void restore() {
    if (!keepOnDevice) return;
    try {
      final raw = HiveManager().getData<String>(KeysManager.USER_BOX, _stored);
      if (raw == null || raw.isEmpty) return;
      Look.apply(_looksOf(jsonDecode(raw)));
      final images = HiveManager().getData<String>(KeysManager.USER_BOX, _storedImages);
      if (images != null && images.isNotEmpty) ThemeImages.apply(jsonDecode(images));
    } catch (_) {
      // a damaged value is no choice: the pages draw their defaults
    }
  }

  /// Only text pairs count; an empty list is how an empty object arrives from some servers.
  static Map<String, String> _looksOf(dynamic raw) {
    if (raw is! Map) return const <String, String>{};
    return {
      for (final e in raw.entries)
        if (e.key is String && e.value is String) e.key as String: e.value as String,
    };
  }
}

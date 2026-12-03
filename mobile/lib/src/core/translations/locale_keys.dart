import 'package:flutter/foundation.dart';
import 'package:general/src/core/app_settings/remote_app_config.dart';
import 'package:general/src/core/index.dart';
import 'package:package_info_plus/package_info_plus.dart';

/// Loads the UI translations of one locale. **The app ships no translation file:**
/// the server is the only source. The texts of a language are downloaded once
/// (see `AppBoot`), kept on the device in [LanguageBundles], and this loader
/// only reads them back.
///
/// **The runtime key is the English source text.** `StringManager` holds the
/// English string as the constant's value, and `tr()` looks that string up. A
/// language with no stored texts returns an empty map, so a lookup returns the
/// key itself. The app never reaches its first screen in that state: until the
/// first bundle is stored, `AppBoot` shows a screen with no text.
///
/// `{appName}` is substituted in **both keys and values**: JSON cannot
/// interpolate, so the brand is swapped here instead of being written into the
/// translation data (a rebranded build must never show the old brand).
class LocaleKeys extends AssetLoader {
  const LocaleKeys();

  /// easy_localization insists on a non-empty path (a debug assert); the texts come from the server (kept on the
  /// device by LanguageBundles), so there is no folder behind it and [load] never reads this.
  static const String noAssetPath = 'server-texts';

  /// Placeholder standing in for the brand inside the bundles.
  static const String brandToken = '{appName}';

  @override
  Future<Map<String, dynamic>> load(String path, Locale locale) async {
    final saved = await LanguageBundles.strings(locale.languageCode);
    if (saved == null) return const <String, dynamic>{};
    return withBrand(saved, await _currentBrand());
  }

  /// The name the person sees as the app's own: the panel's title once it is known, otherwise the native app
  /// label of this build (`App Go`), and only without either the build's default. Read here because the
  /// bundles load before the first frame, earlier than `main` learns the label.
  static Future<String> _currentBrand() async {
    if (!RemoteAppConfig.panelTitleApplied) {
      try {
        final label = (await PackageInfo.fromPlatform()).appName.trim();
        if (label.isNotEmpty) return label;
      } on Object catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'LocaleKeys._currentBrand');
        // no platform channel (a unit test): the build's default stands
      }
    }
    return ConstantsManager.appDisplayName;
  }

  /// Keys carry the build's own constant (the key a screen looks up is `StringManager.x`, compiled with
  /// [StringManager.appName]); values carry [brand], what the person reads.
  @visibleForTesting
  static Map<String, dynamic> withBrand(Map<String, dynamic> decoded, String brand) {
    if (!decoded.keys.any((k) => k.contains(brandToken)) &&
        !decoded.values.any((v) => v is String && v.contains(brandToken))) {
      return decoded;
    }

    const keyBrand = StringManager.appName;
    final resolved = <String, dynamic>{};
    decoded.forEach((key, value) {
      resolved[key.replaceAll(brandToken, keyBrand)] =
          value is String ? value.replaceAll(brandToken, brand) : value;
    });
    return resolved;
  }
}

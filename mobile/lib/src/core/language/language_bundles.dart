import 'dart:convert';

import 'package:general/src/core/index.dart';

/// The app texts of each language the user has picked, kept on the device so the
/// app works offline. The first time a language is picked its whole bundle is
/// downloaded; after that only what changed since the stored version is.
class LanguageBundles {
  LanguageBundles._();

  static const String _box = 'language_bundles';

  static Future<Box> _open() => HiveManager().openBox(_box);

  /// The stored strings of [code], or null when it was never downloaded.
  /// Arabic also ships inside the build (`assets/translations/ar.json`, the
  /// union of the packages' own `ar.json` files) so a first start with no
  /// server to download from still speaks Arabic instead of refusing the
  /// language; a downloaded bundle, when one lands, replaces it.
  static Future<Map<String, String>?> strings(String code) async {
    final stored = (await _open()).get(code);
    if (stored is Map && stored['strings'] is Map) {
      return (stored['strings'] as Map)
          .map((k, v) => MapEntry(k.toString(), v.toString()));
    }
    if (code == 'ar') return _bundledArabic();
    return null;
  }

  static Map<String, String>? _bundled;

  static Future<Map<String, String>?> _bundledArabic() async {
    if (_bundled != null) return _bundled;
    try {
      final raw = await rootBundle.loadString('assets/translations/ar.json');
      final decoded = jsonDecode(raw);
      if (decoded is Map) {
        return _bundled =
            decoded.map((k, v) => MapEntry(k.toString(), v.toString()));
      }
    } catch (_) {
      // No bundled texts in this build: the server bundle remains the source.
    }
    return null;
  }

  /// True when the texts of [code] are on the device.
  static Future<bool> has(String code) async => (await strings(code)) != null;

  static Future<int?> version(String code) async {
    final stored = (await _open()).get(code);
    return stored is Map ? stored['version'] as int? : null;
  }

  /// Brings [code] up to [latest] (the version the language list announced).
  /// Returns true when the stored texts changed. Never throws: offline keeps what
  /// the device already has.
  static Future<bool> sync(String code, int latest, {DioFactory? dio}) async {
    try {
      final have = await version(code);
      if (have == latest) return false;
      final http = dio ?? di<DioFactory>();
      final response = await http.get(
        have == null ? EndPoints.i18nBundle(code) : EndPoints.i18nDelta(code),
        queryParameters: have == null ? null : {'since': have},
        forceRefresh: true,
      );
      final next = applyAnswer(await strings(code), response.data);
      if (next == null) return false;
      await (await _open()).put(code, {'version': next.version, 'strings': next.strings});
      return true;
    } catch (_) {
      return false;
    }
  }

  /// The stored texts after one server answer: a full bundle replaces them, a
  /// delta (`full: false` with `set` + `removed`) edits them in place. Null for an answer that is
  /// neither. A `full: true` answer carries the whole file under `strings`.
  static ({int version, Map<String, String> strings})? applyAnswer(
      Map<String, String>? stored, dynamic body) {
    if (body is! Map) return null;
    final version = body['version'];
    if (version is! int) return null;
    final isDelta = body['full'] == false;
    if (isDelta) {
      if (stored == null) return null;
      final next = Map<String, String>.of(stored);
      final changed = body['set'];
      if (changed is Map) {
        changed.forEach((k, v) => next[k.toString()] = v.toString());
      }
      final removed = body['removed'];
      if (removed is List) {
        for (final k in removed) {
          next.remove(k.toString());
        }
      }
      return (version: version, strings: next);
    }
    final all = body['strings'];
    if (all is! Map) return null;
    return (
      version: version,
      strings: all.map((k, v) => MapEntry(k.toString(), v.toString())),
    );
  }
}

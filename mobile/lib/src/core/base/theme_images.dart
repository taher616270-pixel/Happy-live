import 'dart:ui' show Brightness;

import 'package:flutter/foundation.dart';
/// The pictures the active theme brings with it, by slot and look (`{slot: {light: url, dark: url}}`, the `images` of the theme answer): they live and die with the theme, so a theme changed
/// (or none) leaves none of them behind, and they are never a picture of the whole app. The base keeps them; the themes feature fills them from the answer, and the pages that draw a slot
/// ask for it ([urlFor]). A slot with no picture for the look asked answers null: the page draws its colours and gradient.
abstract final class ThemeImages {
  const ThemeImages._();

  static final ValueNotifier<Map<String, Map<String, String>>> _images = ValueNotifier<Map<String, Map<String, String>>>(const <String, Map<String, String>>{});

  /// Listen to it to draw again when the theme (and so its pictures) changes.
  static ValueListenable<Map<String, Map<String, String>>> get changes => _images;

  /// The link of the picture of [slot] in the [brightness] look, or null.
  static String? urlFor(String slot, Brightness brightness) {
    final url = _images.value[slot]?[brightness == Brightness.dark ? 'dark' : 'light'];
    return url == null || url.isEmpty ? null : url;
  }

  /// Replaces the whole set (the answer arrives whole). Anything that is not `{slot: {look: link}}` is no picture. The same set again does nothing.
  static void apply(Object? raw) {
    final next = <String, Map<String, String>>{};
    if (raw is Map) {
      for (final slot in raw.entries) {
        final looks = slot.value;
        if (slot.key is! String || looks is! Map) continue;
        final links = {for (final e in looks.entries) if (e.key is String && e.value is String && (e.value as String).isNotEmpty) e.key as String: e.value as String};
        if (links.isNotEmpty) next[slot.key as String] = links;
      }
    }
    if (_same(_images.value, next)) return;
    _images.value = Map<String, Map<String, String>>.unmodifiable({for (final e in next.entries) e.key: Map<String, String>.unmodifiable(e.value)});
  }

  static bool _same(Map<String, Map<String, String>> a, Map<String, Map<String, String>> b) {
    if (a.length != b.length) return false;
    for (final e in a.entries) {
      final other = b[e.key];
      if (other == null || !mapEquals(e.value, other)) return false;
    }
    return true;
  }

  @visibleForTesting
  static void reset() => _images.value = const <String, Map<String, String>>{};
}

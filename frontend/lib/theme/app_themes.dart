import 'dart:async';
import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';

/// Colours of one TGParty theme (dark look), taken from
/// server/Modules/Themes/Resources/palettes/*.json in the TGParty source.
@immutable
class HappyThemePalette {
  const HappyThemePalette({
    required this.id,
    required this.name,
    required this.background,
    required this.backgroundAlt,
    required this.card,
    required this.surfaceAlt,
    required this.text,
    required this.textSecondary,
    required this.border,
    required this.header,
    required this.navBackground,
    required this.navActive,
    required this.navInactive,
    required this.primary,
    required this.secondary,
    required this.onPrimary,
  });

  final String id;
  final String name;
  final Color background;
  final Color backgroundAlt;
  final Color card;
  final Color surfaceAlt;
  final Color text;
  final Color textSecondary;
  final Color border;
  final Color header;
  final Color navBackground;
  final Color navActive;
  final Color navInactive;
  final Color primary;
  final Color secondary;
  final Color onPrimary;
}

/// The original Happy Live look: no colour is changed.
const String happyOriginalThemeId = 'appgo_light';

const List<HappyThemePalette> happyThemePalettes = [
  HappyThemePalette(
    id: 'appgo_light', name: 'App Go فاتح',
    background: Color(0xFFF6F8FC), backgroundAlt: Color(0xFFEAF1F8), card: Color(0xFFFFFFFF), surfaceAlt: Color(0xFFEEF3F9),
    text: Color(0xFF0B1020), textSecondary: Color(0xFF64748B), border: Color(0xFFDCE5F0), header: Color(0xFFFFFFFF),
    navBackground: Color(0xFFFFFFFF), navActive: Color(0xFF047857), navInactive: Color(0xFF64748B),
    primary: Color(0xFF047857), secondary: Color(0xFF1D4ED8), onPrimary: Color(0xFFFFFFFF),
  ),
  HappyThemePalette(
    id: 'appgo_dark', name: 'App Go داكن',
    background: Color(0xFF0B1221), backgroundAlt: Color(0xFF0E1830), card: Color(0xFF101B30), surfaceAlt: Color(0xFF16243E),
    text: Color(0xFFF1F5F9), textSecondary: Color(0xFF94A3B8), border: Color(0xFF1F2A3D), header: Color(0xFF0B1221),
    navBackground: Color(0xFF0B1221), navActive: Color(0xFF06A779), navInactive: Color(0xFF8A97AB),
    primary: Color(0xFF06A779), secondary: Color(0xFF60A5FA), onPrimary: Color(0xFF052E1F),
  ),
];

/// The theme the admin picked in the dashboard (platform setting `app_theme`).
///
/// Every page colour that belongs to the brand goes through [HL.c]: with the original
/// Happy Live theme it returns the colour unchanged; with a TGParty theme the gold
/// accents take the theme's primary colour and the dark surfaces take its background
/// and card tones, keeping each colour's relative lightness so gradients and depth stay.
abstract final class HL {
  const HL._();

  static const String _apiBase = String.fromEnvironment(
    'HAPPY_LIVE_API_BASE',
    defaultValue: 'https://happy-live-api.taher616270.workers.dev/api/v1',
  );
  static const String _prefsKey = 'happy_app_theme_id';

  static final ValueNotifier<String> themeId = ValueNotifier<String>(happyOriginalThemeId);
  static final Map<int, Color> _cache = <int, Color>{};

  static HappyThemePalette? get palette {
    final id = themeId.value;
    for (final p in happyThemePalettes) {
      if (p.id == id) return p;
    }
    return null;
  }

  static bool get isOriginal => palette == null;

  static void _apply(String id) {
    final known = id == happyOriginalThemeId || happyThemePalettes.any((p) => p.id == id);
    final next = known ? id : happyOriginalThemeId;
    if (next == themeId.value) return;
    _cache.clear();
    themeId.value = next;
  }

  /// Applies the last theme saved on this device at once, then asks the server
  /// for the current one (never blocks the app for more than a few seconds).
  static Future<void> load() async {
    try {
      final prefs = await SharedPreferences.getInstance();
      final saved = prefs.getString(_prefsKey);
      if (saved != null) _apply(saved);
      final response = await http.get(Uri.parse('$_apiBase/app/theme')).timeout(const Duration(milliseconds: 2500));
      if (response.statusCode == 200) {
        final body = jsonDecode(response.body);
        final id = body is Map ? (body['theme'] is Map ? body['theme']['themeId'] : null) : null;
        if (id is String && id.isNotEmpty) {
          _apply(id);
          await prefs.setString(_prefsKey, themeId.value);
        }
      }
    } catch (_) {
      // Offline or server busy: keep the saved (or original) look.
    }
  }

  /// Maps one of the app's design colours onto the active theme.
  static Color c(int argb) {
    final p = palette ?? happyThemePalettes.first;
    return _cache.putIfAbsent(argb, () => _map(Color(argb), p));
  }

  static Color _map(Color color, HappyThemePalette p) {
    final hsl = HSLColor.fromColor(color);
    final alpha = color.opacity;
    final h = hsl.hue, s = hsl.saturation, l = hsl.lightness;

    // Gold / amber brand accents -> the theme's primary colour.
    if (s >= 0.35 && h >= 28 && h <= 58 && l >= 0.22 && l <= 0.92) {
      final target = HSLColor.fromColor(p.primary);
      final lightness = (target.lightness + (l - 0.55)).clamp(0.08, 0.95);
      return target.withLightness(lightness).withAlpha(alpha).toColor();
    }

    final lightTheme = HSLColor.fromColor(p.background).lightness > 0.5;
    // Dark surfaces -> the theme's background / card tones.
    if (l <= 0.24 && s <= 0.6) {
      if (lightTheme) {
        final base = l <= 0.08 ? p.background : p.card;
        return base.withOpacity(alpha);
      }
      final bg = HSLColor.fromColor(p.background);
      final card = HSLColor.fromColor(p.card);
      final lightness = (bg.lightness + (l - 0.045) * 1.05).clamp(0.02, 0.4);
      return HSLColor.fromAHSL(alpha, card.hue, card.saturation, lightness).toColor();
    }
    // Near-white page text -> dark text on the light App Go look.
    if (lightTheme && l >= 0.82 && s <= 0.45) {
      return (l >= 0.93 ? p.text : p.textSecondary).withOpacity(alpha);
    }

    return color;
  }

  // Role colours for widgets drawn straight from the theme.
  static Color get background => palette?.background ?? const Color(0xFFF6F8FC);
  static Color get backgroundAlt => palette?.backgroundAlt ?? const Color(0xFFEAF1F8);
  static Color get header => palette?.header ?? const Color(0xFFFFFFFF);
  static Color get card => palette?.card ?? const Color(0xFFFFFFFF);
  static Color get surfaceAlt => palette?.surfaceAlt ?? const Color(0xFFEEF3F9);
  static Color get text => palette?.text ?? const Color(0xFF0B1020);
  static Color get textSecondary => palette?.textSecondary ?? const Color(0xFF64748B);
  /// Faintest text/icon tone (App Go light #94A3B8); swaps with
  /// [textSecondary] on the dark palette, where that is #94A3B8.
  static Color get faint =>
      HSLColor.fromColor(background).lightness > 0.5
          ? const Color(0xFF94A3B8)
          : const Color(0xFF64748B);
  static Color get border => palette?.border ?? const Color(0xFFDCE5F0);
  static Color get primary => palette?.primary ?? const Color(0xFF047857);
  static Color get secondary => palette?.secondary ?? const Color(0xFF1D4ED8);
  static Color get onPrimary => palette?.onPrimary ?? const Color(0xFFFFFFFF);
  static Color get navBackground => palette?.navBackground ?? const Color(0xFFFFFFFF);
  static Color get navActive => palette?.navActive ?? const Color(0xFF047857);
  static Color get navInactive => palette?.navInactive ?? const Color(0xFF64748B);

  /// Material defaults (scaffolds, sheets, dialogs, fields, buttons) for the active theme.
  static ThemeData themeData(ThemeData base) {
    final p = palette;
    if (p == null) return base;
    final scheme = base.colorScheme.copyWith(
      brightness: Brightness.dark,
      primary: p.primary,
      onPrimary: p.onPrimary,
      secondary: p.secondary,
      surface: p.card,
      onSurface: p.text,
      outline: p.border,
    );
    return base.copyWith(
      brightness: Brightness.dark,
      colorScheme: scheme,
      scaffoldBackgroundColor: base.scaffoldBackgroundColor,
      canvasColor: p.background,
      cardColor: p.card,
      dividerColor: p.border,
      appBarTheme: base.appBarTheme.copyWith(backgroundColor: p.background, foregroundColor: p.text, surfaceTintColor: Colors.transparent),
      bottomSheetTheme: base.bottomSheetTheme.copyWith(backgroundColor: p.card, surfaceTintColor: Colors.transparent),
      dialogTheme: base.dialogTheme.copyWith(backgroundColor: p.card, surfaceTintColor: Colors.transparent),
      progressIndicatorTheme: ProgressIndicatorThemeData(color: p.primary),
      textSelectionTheme: TextSelectionThemeData(cursorColor: p.primary, selectionHandleColor: p.primary),
    );
  }
}

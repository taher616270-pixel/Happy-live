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
const String happyOriginalThemeId = 'happy_live';

const List<HappyThemePalette> happyThemePalettes = [
  HappyThemePalette(
    id: 'classic', name: 'كلاسيك',
    background: Color(0xFF0A0F1A), backgroundAlt: Color(0xFF0D1422), card: Color(0xFF121A2A), surfaceAlt: Color(0xFF1A2438),
    text: Color(0xFFF1F5F9), textSecondary: Color(0xFF94A3B8), border: Color(0xFF1F2A3D), header: Color(0xFF0D1422),
    navBackground: Color(0xFF0D1422), navActive: Color(0xFF34D399), navInactive: Color(0xFF8A97AB),
    primary: Color(0xFF34D399), secondary: Color(0xFF60A5FA), onPrimary: Color(0xFF052E1F),
  ),
  HappyThemePalette(
    id: 'mico', name: 'ميكو',
    background: Color(0xFF0E0A18), backgroundAlt: Color(0xFF130E20), card: Color(0xFF1A1430), surfaceAlt: Color(0xFF241C40),
    text: Color(0xFFF3EFFF), textSecondary: Color(0xFFB3ABCB), border: Color(0xFF2E2550), header: Color(0xFFDC67E9),
    navBackground: Color(0xFF130E20), navActive: Color(0xFFFFFFFF), navInactive: Color(0xFFA39BBB),
    primary: Color(0xFFB79BFF), secondary: Color(0xFFFF8FAE), onPrimary: Color(0xFF0B1220),
  ),
  HappyThemePalette(
    id: 'nuo', name: 'نوو',
    background: Color(0xFF12071F), backgroundAlt: Color(0xFF180A2A), card: Color(0xFF20123A), surfaceAlt: Color(0xFF2B1A4C),
    text: Color(0xFFF5EEFF), textSecondary: Color(0xFFB9A9D6), border: Color(0xFF3A2562), header: Color(0xFF8C34D8),
    navBackground: Color(0xFF2B0A4A), navActive: Color(0xFFFFD814), navInactive: Color(0xFFFFFFFF),
    primary: Color(0xFFD9A6FF), secondary: Color(0xFFFFD814), onPrimary: Color(0xFF0B1220),
  ),
  HappyThemePalette(
    id: 'snapy', name: 'سنابي',
    background: Color(0xFF1A140D), backgroundAlt: Color(0xFF201810), card: Color(0xFF2A2117), surfaceAlt: Color(0xFF342A1D),
    text: Color(0xFFFFF3DD), textSecondary: Color(0xFFC9B99C), border: Color(0xFF3D3122), header: Color(0xFF4A3410),
    navBackground: Color(0xFF2A2117), navActive: Color(0xFFE5A44F), navInactive: Color(0xFF9A8F80),
    primary: Color(0xFFE5A44F), secondary: Color(0xFFFFB95C), onPrimary: Color(0xFF3A2400),
  ),
  HappyThemePalette(
    id: 'asri', name: 'عصري',
    background: Color(0xFF100F16), backgroundAlt: Color(0xFF15141C), card: Color(0xFF1B1926), surfaceAlt: Color(0xFF242131),
    text: Color(0xFFF3F1F9), textSecondary: Color(0xFFADA9BF), border: Color(0xFF2E2B3D), header: Color(0xFF15141C),
    navBackground: Color(0xFF15141C), navActive: Color(0xFFFF6FB0), navInactive: Color(0xFF9A96AF),
    primary: Color(0xFFFF6FB0), secondary: Color(0xFFA5A0FF), onPrimary: Color(0xFF0B1220),
  ),
  HappyThemePalette(
    id: 'naqi', name: 'نقي',
    background: Color(0xFF0B1415), backgroundAlt: Color(0xFF0E191A), card: Color(0xFF132021), surfaceAlt: Color(0xFF1A2A2B),
    text: Color(0xFFE9F5F4), textSecondary: Color(0xFFA3B5B4), border: Color(0xFF26393A), header: Color(0xFF0B1415),
    navBackground: Color(0xFF0E191A), navActive: Color(0xFF3ED6CC), navInactive: Color(0xFF8FA3A2),
    primary: Color(0xFF3ED6CC), secondary: Color(0xFF7CB8F5), onPrimary: Color(0xFF0B1220),
  ),
  HappyThemePalette(
    id: 'zujaji', name: 'زجاجي',
    background: Color(0xFF0E0C22), backgroundAlt: Color(0xFF14102C), card: Color(0xFF1C1840), surfaceAlt: Color(0xFF2A2550),
    text: Color(0xFFEEF1FF), textSecondary: Color(0xFFAEB4DA), border: Color(0xFF34306A), header: Color(0xFF0E0C22),
    navBackground: Color(0xFF14102C), navActive: Color(0xFF8FB0FF), navInactive: Color(0xFF9AA0CC),
    primary: Color(0xFF8FB0FF), secondary: Color(0xFF67DDF2), onPrimary: Color(0xFF0B1220),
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
    final p = palette;
    if (p == null) return Color(argb);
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

    // Dark surfaces -> the theme's background / card tones.
    if (l <= 0.24 && s <= 0.6) {
      final bg = HSLColor.fromColor(p.background);
      final card = HSLColor.fromColor(p.card);
      final lightness = (bg.lightness + (l - 0.045) * 1.05).clamp(0.02, 0.4);
      return HSLColor.fromAHSL(alpha, card.hue, card.saturation, lightness).toColor();
    }

    return color;
  }

  // Role colours for widgets drawn straight from the theme.
  static Color get background => palette?.background ?? const Color(0xFF0B0A12);
  static Color get card => palette?.card ?? const Color(0xFF181724);
  static Color get surfaceAlt => palette?.surfaceAlt ?? const Color(0xFF1F1D2E);
  static Color get text => palette?.text ?? const Color(0xFFF5F4FA);
  static Color get textSecondary => palette?.textSecondary ?? const Color(0xFFA6A2B8);
  static Color get border => palette?.border ?? const Color(0xFF232133);
  static Color get primary => palette?.primary ?? const Color(0xFFF0A62B);
  static Color get secondary => palette?.secondary ?? const Color(0xFFFFDF7D);
  static Color get onPrimary => palette?.onPrimary ?? const Color(0xFF14110A);
  static Color get navBackground => palette?.navBackground ?? const Color(0xFF0F0E17);
  static Color get navActive => palette?.navActive ?? const Color(0xFFF0A62B);
  static Color get navInactive => palette?.navInactive ?? const Color(0xFF757288);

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

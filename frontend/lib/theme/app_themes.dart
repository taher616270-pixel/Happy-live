import 'dart:async';
import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';

/// Themes 1.18.5, exactly as the feature files declare them: the seven
/// ready-made templates (عصري، كلاسيك، ميكو، نقي، Naddy Star، V-One، زجاجي),
/// each a name plus a look per page, with its fixed palette (light and dark)
/// copied verbatim from Resources/palettes. كلاسيك wears the panel colours.
/// The admin turns one theme on in the dashboard; the app reads it from
/// GET /app/theme and every page draws the look the theme picked for it.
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
    required this.onHeader,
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
  final Color onHeader;
  final Color navBackground;
  final Color navActive;
  final Color navInactive;
  final Color primary;
  final Color secondary;
  final Color onPrimary;
}

@immutable
class HappyTheme {
  const HappyTheme({required this.id, required this.name, required this.looks,
      required this.light, required this.dark});
  final String id;
  final String name;
  final Map<String, String> looks;
  final HappyThemePalette light;
  final HappyThemePalette dark;
  String get mode => looks['themes.mode'] ?? 'follow';
  String look(String point, String fallback) => looks[point] ?? fallback;
}

const String happyOriginalThemeId = 'classic';

const HappyThemePalette _theme_asri_light = HappyThemePalette(id: 'asri', name: 'عصري', background: Color(0xFFF6F6F9), backgroundAlt: Color(0xFFEFEFF4), card: Color(0xFFFFFFFF), surfaceAlt: Color(0xFFECECF2), text: Color(0xFF15141C), textSecondary: Color(0xFF5E5C6B), border: Color(0xFFDEDDE6), header: Color(0xFF15141C), onHeader: Color(0xFFFFFFFF), navBackground: Color(0xFFFFFFFF), navActive: Color(0xFFD6247A), navInactive: Color(0xFF767489), primary: Color(0xFFD6247A), secondary: Color(0xFF4F46E5), onPrimary: Color(0xFFFFFFFF));
const HappyThemePalette _theme_asri_dark = HappyThemePalette(id: 'asri', name: 'عصري', background: Color(0xFF100F16), backgroundAlt: Color(0xFF15141C), card: Color(0xFF1B1926), surfaceAlt: Color(0xFF242131), text: Color(0xFFF3F1F9), textSecondary: Color(0xFFADA9BF), border: Color(0xFF2E2B3D), header: Color(0xFF15141C), onHeader: Color(0xFFFFFFFF), navBackground: Color(0xFF15141C), navActive: Color(0xFFFF6FB0), navInactive: Color(0xFF9A96AF), primary: Color(0xFFFF6FB0), secondary: Color(0xFFA5A0FF), onPrimary: Color(0xFF0B1220));
const HappyThemePalette _theme_classic_light = HappyThemePalette(id: 'classic', name: 'كلاسيك', background: Color(0xFFF6F8FC), backgroundAlt: Color(0xFFEAF1F8), card: Color(0xFFFFFFFF), surfaceAlt: Color(0xFFEEF3F9), text: Color(0xFF0B1020), textSecondary: Color(0xFF64748B), border: Color(0xFFDCE5F0), header: Color(0xFFFFFFFF), onHeader: Color(0xFF0B1020), navBackground: Color(0xFFFFFFFF), navActive: Color(0xFF047857), navInactive: Color(0xFF64748B), primary: Color(0xFF047857), secondary: Color(0xFF1D4ED8), onPrimary: Color(0xFFFFFFFF));
const HappyThemePalette _theme_classic_dark = HappyThemePalette(id: 'classic', name: 'كلاسيك', background: Color(0xFF0B1221), backgroundAlt: Color(0xFF0E1830), card: Color(0xFF101B30), surfaceAlt: Color(0xFF16243E), text: Color(0xFFF1F5F9), textSecondary: Color(0xFF94A3B8), border: Color(0xFF1F2A3D), header: Color(0xFF0B1221), onHeader: Color(0xFFF1F5F9), navBackground: Color(0xFF0B1221), navActive: Color(0xFF06A779), navInactive: Color(0xFF8A97AB), primary: Color(0xFF06A779), secondary: Color(0xFF60A5FA), onPrimary: Color(0xFF052E1F));
const HappyThemePalette _theme_mico_light = HappyThemePalette(id: 'mico', name: 'ميكو', background: Color(0xFFFFFFFF), backgroundAlt: Color(0xFFF7F8FC), card: Color(0xFFFFFFFF), surfaceAlt: Color(0xFFF2F3FD), text: Color(0xFF1D2025), textSecondary: Color(0xFF656565), border: Color(0xFFE6E8F0), header: Color(0xFFDC67E9), onHeader: Color(0xFFFFFFFF), navBackground: Color(0xFFFFFFFF), navActive: Color(0xFF000000), navInactive: Color(0xFF656565), primary: Color(0xFF8132FF), secondary: Color(0xFFFF5785), onPrimary: Color(0xFFFFFFFF));
const HappyThemePalette _theme_mico_dark = HappyThemePalette(id: 'mico', name: 'ميكو', background: Color(0xFF0E0A18), backgroundAlt: Color(0xFF130E20), card: Color(0xFF1A1430), surfaceAlt: Color(0xFF241C40), text: Color(0xFFF3EFFF), textSecondary: Color(0xFFB3ABCB), border: Color(0xFF2E2550), header: Color(0xFFDC67E9), onHeader: Color(0xFFFFFFFF), navBackground: Color(0xFF130E20), navActive: Color(0xFFFFFFFF), navInactive: Color(0xFFA39BBB), primary: Color(0xFFB79BFF), secondary: Color(0xFFFF8FAE), onPrimary: Color(0xFF0B1220));
const HappyThemePalette _theme_naqi_light = HappyThemePalette(id: 'naqi', name: 'نقي', background: Color(0xFFFFFFFF), backgroundAlt: Color(0xFFF4F8F8), card: Color(0xFFFFFFFF), surfaceAlt: Color(0xFFEEF4F4), text: Color(0xFF10201F), textSecondary: Color(0xFF5B6B6A), border: Color(0xFFDCE6E5), header: Color(0xFFFFFFFF), onHeader: Color(0xFF10201F), navBackground: Color(0xFFFFFFFF), navActive: Color(0xFF0A7C76), navInactive: Color(0xFF6A7978), primary: Color(0xFF0A7C76), secondary: Color(0xFF2B7FD9), onPrimary: Color(0xFFFFFFFF));
const HappyThemePalette _theme_naqi_dark = HappyThemePalette(id: 'naqi', name: 'نقي', background: Color(0xFF0B1415), backgroundAlt: Color(0xFF0E191A), card: Color(0xFF132021), surfaceAlt: Color(0xFF1A2A2B), text: Color(0xFFE9F5F4), textSecondary: Color(0xFFA3B5B4), border: Color(0xFF26393A), header: Color(0xFF0B1415), onHeader: Color(0xFFFFFFFF), navBackground: Color(0xFF0E191A), navActive: Color(0xFF3ED6CC), navInactive: Color(0xFF8FA3A2), primary: Color(0xFF3ED6CC), secondary: Color(0xFF7CB8F5), onPrimary: Color(0xFF0B1220));
const HappyThemePalette _theme_nuo_light = HappyThemePalette(id: 'nuo', name: 'Naddy Star', background: Color(0xFFF6EBFF), backgroundAlt: Color(0xFFEDE2F6), card: Color(0xFFFFFFFF), surfaceAlt: Color(0xFFEDE2F6), text: Color(0xFF190626), textSecondary: Color(0xFF5A4470), border: Color(0xFFE2D3F0), header: Color(0xFF8C34D8), onHeader: Color(0xFFFFFFFF), navBackground: Color(0xFF7A00B3), navActive: Color(0xFFFFD814), navInactive: Color(0xFFFFFFFF), primary: Color(0xFF8A12D0), secondary: Color(0xFFFFD814), onPrimary: Color(0xFFFFFFFF));
const HappyThemePalette _theme_nuo_dark = HappyThemePalette(id: 'nuo', name: 'Naddy Star', background: Color(0xFF12071F), backgroundAlt: Color(0xFF180A2A), card: Color(0xFF20123A), surfaceAlt: Color(0xFF2B1A4C), text: Color(0xFFF5EEFF), textSecondary: Color(0xFFB9A9D6), border: Color(0xFF3A2562), header: Color(0xFF8C34D8), onHeader: Color(0xFFFFFFFF), navBackground: Color(0xFF2B0A4A), navActive: Color(0xFFFFD814), navInactive: Color(0xFFFFFFFF), primary: Color(0xFFD9A6FF), secondary: Color(0xFFFFD814), onPrimary: Color(0xFF0B1220));
const HappyThemePalette _theme_snapy_light = HappyThemePalette(id: 'snapy', name: 'V-One', background: Color(0xFFF7F7F7), backgroundAlt: Color(0xFFFFF7E8), card: Color(0xFFFFFFFF), surfaceAlt: Color(0xFFFFF2DC), text: Color(0xFF333333), textSecondary: Color(0xFF6B6B6B), border: Color(0xFFEDE6D8), header: Color(0xFFFFE3AF), onHeader: Color(0xFF795200), navBackground: Color(0xFFFFFFFF), navActive: Color(0xFFAB6600), navInactive: Color(0xFF757582), primary: Color(0xFFE5A44F), secondary: Color(0xFF8A4B00), onPrimary: Color(0xFF3A2400));
const HappyThemePalette _theme_snapy_dark = HappyThemePalette(id: 'snapy', name: 'V-One', background: Color(0xFF1A140D), backgroundAlt: Color(0xFF201810), card: Color(0xFF2A2117), surfaceAlt: Color(0xFF342A1D), text: Color(0xFFFFF3DD), textSecondary: Color(0xFFC9B99C), border: Color(0xFF3D3122), header: Color(0xFF4A3410), onHeader: Color(0xFFFFE3AF), navBackground: Color(0xFF2A2117), navActive: Color(0xFFE5A44F), navInactive: Color(0xFF9A8F80), primary: Color(0xFFE5A44F), secondary: Color(0xFFFFB95C), onPrimary: Color(0xFF3A2400));
const HappyThemePalette _theme_zujaji_light = HappyThemePalette(id: 'zujaji', name: 'زجاجي', background: Color(0xFFEEF3FD), backgroundAlt: Color(0xFFE4ECFB), card: Color(0xFFFFFFFF), surfaceAlt: Color(0xFFE1E8F8), text: Color(0xFF101736), textSecondary: Color(0xFF55608A), border: Color(0xFFD3DCF2), header: Color(0xFFEEF3FD), onHeader: Color(0xFF101736), navBackground: Color(0xFFFFFFFF), navActive: Color(0xFF2B5BE8), navInactive: Color(0xFF6975A0), primary: Color(0xFF2B5BE8), secondary: Color(0xFF0E94B5), onPrimary: Color(0xFFFFFFFF));
const HappyThemePalette _theme_zujaji_dark = HappyThemePalette(id: 'zujaji', name: 'زجاجي', background: Color(0xFF0E0C22), backgroundAlt: Color(0xFF14102C), card: Color(0xFF1C1840), surfaceAlt: Color(0xFF2A2550), text: Color(0xFFEEF1FF), textSecondary: Color(0xFFAEB4DA), border: Color(0xFF34306A), header: Color(0xFF0E0C22), onHeader: Color(0xFFFFFFFF), navBackground: Color(0xFF14102C), navActive: Color(0xFF8FB0FF), navInactive: Color(0xFF9AA0CC), primary: Color(0xFF8FB0FF), secondary: Color(0xFF67DDF2), onPrimary: Color(0xFF0B1220));

const List<HappyTheme> happyThemes = [
  HappyTheme(id: 'asri', name: 'عصري', looks: {'profile.me': 'grid', 'voice_rooms.home': 'header_tabs', 'ranking.board': 'unified', 'voice_rooms.card': 'flat', 'voice_rooms.header': 'bar_games', 'layout.bottom_bar': 'compact', 'auth.welcome': 'gradient', 'auth.login': 'gradient', 'gifts.sheet': 'modern', 'live.controls': 'side_tools', 'layout.shell': 'party', 'live.list': 'list', 'sheet.scene': 'asri', 'voice_rooms.top_bar': 'asri', 'voice_rooms.comments': 'asri', 'voice_rooms.bottom_bar': 'asri', 'themes.palette': 'asri'}, light: _theme_asri_light, dark: _theme_asri_dark),
  HappyTheme(id: 'classic', name: 'كلاسيك', looks: {}, light: _theme_classic_light, dark: _theme_classic_dark),
  HappyTheme(id: 'mico', name: 'ميكو', looks: {'profile.me': 'mico', 'voice_rooms.home': 'mico', 'ranking.board': 'unified', 'voice_rooms.card': 'mico', 'voice_rooms.header': 'mico', 'layout.bottom_bar': 'mico', 'layout.shell': 'audio_social', 'voice_rooms.room_layout': 'mico', 'sheet.scene': 'mico', 'voice_rooms.top_bar': 'mico', 'voice_rooms.comments': 'mico', 'voice_rooms.bottom_bar': 'mico', 'themes.palette': 'mico'}, light: _theme_mico_light, dark: _theme_mico_dark),
  HappyTheme(id: 'naqi', name: 'نقي', looks: {'profile.me': 'header_art', 'voice_rooms.home': 'sticky_tabs', 'voice_rooms.controls': 'picture_icons', 'voice_rooms.visitors': 'pill', 'banners_splash.carousel': 'compact', 'layout.bottom_bar': 'icons_only', 'layout.shell': 'party', 'gifts.sheet': 'modern', 'gifts.button': 'picture_icons', 'live.controls': 'picture_icons', 'live.profile_card': 'picture_icons', 'voice_rooms.top_bar': 'naqi', 'voice_rooms.comments': 'naqi', 'voice_rooms.bottom_bar': 'naqi', 'themes.palette': 'naqi'}, light: _theme_naqi_light, dark: _theme_naqi_dark),
  HappyTheme(id: 'nuo', name: 'Naddy Star', looks: {'profile.me': 'nuo', 'layout.bottom_bar': 'nuo', 'layout.shell': 'party', 'ranking.board': 'naddy', 'themes.palette': 'nuo', 'themes.mode': 'light', 'voice_rooms.header_image': 'header', 'voice_rooms.home': 'nuo', 'voice_rooms.header': 'nuo', 'voice_rooms.top_bar': 'nuo', 'voice_rooms.comments': 'nuo', 'gifts.sheet': 'nuo'}, light: _theme_nuo_light, dark: _theme_nuo_dark),
  HappyTheme(id: 'snapy', name: 'V-One', looks: {'profile.me': 'snapy', 'layout.bottom_bar': 'snapy', 'layout.shell': 'party', 'themes.palette': 'snapy', 'themes.mode': 'light', 'voice_rooms.home': 'snapy', 'voice_rooms.card': 'snapy', 'voice_rooms.header': 'snapy', 'voice_rooms.top_bar': 'snapy', 'voice_rooms.comments': 'snapy', 'voice_rooms.bottom_bar': 'snapy', 'gifts.sheet': 'snapy', 'ranking.board': 'classic'}, light: _theme_snapy_light, dark: _theme_snapy_dark),
  HappyTheme(id: 'zujaji', name: 'زجاجي', looks: {'profile.me': 'chips', 'voice_rooms.home': 'chip_filters', 'ranking.board': 'unified', 'voice_rooms.card': 'glass', 'voice_rooms.header': 'slim', 'layout.bottom_bar': 'floating', 'auth.welcome': 'gradient', 'auth.login': 'gradient', 'gifts.sheet': 'zujaji', 'layout.shell': 'party', 'live.list': 'grid', 'voice_rooms.top_bar': 'zujaji', 'voice_rooms.comments': 'zujaji', 'voice_rooms.bottom_bar': 'zujaji', 'themes.palette': 'zujaji'}, light: _theme_zujaji_light, dark: _theme_zujaji_dark),
];

/// Light palettes, in the templates' own order.
const List<HappyThemePalette> happyThemePalettes = [

  _theme_asri_light,
  _theme_classic_light,
  _theme_mico_light,
  _theme_naqi_light,
  _theme_nuo_light,
  _theme_snapy_light,
  _theme_zujaji_light,
];

/// The active theme: the one the admin turned on in the dashboard.
/// Every page colour that belongs to the brand goes through [HL.c]; the
/// look a page draws is [HL.look] of its point (layout.bottom_bar,
/// profile.me, voice_rooms.home, ...), exactly as the theme picked it.
abstract final class HL {
  const HL._();

  static const String _apiBase = String.fromEnvironment(
    'HAPPY_LIVE_API_BASE',
    defaultValue: 'https://happy-live-api.taher616270.workers.dev/api/v1',
  );
  static const String _prefsKey = 'happy_app_theme_id';
  static const String _looksKey = 'happy_app_theme_looks';
  static const String _imagesKey = 'happy_app_theme_images';

  /// Template key of the active theme (classic when none is on).
  static final ValueNotifier<String> themeId = ValueNotifier<String>(happyOriginalThemeId);
  /// The active theme's looks (point -> look), as saved by the admin.
  static final ValueNotifier<Map<String, String>> looks =
      ValueNotifier<Map<String, String>>(const {});
  /// The active theme's uploaded files (header_image / navbar_image).
  static final ValueNotifier<Map<String, String>> images =
      ValueNotifier<Map<String, String>>(const {});
  static final ValueNotifier<Brightness> brightness =
      ValueNotifier<Brightness>(Brightness.light);
  static final Map<int, Color> _cache = <int, Color>{};

  static HappyTheme get theme {
    final paletteKey = looks.value['themes.palette'] ?? themeId.value;
    for (final t in happyThemes) {
      if (t.id == paletteKey) return t;
    }
    return happyThemes.firstWhere((t) => t.id == happyOriginalThemeId);
  }

  static HappyThemePalette get palette =>
      brightness.value == Brightness.dark && looks.value['themes.mode'] != 'light'
          ? theme.dark
          : theme.light;

  static bool get isOriginal => theme.id == happyOriginalThemeId;

  /// The look the active theme picked for [point], or [fallback] (the
  /// page's own classic look) when the theme left it on the default.
  static String look(String point, [String fallback = 'classic']) =>
      looks.value[point] ?? fallback;

  static String? get headerImage => images.value['header_image'];
  static String? get navbarImage => images.value['navbar_image'];

  static void _apply(String id, Map<String, String> nextLooks,
      Map<String, String> nextImages) {
    const legacy = {'happy_live': 'classic', 'appgo_light': 'classic', 'appgo_dark': 'classic'};
    final known = happyThemes.any((t) => t.id == id) ? id : (legacy[id] ?? happyOriginalThemeId);
    _cache.clear();
    looks.value = nextLooks;
    images.value = nextImages;
    themeId.value = known;
  }

  static Map<String, String> _stringMap(Object? value) {
    if (value is! Map) return const {};
    return {
      for (final e in value.entries)
        if (e.key is String && e.value is String) e.key as String: e.value as String,
    };
  }

  /// Applies the last theme saved on this device at once, then asks the
  /// server for the active one (never blocks the app for long).
  static Future<void> load() async {
    brightness.value =
        WidgetsBinding.instance.platformDispatcher.platformBrightness;
    try {
      final prefs = await SharedPreferences.getInstance();
      final saved = prefs.getString(_prefsKey);
      if (saved != null) {
        Map<String, String> savedLooks = const {};
        Map<String, String> savedImages = const {};
        try {
          savedLooks = _stringMap(jsonDecode(prefs.getString(_looksKey) ?? '{}'));
          savedImages = _stringMap(jsonDecode(prefs.getString(_imagesKey) ?? '{}'));
        } catch (_) {}
        _apply(saved, savedLooks, savedImages);
      }
      final response = await http
          .get(Uri.parse('$_apiBase/app/theme'))
          .timeout(const Duration(milliseconds: 2500));
      if (response.statusCode == 200) {
        final body = jsonDecode(response.body);
        final theme = body is Map ? body['theme'] : null;
        if (theme is Map) {
          final id = theme['themeId'] ?? theme['template'] ?? theme['id'];
          if (id is String && id.isNotEmpty) {
            _apply(id, _stringMap(theme['looks']), _stringMap(theme['images']));
            await prefs.setString(_prefsKey, themeId.value);
            await prefs.setString(_looksKey, jsonEncode(looks.value));
            await prefs.setString(_imagesKey, jsonEncode(images.value));
          }
        }
      }
    } catch (_) {
      // Offline or server busy: keep the saved (or classic) look.
    }
  }

  /// Maps one of the app's design colours onto the active theme.
  static Color c(int argb) {
    final p = palette;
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
    // Near-white page text -> dark text on a light theme.
    if (lightTheme && l >= 0.82 && s <= 0.45) {
      return (l >= 0.93 ? p.text : p.textSecondary).withOpacity(alpha);
    }

    return color;
  }

  // Role colours for widgets drawn straight from the theme.
  static Color get background => palette.background;
  static Color get backgroundAlt => palette.backgroundAlt;
  static Color get header => palette.header;
  static Color get onHeader => palette.onHeader;
  static Color get card => palette.card;
  static Color get surfaceAlt => palette.surfaceAlt;
  static Color get text => palette.text;
  static Color get textSecondary => palette.textSecondary;
  static Color get faint =>
      HSLColor.fromColor(background).lightness > 0.5
          ? const Color(0xFF94A3B8)
          : const Color(0xFF64748B);
  static Color get border => palette.border;
  static Color get primary => palette.primary;
  static Color get secondary => palette.secondary;
  static Color get onPrimary => palette.onPrimary;
  static Color get navBackground => palette.navBackground;
  static Color get navActive => palette.navActive;
  static Color get navInactive => palette.navInactive;

  /// Material defaults (scaffolds, sheets, dialogs, fields, buttons) for the active theme.
  static ThemeData themeData(ThemeData base) {
    final p = palette;
    final dark = HSLColor.fromColor(p.background).lightness <= 0.5;
    final scheme = base.colorScheme.copyWith(
      brightness: dark ? Brightness.dark : Brightness.light,
      primary: p.primary,
      onPrimary: p.onPrimary,
      secondary: p.secondary,
      surface: p.card,
      onSurface: p.text,
      outline: p.border,
    );
    return base.copyWith(
      brightness: dark ? Brightness.dark : Brightness.light,
      colorScheme: scheme,
      scaffoldBackgroundColor: base.scaffoldBackgroundColor,
      canvasColor: p.background,
      cardColor: p.card,
      dividerColor: p.border,
      appBarTheme: base.appBarTheme.copyWith(backgroundColor: p.header, foregroundColor: p.onHeader, surfaceTintColor: Colors.transparent),
      bottomSheetTheme: base.bottomSheetTheme.copyWith(backgroundColor: p.card, surfaceTintColor: Colors.transparent),
      dialogTheme: base.dialogTheme.copyWith(backgroundColor: p.card, surfaceTintColor: Colors.transparent),
      progressIndicatorTheme: ProgressIndicatorThemeData(color: p.primary),
      textSelectionTheme: TextSelectionThemeData(cursorColor: p.primary, selectionHandleColor: p.primary),
    );
  }
}

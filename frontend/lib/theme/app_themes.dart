import 'dart:async';
import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';

/// Themes 1.18.5 exactly as the feature file (themes-1.18.5.zip) declares
/// them — nothing invented:
///
/// * A theme is a name plus a map (look point -> look name). The seven
///   ready-made templates below are verbatim from
///   `server/Resources/presets/*.json`: عصري (asri), كلاسيك (classic),
///   ميكو (mico), نقي (naqi), Naddy Star (nuo), V-One (snapy),
///   زجاجي (zujaji). كلاسيك has empty looks: every page draws its own
///   classic look and wears the panel colours.
/// * The fixed palettes are verbatim, all 45 roles light and dark, from
///   `server/Resources/palettes/*.json`.
/// * The admin builds themes (or makes one from a template), picks the
///   look of each page and turns one theme on in the dashboard
///   (قسم «الثيمات»); the app reads it from GET /app/theme — the web
///   form of the file's `theme` in the app-check answer
///   ({id, name, looks:{point: look}, version}) — and every page draws
///   the look the theme picked for it. With no theme on, every page
///   draws its classic look.
/// * The last choice is kept on the device so the first frame already
///   draws it, and returning to the foreground asks again
///   (themes_looks_sync.dart / themes_resume_refresh.dart of the file).
@immutable
class HappyThemePalette {
  const HappyThemePalette({
    required this.id,
    required this.name,
    required this.roles,
  });

  final String id;
  final String name;

  /// The palette roles exactly as the file names them
  /// (background, card, primary, nav_active, glow_1, ...).
  final Map<String, Color> roles;

  Color role(String key, Color fallback) => roles[key] ?? fallback;

  Color get background => role('background', Colors.white);
  Color get backgroundAlt => role('background_alt', background);
  Color get backgroundEnd => role('background_end', backgroundAlt);
  Color get card => role('card', background);
  Color get surfaceAlt => role('surface_alt', card);
  Color get field => role('field', surfaceAlt);
  Color get text => role('text', Colors.black);
  Color get textSecondary => role('text_secondary', text);
  Color get border => role('border', surfaceAlt);
  Color get borderStrong => role('border_strong', border);
  Color get header => role('header', background);
  Color get headerBand => role('header_band', header);
  Color get onHeader => role('on_header', text);
  Color get navBackground => role('nav_background', card);
  Color get navActive => role('nav_active', primary);
  Color get navInactive => role('nav_inactive', textSecondary);
  Color get primary => role('primary', text);
  Color get secondary => role('secondary', primary);
  Color get tertiary => role('tertiary', secondary);
  Color get onPrimary => role('on_primary', Colors.white);
  Color get icon => role('icon', text);
  Color get info => role('info', secondary);
  Color get onDark => role('on_dark', Colors.white);
  Color get backdropTop => role('backdrop_top', header);
  Color get backdropBottom => role('backdrop_bottom', background);
  Color get glow1 => role('glow_1', primary);
  Color get glow2 => role('glow_2', secondary);
  Color get glow3 => role('glow_3', tertiary);
  Color get primaryEdge => role('primary_edge', primary);
}

@immutable
class HappyTheme {
  const HappyTheme({
    required this.id,
    required this.name,
    required this.looks,
    required this.light,
    required this.dark,
  });
  final String id;
  final String name;
  final Map<String, String> looks;
  final HappyThemePalette light;
  final HappyThemePalette dark;
  String get mode => looks['themes.mode'] ?? 'follow';
  String look(String point, String fallback) => looks[point] ?? fallback;
}

const String happyOriginalThemeId = 'classic';

/// The sheet scene of the file (themes_sheet_scene.dart): ميكو is black
/// at 98%, 12dp top corners, clear barrier, no handle, no title bar;
/// عصري is near-black purple 15141C with 20dp top corners, the handle,
/// title bar and barrier are the base's. Classic is the base's own
/// dark sheet with a handle (القائمة الداكنة بمقبض).
@immutable
class HappySheetScene {
  const HappySheetScene({
    required this.surface,
    required this.radius,
    this.barrier,
    this.handle = true,
    this.header = true,
  });
  final Color surface;
  final double radius;
  final Color? barrier;
  final bool handle;
  final bool header;
}


const HappyThemePalette _theme_asri_light = HappyThemePalette(id: 'asri', name: 'عصري', roles: {'background': Color(0xFFF6F6F9), 'background_alt': Color(0xFFEFEFF4), 'background_end': Color(0xFFF3EEF6), 'card': Color(0xFFFFFFFF), 'surface_alt': Color(0xFFECECF2), 'field': Color(0xFFF1F1F6), 'text': Color(0xFF15141C), 'header': Color(0xFF15141C), 'header_band': Color(0xFF221F2E), 'nav_background': Color(0xFFFFFFFF), 'backdrop_top': Color(0xFF221F2E), 'backdrop_bottom': Color(0xFF15141C), 'icon': Color(0xFF15141C), 'text_secondary': Color(0xFF5E5C6B), 'border': Color(0xFFDEDDE6), 'border_strong': Color(0xFF888698), 'primary': Color(0xFFD6247A), 'secondary': Color(0xFF4F46E5), 'tertiary': Color(0xFFDD7010), 'on_primary': Color(0xFFFFFFFF), 'checkbox': Color(0xFFD6247A), 'checkbox_check': Color(0xFFFFFFFF), 'on_header': Color(0xFFFFFFFF), 'nav_active': Color(0xFFD6247A), 'nav_inactive': Color(0xFF767489), 'info': Color(0xFF4F46E5), 'message_read_tick': Color(0xFF89D7FC), 'on_dark': Color(0xFFF7F5FB), 'scrim': Color(0x6615141C), 'cover_glass': Color(0x5915141C), 'glow_1': Color(0xFFF0489A), 'glow_2': Color(0xFF6D63FF), 'glow_3': Color(0xFFF2994A), 'avatar_placeholder': Color(0xFFBDBDBF), 'avatar_initials_1': Color(0xFF952360), 'avatar_initials_2': Color(0xFF2A2395), 'avatar_initials_3': Color(0xFF955823), 'avatar_initials_4': Color(0xFF237695), 'avatar_initials_5': Color(0xFF862395), 'avatar_initials_6': Color(0xFF234D95), 'avatar_initials_7': Color(0xFF582395), 'avatar_initials_8': Color(0xFF1E7E64), 'shimmer_base': Color(0xFFE3E3E4), 'shimmer_highlight': Color(0xFFF6F6F6), 'primary_edge': Color(0xFFD6247A)});
const HappyThemePalette _theme_asri_dark = HappyThemePalette(id: 'asri', name: 'عصري', roles: {'background': Color(0xFF100F16), 'background_alt': Color(0xFF15141C), 'background_end': Color(0xFF1A1524), 'card': Color(0xFF1B1926), 'surface_alt': Color(0xFF242131), 'field': Color(0xFF242131), 'text': Color(0xFFF3F1F9), 'header': Color(0xFF15141C), 'header_band': Color(0xFF15141C), 'nav_background': Color(0xFF15141C), 'backdrop_top': Color(0xFF221F2E), 'backdrop_bottom': Color(0xFF15141C), 'icon': Color(0xFFF3F1F9), 'text_secondary': Color(0xFFADA9BF), 'border': Color(0xFF2E2B3D), 'border_strong': Color(0xFF7A7690), 'primary': Color(0xFFFF6FB0), 'secondary': Color(0xFFA5A0FF), 'tertiary': Color(0xFFF5B26B), 'on_primary': Color(0xFF0B1220), 'checkbox': Color(0xFFFF6FB0), 'checkbox_check': Color(0xFF0B1220), 'on_header': Color(0xFFFFFFFF), 'nav_active': Color(0xFFFF6FB0), 'nav_inactive': Color(0xFF9A96AF), 'info': Color(0xFFA5A0FF), 'message_read_tick': Color(0xFF0C4A6E), 'on_dark': Color(0xFFF7F5FB), 'scrim': Color(0x6615141C), 'cover_glass': Color(0x5915141C), 'glow_1': Color(0xFFF0489A), 'glow_2': Color(0xFF6D63FF), 'glow_3': Color(0xFFF2994A), 'avatar_placeholder': Color(0xFF575561), 'avatar_initials_1': Color(0xFF952360), 'avatar_initials_2': Color(0xFF2A2395), 'avatar_initials_3': Color(0xFF955823), 'avatar_initials_4': Color(0xFF237695), 'avatar_initials_5': Color(0xFF862395), 'avatar_initials_6': Color(0xFF234D95), 'avatar_initials_7': Color(0xFF582395), 'avatar_initials_8': Color(0xFF1E7E64), 'shimmer_base': Color(0xFF393744), 'shimmer_highlight': Color(0xFF4F4D59), 'primary_edge': Color(0xFFFF6FB0)});
const HappyThemePalette _theme_classic_light = HappyThemePalette(id: 'classic', name: 'كلاسيك', roles: {'background': Color(0xFFF6F8FC), 'background_alt': Color(0xFFEAF1F8), 'background_end': Color(0xFFEAF1F8), 'card': Color(0xFFFFFFFF), 'surface_alt': Color(0xFFEEF3F9), 'field': Color(0xFFEEF3F9), 'text': Color(0xFF0B1020), 'header': Color(0xFFFFFFFF), 'header_band': Color(0xFFFFFFFF), 'nav_background': Color(0xFFFFFFFF), 'backdrop_top': Color(0xFFF6F8FC), 'backdrop_bottom': Color(0xFFEAF1F8), 'icon': Color(0xFF0B1020), 'text_secondary': Color(0xFF64748B), 'border': Color(0xFFDCE5F0), 'border_strong': Color(0xFF94A3B8), 'primary': Color(0xFF047857), 'secondary': Color(0xFF1D4ED8), 'tertiary': Color(0xFF1D4ED8), 'on_primary': Color(0xFFFFFFFF), 'on_header': Color(0xFF0B1020), 'nav_active': Color(0xFF047857), 'nav_inactive': Color(0xFF64748B), 'info': Color(0xFF1D4ED8), 'on_dark': Color(0xFFFFFFFF), 'glow_1': Color(0xFF047857), 'glow_2': Color(0xFF1D4ED8), 'glow_3': Color(0xFF047857), 'primary_edge': Color(0xFF047857)});
const HappyThemePalette _theme_classic_dark = HappyThemePalette(id: 'classic', name: 'كلاسيك', roles: {'background': Color(0xFF0B1221), 'background_alt': Color(0xFF0E1830), 'background_end': Color(0xFF0E1830), 'card': Color(0xFF101B30), 'surface_alt': Color(0xFF16243E), 'field': Color(0xFF16243E), 'text': Color(0xFFF1F5F9), 'header': Color(0xFF0B1221), 'header_band': Color(0xFF0B1221), 'nav_background': Color(0xFF0B1221), 'backdrop_top': Color(0xFF0B1221), 'backdrop_bottom': Color(0xFF0E1830), 'icon': Color(0xFFF1F5F9), 'text_secondary': Color(0xFF94A3B8), 'border': Color(0xFF1F2A3D), 'border_strong': Color(0xFF475569), 'primary': Color(0xFF06A779), 'secondary': Color(0xFF60A5FA), 'tertiary': Color(0xFF60A5FA), 'on_primary': Color(0xFF052E1F), 'on_header': Color(0xFFF1F5F9), 'nav_active': Color(0xFF06A779), 'nav_inactive': Color(0xFF8A97AB), 'info': Color(0xFF60A5FA), 'on_dark': Color(0xFFFFFFFF), 'glow_1': Color(0xFF06A779), 'glow_2': Color(0xFF60A5FA), 'glow_3': Color(0xFF06A779), 'primary_edge': Color(0xFF06A779)});
const HappyThemePalette _theme_mico_light = HappyThemePalette(id: 'mico', name: 'ميكو', roles: {'background': Color(0xFFFFFFFF), 'background_alt': Color(0xFFF7F8FC), 'background_end': Color(0xFFFFFFFF), 'card': Color(0xFFFFFFFF), 'surface_alt': Color(0xFFF2F3FD), 'field': Color(0xFFFAFBFD), 'text': Color(0xFF1D2025), 'header': Color(0xFFDC67E9), 'header_band': Color(0xFF7FA7FF), 'nav_background': Color(0xFFFFFFFF), 'backdrop_top': Color(0xFF2A1458), 'backdrop_bottom': Color(0xFF100A1F), 'icon': Color(0xFF1D2025), 'text_secondary': Color(0xFF656565), 'border': Color(0xFFE6E8F0), 'border_strong': Color(0xFF878CA0), 'primary': Color(0xFF8132FF), 'secondary': Color(0xFFFF5785), 'tertiary': Color(0xFFF36A00), 'on_primary': Color(0xFFFFFFFF), 'checkbox': Color(0xFF8132FF), 'checkbox_check': Color(0xFFFFFFFF), 'on_header': Color(0xFFFFFFFF), 'nav_active': Color(0xFF000000), 'nav_inactive': Color(0xFF656565), 'info': Color(0xFF8132FF), 'message_read_tick': Color(0xFF7DD3FC), 'on_dark': Color(0xFFF7F4FF), 'scrim': Color(0x66100A1F), 'cover_glass': Color(0x59100A1F), 'glow_1': Color(0xFFDC67E9), 'glow_2': Color(0xFF7FA7FF), 'glow_3': Color(0xFFFFAC6C), 'avatar_placeholder': Color(0xFFC0C1C2), 'avatar_initials_1': Color(0xFF4F2791), 'avatar_initials_2': Color(0xFF91275C), 'avatar_initials_3': Color(0xFF274791), 'avatar_initials_4': Color(0xFF915127), 'avatar_initials_5': Color(0xFF7F2791), 'avatar_initials_6': Color(0xFF276E91), 'avatar_initials_7': Color(0xFF312791), 'avatar_initials_8': Color(0xFF227D6D), 'shimmer_base': Color(0xFFE4E4E5), 'shimmer_highlight': Color(0xFFF6F6F6), 'primary_edge': Color(0xFF8132FF)});
const HappyThemePalette _theme_mico_dark = HappyThemePalette(id: 'mico', name: 'ميكو', roles: {'background': Color(0xFF0E0A18), 'background_alt': Color(0xFF130E20), 'background_end': Color(0xFF160F26), 'card': Color(0xFF1A1430), 'surface_alt': Color(0xFF241C40), 'field': Color(0xFF241C40), 'text': Color(0xFFF3EFFF), 'header': Color(0xFFDC67E9), 'header_band': Color(0xFF7FA7FF), 'nav_background': Color(0xFF130E20), 'backdrop_top': Color(0xFF2A1458), 'backdrop_bottom': Color(0xFF100A1F), 'icon': Color(0xFFF3EFFF), 'text_secondary': Color(0xFFB3ABCB), 'border': Color(0xFF2E2550), 'border_strong': Color(0xFF7C74A0), 'primary': Color(0xFFB79BFF), 'secondary': Color(0xFFFF8FAE), 'tertiary': Color(0xFFFFB884), 'on_primary': Color(0xFF0B1220), 'checkbox': Color(0xFFB79BFF), 'checkbox_check': Color(0xFF0B1220), 'on_header': Color(0xFFFFFFFF), 'nav_active': Color(0xFFFFFFFF), 'nav_inactive': Color(0xFFA39BBB), 'info': Color(0xFFB79BFF), 'message_read_tick': Color(0xFF0C4A6E), 'on_dark': Color(0xFFF7F4FF), 'scrim': Color(0x66100A1F), 'cover_glass': Color(0x59100A1F), 'glow_1': Color(0xFFDC67E9), 'glow_2': Color(0xFF7FA7FF), 'glow_3': Color(0xFFFFAC6C), 'avatar_placeholder': Color(0xFF57516A), 'avatar_initials_1': Color(0xFF4F2791), 'avatar_initials_2': Color(0xFF91275C), 'avatar_initials_3': Color(0xFF274791), 'avatar_initials_4': Color(0xFF915127), 'avatar_initials_5': Color(0xFF7F2791), 'avatar_initials_6': Color(0xFF276E91), 'avatar_initials_7': Color(0xFF312791), 'avatar_initials_8': Color(0xFF227D6D), 'shimmer_base': Color(0xFF38334D), 'shimmer_highlight': Color(0xFF4E4962), 'primary_edge': Color(0xFFB79BFF)});
const HappyThemePalette _theme_naqi_light = HappyThemePalette(id: 'naqi', name: 'نقي', roles: {'background': Color(0xFFFFFFFF), 'background_alt': Color(0xFFF4F8F8), 'background_end': Color(0xFFEAF6F5), 'card': Color(0xFFFFFFFF), 'surface_alt': Color(0xFFEEF4F4), 'field': Color(0xFFF4F8F8), 'text': Color(0xFF10201F), 'header': Color(0xFFFFFFFF), 'header_band': Color(0xFFEAF6F5), 'nav_background': Color(0xFFFFFFFF), 'backdrop_top': Color(0xFF0F3B3A), 'backdrop_bottom': Color(0xFF0A2625), 'icon': Color(0xFF10201F), 'text_secondary': Color(0xFF5B6B6A), 'border': Color(0xFFDCE6E5), 'border_strong': Color(0xFF7E8F8E), 'primary': Color(0xFF0A7C76), 'secondary': Color(0xFF2B7FD9), 'tertiary': Color(0xFF32A776), 'on_primary': Color(0xFFFFFFFF), 'checkbox': Color(0xFF0A7C76), 'checkbox_check': Color(0xFFFFFFFF), 'on_header': Color(0xFF10201F), 'nav_active': Color(0xFF0A7C76), 'nav_inactive': Color(0xFF6A7978), 'info': Color(0xFF2370C3), 'message_read_tick': Color(0xFF7BD3FA), 'on_dark': Color(0xFFF2FBFA), 'scrim': Color(0x660A2625), 'cover_glass': Color(0x590A2625), 'glow_1': Color(0xFF19B5AC), 'glow_2': Color(0xFF4C9BEA), 'glow_3': Color(0xFF5AD0A0), 'avatar_placeholder': Color(0xFFBCC1C0), 'avatar_initials_1': Color(0xFF227F79), 'avatar_initials_2': Color(0xFF275891), 'avatar_initials_3': Color(0xFF238152), 'avatar_initials_4': Color(0xFF4E2791), 'avatar_initials_5': Color(0xFF277591), 'avatar_initials_6': Color(0xFF273591), 'avatar_initials_7': Color(0xFF238330), 'avatar_initials_8': Color(0xFF7F2791), 'shimmer_base': Color(0xFFE2E4E4), 'shimmer_highlight': Color(0xFFF5F6F6), 'primary_edge': Color(0xFF0A7C76)});
const HappyThemePalette _theme_naqi_dark = HappyThemePalette(id: 'naqi', name: 'نقي', roles: {'background': Color(0xFF0B1415), 'background_alt': Color(0xFF0E191A), 'background_end': Color(0xFF0D1F20), 'card': Color(0xFF132021), 'surface_alt': Color(0xFF1A2A2B), 'field': Color(0xFF1A2A2B), 'text': Color(0xFFE9F5F4), 'header': Color(0xFF0B1415), 'header_band': Color(0xFF0B1415), 'nav_background': Color(0xFF0E191A), 'backdrop_top': Color(0xFF0F3B3A), 'backdrop_bottom': Color(0xFF0A2625), 'icon': Color(0xFFE9F5F4), 'text_secondary': Color(0xFFA3B5B4), 'border': Color(0xFF26393A), 'border_strong': Color(0xFF6F8483), 'primary': Color(0xFF3ED6CC), 'secondary': Color(0xFF7CB8F5), 'tertiary': Color(0xFF5AD0A0), 'on_primary': Color(0xFF0B1220), 'checkbox': Color(0xFF3ED6CC), 'checkbox_check': Color(0xFF0B1220), 'on_header': Color(0xFFFFFFFF), 'nav_active': Color(0xFF3ED6CC), 'nav_inactive': Color(0xFF8FA3A2), 'info': Color(0xFF7CB8F5), 'message_read_tick': Color(0xFF0C4A6E), 'on_dark': Color(0xFFF2FBFA), 'scrim': Color(0x660A2625), 'cover_glass': Color(0x590A2625), 'glow_1': Color(0xFF19B5AC), 'glow_2': Color(0xFF4C9BEA), 'glow_3': Color(0xFF5AD0A0), 'avatar_placeholder': Color(0xFF4F5C5C), 'avatar_initials_1': Color(0xFF227F79), 'avatar_initials_2': Color(0xFF275891), 'avatar_initials_3': Color(0xFF238152), 'avatar_initials_4': Color(0xFF4E2791), 'avatar_initials_5': Color(0xFF277591), 'avatar_initials_6': Color(0xFF273591), 'avatar_initials_7': Color(0xFF238330), 'avatar_initials_8': Color(0xFF7F2791), 'shimmer_base': Color(0xFF313E3F), 'shimmer_highlight': Color(0xFF465354), 'primary_edge': Color(0xFF3ED6CC)});
const HappyThemePalette _theme_nuo_light = HappyThemePalette(id: 'nuo', name: 'Naddy Star', roles: {'background': Color(0xFFF6EBFF), 'background_alt': Color(0xFFEDE2F6), 'background_end': Color(0xFFF6EBFF), 'card': Color(0xFFFFFFFF), 'surface_alt': Color(0xFFEDE2F6), 'field': Color(0xFFFBF6FF), 'text': Color(0xFF190626), 'header': Color(0xFF8C34D8), 'header_band': Color(0xFF7A00B3), 'nav_background': Color(0xFF7A00B3), 'backdrop_top': Color(0xFF3A1A5E), 'backdrop_bottom': Color(0xFF12071F), 'icon': Color(0xFF190626), 'text_secondary': Color(0xFF5A4470), 'border': Color(0xFFE2D3F0), 'border_strong': Color(0xFF907AA8), 'primary': Color(0xFF8A12D0), 'secondary': Color(0xFFFFD814), 'tertiary': Color(0xFFE040A8), 'on_primary': Color(0xFFFFFFFF), 'checkbox': Color(0xFF8A12D0), 'checkbox_check': Color(0xFFFFFFFF), 'on_header': Color(0xFFFFFFFF), 'nav_active': Color(0xFFFFD814), 'nav_inactive': Color(0xFFFFFFFF), 'info': Color(0xFF8A12D0), 'message_read_tick': Color(0xFFFFD814), 'on_dark': Color(0xFFFBF5FF), 'scrim': Color(0x6612071F), 'cover_glass': Color(0x5912071F), 'glow_1': Color(0xFFA618EE), 'glow_2': Color(0xFFFFD814), 'glow_3': Color(0xFFE040A8), 'avatar_placeholder': Color(0xFFBFB9C2), 'avatar_initials_1': Color(0xFF5F2791), 'avatar_initials_2': Color(0xFF91277F), 'avatar_initials_3': Color(0xFF352791), 'avatar_initials_4': Color(0xFF276E91), 'avatar_initials_5': Color(0xFF7F2791), 'avatar_initials_6': Color(0xFF273F91), 'avatar_initials_7': Color(0xFF91275C), 'avatar_initials_8': Color(0xFF227F6F), 'shimmer_base': Color(0xFFE3E1E5), 'shimmer_highlight': Color(0xFFF6F5F6), 'primary_edge': Color(0xFF8A12D0)});
const HappyThemePalette _theme_nuo_dark = HappyThemePalette(id: 'nuo', name: 'Naddy Star', roles: {'background': Color(0xFF12071F), 'background_alt': Color(0xFF180A2A), 'background_end': Color(0xFF1A0B30), 'card': Color(0xFF20123A), 'surface_alt': Color(0xFF2B1A4C), 'field': Color(0xFF2B1A4C), 'text': Color(0xFFF5EEFF), 'header': Color(0xFF8C34D8), 'header_band': Color(0xFF3A1A5E), 'nav_background': Color(0xFF2B0A4A), 'backdrop_top': Color(0xFF3A1A5E), 'backdrop_bottom': Color(0xFF12071F), 'icon': Color(0xFFF5EEFF), 'text_secondary': Color(0xFFB9A9D6), 'border': Color(0xFF3A2562), 'border_strong': Color(0xFF8672A8), 'primary': Color(0xFFD9A6FF), 'secondary': Color(0xFFFFD814), 'tertiary': Color(0xFFF27CC4), 'on_primary': Color(0xFF0B1220), 'checkbox': Color(0xFFD9A6FF), 'checkbox_check': Color(0xFF0B1220), 'on_header': Color(0xFFFFFFFF), 'nav_active': Color(0xFFFFD814), 'nav_inactive': Color(0xFFFFFFFF), 'info': Color(0xFFD9A6FF), 'message_read_tick': Color(0xFF3A1A5E), 'on_dark': Color(0xFFFBF5FF), 'scrim': Color(0x6612071F), 'cover_glass': Color(0x5912071F), 'glow_1': Color(0xFFA618EE), 'glow_2': Color(0xFFFFD814), 'glow_3': Color(0xFFE040A8), 'avatar_placeholder': Color(0xFF5C5071), 'avatar_initials_1': Color(0xFF5F2791), 'avatar_initials_2': Color(0xFF91277F), 'avatar_initials_3': Color(0xFF352791), 'avatar_initials_4': Color(0xFF276E91), 'avatar_initials_5': Color(0xFF7F2791), 'avatar_initials_6': Color(0xFF273F91), 'avatar_initials_7': Color(0xFF91275C), 'avatar_initials_8': Color(0xFF227F6F), 'shimmer_base': Color(0xFF3E3156), 'shimmer_highlight': Color(0xFF534769), 'primary_edge': Color(0xFFD9A6FF)});
const HappyThemePalette _theme_snapy_light = HappyThemePalette(id: 'snapy', name: 'V-One', roles: {'background': Color(0xFFF7F7F7), 'background_alt': Color(0xFFFFF7E8), 'background_end': Color(0xFFF7F7F7), 'card': Color(0xFFFFFFFF), 'surface_alt': Color(0xFFFFF2DC), 'field': Color(0xFFFFFCF6), 'text': Color(0xFF333333), 'header': Color(0xFFFFE3AF), 'header_band': Color(0xFFFFF7E8), 'nav_background': Color(0xFFFFFFFF), 'backdrop_top': Color(0xFF4A3410), 'backdrop_bottom': Color(0xFF1A140D), 'icon': Color(0xFF333333), 'text_secondary': Color(0xFF6B6B6B), 'border': Color(0xFFEDE6D8), 'border_strong': Color(0xFF978B78), 'primary': Color(0xFFE5A44F), 'secondary': Color(0xFF8A4B00), 'tertiary': Color(0xFFE76658), 'on_primary': Color(0xFF3A2400), 'checkbox': Color(0xFFE5A44F), 'checkbox_check': Color(0xFF3A2400), 'on_header': Color(0xFF795200), 'nav_active': Color(0xFFAB6600), 'nav_inactive': Color(0xFF757582), 'info': Color(0xFF8A4B00), 'message_read_tick': Color(0xFF8A4B00), 'on_dark': Color(0xFFFFF3DD), 'scrim': Color(0x661A140D), 'cover_glass': Color(0x591A140D), 'glow_1': Color(0xFFE5A44F), 'glow_2': Color(0xFFFFD4C5), 'glow_3': Color(0xFFFFE3AF), 'avatar_placeholder': Color(0xFFC6C6C6), 'avatar_initials_1': Color(0xFF916327), 'avatar_initials_2': Color(0xFF914E27), 'avatar_initials_3': Color(0xFF816E23), 'avatar_initials_4': Color(0xFF276E91), 'avatar_initials_5': Color(0xFF915827), 'avatar_initials_6': Color(0xFF4E2791), 'avatar_initials_7': Color(0xFF896B25), 'avatar_initials_8': Color(0xFF227D5F), 'shimmer_base': Color(0xFFE7E7E7), 'shimmer_highlight': Color(0xFFF7F7F7), 'primary_edge': Color(0xFFC77E1D)});
const HappyThemePalette _theme_snapy_dark = HappyThemePalette(id: 'snapy', name: 'V-One', roles: {'background': Color(0xFF1A140D), 'background_alt': Color(0xFF201810), 'background_end': Color(0xFF1A140D), 'card': Color(0xFF2A2117), 'surface_alt': Color(0xFF342A1D), 'field': Color(0xFF342A1D), 'text': Color(0xFFFFF3DD), 'header': Color(0xFF4A3410), 'header_band': Color(0xFF1A140D), 'nav_background': Color(0xFF2A2117), 'backdrop_top': Color(0xFF4A3410), 'backdrop_bottom': Color(0xFF1A140D), 'icon': Color(0xFFFFF3DD), 'text_secondary': Color(0xFFC9B99C), 'border': Color(0xFF3D3122), 'border_strong': Color(0xFF8C7D66), 'primary': Color(0xFFE5A44F), 'secondary': Color(0xFFFFB95C), 'tertiary': Color(0xFFF2A093), 'on_primary': Color(0xFF3A2400), 'checkbox': Color(0xFFE5A44F), 'checkbox_check': Color(0xFF3A2400), 'on_header': Color(0xFFFFE3AF), 'nav_active': Color(0xFFE5A44F), 'nav_inactive': Color(0xFF9A8F80), 'info': Color(0xFFFFB95C), 'message_read_tick': Color(0xFF3A2400), 'on_dark': Color(0xFFFFF3DD), 'scrim': Color(0x661A140D), 'cover_glass': Color(0x591A140D), 'glow_1': Color(0xFFE5A44F), 'glow_2': Color(0xFFFFD4C5), 'glow_3': Color(0xFFFFE3AF), 'avatar_placeholder': Color(0xFF665C4E), 'avatar_initials_1': Color(0xFF916327), 'avatar_initials_2': Color(0xFF914E27), 'avatar_initials_3': Color(0xFF816E23), 'avatar_initials_4': Color(0xFF276E91), 'avatar_initials_5': Color(0xFF915827), 'avatar_initials_6': Color(0xFF4E2791), 'avatar_initials_7': Color(0xFF896B25), 'avatar_initials_8': Color(0xFF227D5F), 'shimmer_base': Color(0xFF483E33), 'shimmer_highlight': Color(0xFF5D5347), 'primary_edge': Color(0xFFE5A44F)});
const HappyThemePalette _theme_zujaji_light = HappyThemePalette(id: 'zujaji', name: 'زجاجي', roles: {'background': Color(0xFFEEF3FD), 'background_alt': Color(0xFFE4ECFB), 'background_end': Color(0xFFF1E9FB), 'card': Color(0xFFFFFFFF), 'surface_alt': Color(0xFFE1E8F8), 'field': Color(0xFFF5F8FE), 'text': Color(0xFF101736), 'header': Color(0xFFEEF3FD), 'header_band': Color(0xFFDCE7FC), 'nav_background': Color(0xFFFFFFFF), 'backdrop_top': Color(0xFF2A2550), 'backdrop_bottom': Color(0xFF14102C), 'icon': Color(0xFF101736), 'text_secondary': Color(0xFF55608A), 'border': Color(0xFFD3DCF2), 'border_strong': Color(0xFF7683AC), 'primary': Color(0xFF2B5BE8), 'secondary': Color(0xFF0E94B5), 'tertiary': Color(0xFF8A5CF6), 'on_primary': Color(0xFFFFFFFF), 'checkbox': Color(0xFF2B5BE8), 'checkbox_check': Color(0xFFFFFFFF), 'on_header': Color(0xFF101736), 'nav_active': Color(0xFF2B5BE8), 'nav_inactive': Color(0xFF6975A0), 'info': Color(0xFF0B718A), 'message_read_tick': Color(0xFF67E8F9), 'on_dark': Color(0xFFF3F6FF), 'scrim': Color(0x6614102C), 'cover_glass': Color(0x5914102C), 'glow_1': Color(0xFF4C7DFF), 'glow_2': Color(0xFF22C3E6), 'glow_3': Color(0xFFA78BFA), 'avatar_placeholder': Color(0xFFBCBEC7), 'avatar_initials_1': Color(0xFF274391), 'avatar_initials_2': Color(0xFF267B8D), 'avatar_initials_3': Color(0xFF4E2791), 'avatar_initials_4': Color(0xFF227F60), 'avatar_initials_5': Color(0xFF276391), 'avatar_initials_6': Color(0xFF2E2791), 'avatar_initials_7': Color(0xFF782791), 'avatar_initials_8': Color(0xFF227D73), 'shimmer_base': Color(0xFFE2E3E7), 'shimmer_highlight': Color(0xFFF5F6F7), 'primary_edge': Color(0xFF2B5BE8)});
const HappyThemePalette _theme_zujaji_dark = HappyThemePalette(id: 'zujaji', name: 'زجاجي', roles: {'background': Color(0xFF0E0C22), 'background_alt': Color(0xFF14102C), 'background_end': Color(0xFF1B1238), 'card': Color(0xFF1C1840), 'surface_alt': Color(0xFF2A2550), 'field': Color(0xFF2A2550), 'text': Color(0xFFEEF1FF), 'header': Color(0xFF0E0C22), 'header_band': Color(0xFF14102C), 'nav_background': Color(0xFF14102C), 'backdrop_top': Color(0xFF2A2550), 'backdrop_bottom': Color(0xFF14102C), 'icon': Color(0xFFEEF1FF), 'text_secondary': Color(0xFFAEB4DA), 'border': Color(0xFF34306A), 'border_strong': Color(0xFF7E82B5), 'primary': Color(0xFF8FB0FF), 'secondary': Color(0xFF67DDF2), 'tertiary': Color(0xFFB9A2FF), 'on_primary': Color(0xFF0B1220), 'checkbox': Color(0xFF8FB0FF), 'checkbox_check': Color(0xFF0B1220), 'on_header': Color(0xFFFFFFFF), 'nav_active': Color(0xFF8FB0FF), 'nav_inactive': Color(0xFF9AA0CC), 'info': Color(0xFF67DDF2), 'message_read_tick': Color(0xFF0C4A6E), 'on_dark': Color(0xFFF3F6FF), 'scrim': Color(0x6614102C), 'cover_glass': Color(0x5914102C), 'glow_1': Color(0xFF4C7DFF), 'glow_2': Color(0xFF22C3E6), 'glow_3': Color(0xFFA78BFA), 'avatar_placeholder': Color(0xFF575575), 'avatar_initials_1': Color(0xFF274391), 'avatar_initials_2': Color(0xFF267B8D), 'avatar_initials_3': Color(0xFF4E2791), 'avatar_initials_4': Color(0xFF227F60), 'avatar_initials_5': Color(0xFF276391), 'avatar_initials_6': Color(0xFF2E2791), 'avatar_initials_7': Color(0xFF782791), 'avatar_initials_8': Color(0xFF227D73), 'shimmer_base': Color(0xFF39365B), 'shimmer_highlight': Color(0xFF4E4C6E), 'primary_edge': Color(0xFF8FB0FF)});

/// The seven ready-made templates, name + looks verbatim from
/// server/Resources/presets/*.json of themes-1.18.5.zip.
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
/// layout.shell, profile.me, voice_rooms.home, voice_rooms.card,
/// voice_rooms.header, voice_rooms.top_bar, voice_rooms.comments,
/// voice_rooms.bottom_bar, gifts.sheet, auth.welcome, auth.login,
/// ranking.board, sheet.scene, themes.palette, themes.mode, ...),
/// exactly as the theme picked it. [HL.revision] changes on every
/// apply so the whole app redraws in the new look at once — choosing
/// كلاسيك (empty looks) returns every page to its own classic look.
class RoomStageStyle {
  const RoomStageStyle({
    this.capsuleFill,
    this.capsuleBorder,
    this.circleFill,
    this.commentFill,
    this.commentBorder,
    this.commentRadius = 16,
    this.commentMaxFactor = 0.78,
    this.nameInk,
  });
  final Color? capsuleFill;
  final Color? capsuleBorder;
  final Color? circleFill;
  final Color? commentFill;
  final Color? commentBorder;
  final double commentRadius;
  final double commentMaxFactor;
  final Color? nameInk;
}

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
  static final ValueNotifier<String> themeId =
      ValueNotifier<String>(happyOriginalThemeId);

  /// The active theme's looks (point -> look), as saved by the admin.
  static final ValueNotifier<Map<String, String>> looks =
      ValueNotifier<Map<String, String>>(const {});

  /// The active theme's uploaded files (header_image / navbar_image):
  /// ملف الهيدر وملف الشريط السفلي of the file, they come and go
  /// with the theme.
  static final ValueNotifier<Map<String, String>> images =
      ValueNotifier<Map<String, String>>(const {});
  static final ValueNotifier<Brightness> brightness =
      ValueNotifier<Brightness>(Brightness.light);

  /// Bumped on every apply; the app root listens and redraws whole.
  static final ValueNotifier<int> revision = ValueNotifier<int>(0);
  static final Map<int, Color> _cache = <int, Color>{};
  static Timer? _poll;
  static bool _asking = false;

  static HappyTheme get theme {
    final paletteKey = looks.value['themes.palette'] ?? themeId.value;
    for (final t in happyThemes) {
      if (t.id == paletteKey) return t;
    }
    return happyThemes.firstWhere((t) => t.id == happyOriginalThemeId);
  }

  /// A named theme keeps its own fixed colours; كلاسيك (no palette
  /// look) wears the panel colours. themes.mode=light (Naddy Star,
  /// V-One) keeps the light palette until the user picks dark.
  static bool get hasFixedPalette =>
      looks.value.containsKey('themes.palette') &&
      looks.value['themes.palette'] != 'classic';

  static HappyThemePalette get palette =>
      brightness.value == Brightness.dark && looks.value['themes.mode'] != 'light'
          ? theme.dark
          : theme.light;

  static bool get isOriginal => !hasFixedPalette && looks.value.isEmpty;

  /// The look the active theme picked for [point], or [fallback] (the
  /// page's own classic look) when the theme left it on the default.
  static String look(String point, [String fallback = 'classic']) =>
      looks.value[point] ?? fallback;

  static String? get headerImage => images.value['header_image'];
  static String? get navbarImage => images.value['navbar_image'];

  /// sheet.scene of the active theme, specs verbatim from the file.
  static HappySheetScene get sheetScene {
    switch (look('sheet.scene')) {
      case 'mico':
        return const HappySheetScene(
          surface: Color(0xFA020101),
          radius: 12,
          barrier: Color(0x00000000),
          handle: false,
          header: false,
        );
      case 'asri':
        return const HappySheetScene(surface: Color(0xFF15141C), radius: 20);
      default:
        return HappySheetScene(surface: palette.card, radius: 20);
    }
  }

  /// Inside-room stage style of voice rooms 1.5.249, verbatim from
  /// its stage style files: asri capsule of shadow 45% with accent
  /// line and comment bubbles shadow 28% radius 12 max 75%; mico
  /// dark see-through 35% capsule/circles 44, comments radius 14,
  /// bottom bar 56 with gift plate 41; naqi no capsule, comment
  /// boxes shadow 45% radius 8 max 67%, gift circle 48 rising 6;
  /// zujaji glass capsule (scrim 70%, white line 28%), comments
  /// glass radius 16 max 64%, floating glass bottom bar 56.
  /// classic: the room's own default shapes.
  static RoomStageStyle get roomStage {
    switch (look('voice_rooms.top_bar')) {
      case 'asri':
        return RoomStageStyle(
          capsuleFill: Colors.black.withValues(alpha: 0.45),
          capsuleBorder: palette.primary,
          circleFill: null,
          commentFill: Colors.black.withValues(alpha: 0.28),
          commentRadius: 12,
          commentMaxFactor: 0.75,
          nameInk: palette.primary,
        );
      case 'mico':
        return RoomStageStyle(
          capsuleFill: Colors.black.withValues(alpha: 0.35),
          circleFill: Colors.black.withValues(alpha: 0.35),
          commentFill: Colors.black.withValues(alpha: 0.35),
          commentRadius: 14,
        );
      case 'naqi':
        return RoomStageStyle(
          capsuleFill: null,
          circleFill: null,
          commentFill: Colors.black.withValues(alpha: 0.45),
          commentRadius: 8,
          commentMaxFactor: 0.67,
          nameInk: palette.primary,
        );
      case 'zujaji':
        return RoomStageStyle(
          capsuleFill: Colors.black.withValues(alpha: 0.70),
          capsuleBorder: Colors.white.withValues(alpha: 0.28),
          circleFill: null,
          commentFill: Colors.black.withValues(alpha: 0.70),
          commentBorder: Colors.white.withValues(alpha: 0.28),
          commentRadius: 16,
          commentMaxFactor: 0.64,
        );
      default:
        return const RoomStageStyle();
    }
  }

  static void _apply(String id, Map<String, String> nextLooks,
      Map<String, String> nextImages) {
    const legacy = {
      'happy_live': 'classic',
      'appgo_light': 'classic',
      'appgo_dark': 'classic'
    };
    final known = happyThemes.any((t) => t.id == id)
        ? id
        : (legacy[id] ?? happyOriginalThemeId);
    _cache.clear();
    looks.value = nextLooks;
    images.value = nextImages;
    themeId.value = known;
    revision.value++;
  }

  /// Applies a theme by its template key with the template's own looks
  /// (the gallery's «اعمل ثيم منه» in the file). Used by tests/preview.
  static void applyTemplate(String id) {
    for (final t in happyThemes) {
      if (t.id == id) {
        _apply(t.id, Map<String, String>.from(t.looks), const {});
        return;
      }
    }
    _apply(happyOriginalThemeId, const {}, const {});
  }

  static Map<String, String> _stringMap(Object? value) {
    if (value is! Map) return const {};
    return {
      for (final e in value.entries)
        if (e.key is String && e.value is String)
          e.key as String: e.value as String,
    };
  }

  /// Applies the last theme saved on this device at once, then asks the
  /// server for the active one (never blocks the app for long), and
  /// keeps asking while the app is open so a theme the admin turns on
  /// in the dashboard reaches the open app and redraws it whole —
  /// the web form of the file's resume refresh.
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
          savedLooks =
              _stringMap(jsonDecode(prefs.getString(_looksKey) ?? '{}'));
          savedImages =
              _stringMap(jsonDecode(prefs.getString(_imagesKey) ?? '{}'));
        } catch (_) {}
        _apply(saved, savedLooks, savedImages);
      }
    } catch (_) {}
    await refresh();
    _poll?.cancel();
    _poll = Timer.periodic(const Duration(seconds: 20), (_) => refresh());
  }

  /// Asks the server for the active theme and applies it.
  static Future<void> refresh() async {
    if (_asking) return;
    _asking = true;
    try {
      final response = await http
          .get(Uri.parse('$_apiBase/app/theme'))
          .timeout(const Duration(milliseconds: 2500));
      if (response.statusCode == 200) {
        final body = jsonDecode(response.body);
        final theme = body is Map ? body['theme'] : null;
        if (theme is Map) {
          final id = theme['themeId'] ?? theme['template'] ?? theme['id'];
          if (id is String && id.isNotEmpty) {
            final nextLooks = _stringMap(theme['looks']);
            final nextImages = _stringMap(theme['images']);
            final changed = id != themeId.value ||
                jsonEncode(nextLooks) != jsonEncode(looks.value) ||
                jsonEncode(nextImages) != jsonEncode(images.value);
            if (changed) {
              _apply(id, nextLooks, nextImages);
              final prefs = await SharedPreferences.getInstance();
              await prefs.setString(_prefsKey, themeId.value);
              await prefs.setString(_looksKey, jsonEncode(looks.value));
              await prefs.setString(_imagesKey, jsonEncode(images.value));
            }
          }
        }
      }
    } catch (_) {
      // Offline or server busy: keep the saved (or classic) look.
    } finally {
      _asking = false;
    }
  }

  /// Maps one of the app's design colours onto the active theme's
  /// fixed palette. With كلاسيك (no fixed palette) the colour is the
  /// page's own classic colour, untouched — every page draws its own
  /// look, exactly as the file says.
  static Color c(int argb) {
    if (!hasFixedPalette) return Color(argb);
    final p = palette;
    return _cache.putIfAbsent(argb, () => _map(Color(argb), p));
  }

  static Color _map(Color color, HappyThemePalette p) {
    final hsl = HSLColor.fromColor(color);
    final alpha = color.a;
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
        return base.withValues(alpha: alpha);
      }
      final bg = HSLColor.fromColor(p.background);
      final card = HSLColor.fromColor(p.card);
      final lightness = (bg.lightness + (l - 0.045) * 1.05).clamp(0.02, 0.4);
      return HSLColor.fromAHSL(alpha, card.hue, card.saturation, lightness)
          .toColor();
    }
    // Near-white page text -> dark text on a light theme.
    if (lightTheme && l >= 0.82 && s <= 0.45) {
      return (l >= 0.93 ? p.text : p.textSecondary).withValues(alpha: alpha);
    }

    return color;
  }

  // Role colours for widgets drawn straight from the theme.
  static Color get background => palette.background;
  static Color get backgroundAlt => palette.backgroundAlt;
  static Color get backgroundEnd => palette.backgroundEnd;
  static Color get header => palette.header;
  static Color get headerBand => palette.headerBand;
  static Color get onHeader => palette.onHeader;
  static Color get card => palette.card;
  static Color get surfaceAlt => palette.surfaceAlt;
  static Color get field => palette.field;
  static Color get text => palette.text;
  static Color get textSecondary => palette.textSecondary;
  static Color get faint => palette.textSecondary.withValues(alpha: 0.7);
  static Color get border => palette.border;
  static Color get borderStrong => palette.borderStrong;
  static Color get primary => palette.primary;
  static Color get secondary => palette.secondary;
  static Color get tertiary => palette.tertiary;
  static Color get onPrimary => palette.onPrimary;
  static Color get icon => palette.icon;
  static Color get navBackground => palette.navBackground;
  static Color get navActive => palette.navActive;
  static Color get navInactive => palette.navInactive;
  static Color get glow1 => palette.glow1;
  static Color get glow2 => palette.glow2;
  static Color get glow3 => palette.glow3;

  /// Material defaults (scaffolds, sheets, dialogs, fields, buttons)
  /// for the active theme, from its palette roles.
  static ThemeData themeData(ThemeData base) {
    final p = palette;
    final dark = HSLColor.fromColor(p.background).lightness <= 0.5;
    final scheme = base.colorScheme.copyWith(
      brightness: dark ? Brightness.dark : Brightness.light,
      primary: p.primary,
      onPrimary: p.onPrimary,
      secondary: p.secondary,
      onSecondary: p.onPrimary,
      tertiary: p.tertiary,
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
      appBarTheme: base.appBarTheme.copyWith(
          backgroundColor: p.header,
          foregroundColor: p.onHeader,
          surfaceTintColor: Colors.transparent),
      bottomSheetTheme: base.bottomSheetTheme.copyWith(
          backgroundColor: sheetScene.surface,
          surfaceTintColor: Colors.transparent,
          shape: RoundedRectangleBorder(
              borderRadius:
                  BorderRadius.vertical(top: Radius.circular(sheetScene.radius)))),
      dialogTheme: base.dialogTheme.copyWith(
          backgroundColor: p.card, surfaceTintColor: Colors.transparent),
      progressIndicatorTheme: ProgressIndicatorThemeData(color: p.primary),
      textSelectionTheme: TextSelectionThemeData(
          cursorColor: p.primary, selectionHandleColor: p.primary),
    );
  }
}

/// The header of the active theme, drawn at the top of a page: the
/// uploaded ملف الهيدر when the admin set one, else the theme's own
/// header art (ميكو / Naddy Star bring theirs in the file), else the
/// palette header gradient. The ink follows the palette.
class ThemeHeader extends StatelessWidget {
  const ThemeHeader({super.key, required this.child, this.height});
  final Widget child;
  final double? height;

  @override
  Widget build(BuildContext context) {
    final p = HL.palette;
    final image = HL.headerImage;
    return Container(
      height: height,
      decoration: BoxDecoration(
        gradient: LinearGradient(
          begin: Alignment.topCenter,
          end: Alignment.bottomCenter,
          colors: [p.header, p.headerBand, p.backgroundEnd],
        ),
        image: image == null
            ? null
            : DecorationImage(image: NetworkImage(image), fit: BoxFit.cover),
      ),
      child: child,
    );
  }
}


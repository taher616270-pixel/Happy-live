import 'dart:async';
import 'dart:convert';
import 'dart:ui' show ImageFilter;

import 'package:flutter/material.dart';
import 'package:flutter/scheduler.dart';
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
/// Inside-room stage style, verbatim from voice_rooms 1.5.249
/// (room_stage_looks.dart + home_looks/{asri,mico,naqi,nuo,zujaji}/
/// *_stage_styles.dart, room_controls_looks.dart,
/// room_visitors_looks.dart, room_layout_looks.dart). The seats are
/// the mode's; the top bar, the comments, the bottom bar and the
/// gift box are the theme's. classic is never registered: the room
/// draws as it always did. V-One (snapy) has no reference room: it
/// is made like the Naqi room, reading the V-One palette.
class RoomStageStyle {
  const RoomStageStyle({
    this.topLook = 'classic',
    this.commentsLook = 'classic',
    this.bottomLook = 'classic',
    this.capsuleFill,
    this.capsuleBorder,
    this.capsuleGlass = false,
    this.glassBlur = 0,
    this.circleFill,
    this.circleSize = 36,
    this.topInk,
    this.inkHalo = false,
    this.compactTop = false,
    this.exitsDirectly = false,
    this.commentFill,
    this.commentBorder,
    this.commentRadius = 16,
    this.commentMaxFactor = 0.78,
    this.nameInk,
    this.systemInk,
    this.tabsFill,
    this.tabUnderline,
    this.barHeight = 52,
    this.fieldWidth = 156,
    this.fieldHeight = 36,
    this.fieldFill,
    this.fieldBorder,
    this.fieldInk,
    this.giftFill,
    this.giftSize = 48,
    this.giftLift = 6,
    this.barGlass = false,
    this.barMargin = 12,
    this.compactBottom = false,
    this.pictureIcons = false,
    this.visitorsPill = false,
    this.seatScale = 1,
    this.seatNameStep = 0,
    this.visitorsOnChairs = false,
    required this.accent,
  });
  final String topLook;
  final String commentsLook;
  final String bottomLook;
  // voice_rooms.top_bar: capsule the picture/name/ID sit in (null =
  // no capsule, straight on the room) and circles behind share/exit
  // (null = icon alone in a touch box of at least 44).
  final Color? capsuleFill;
  final Color? capsuleBorder;
  final bool capsuleGlass;
  // zujaji glass: blur 14 of what is behind it (room_glass_blur.dart:
  // off for the rest of the stay on a phone that cannot keep up).
  final double glassBlur;
  final Color? circleFill;
  final double circleSize;
  final Color? topInk;
  final bool inkHalo;
  final bool compactTop;
  final bool exitsDirectly;
  // voice_rooms.comments
  final Color? commentFill;
  final Color? commentBorder;
  final double commentRadius;
  final double commentMaxFactor;
  final Color? nameInk;
  final Color? systemInk;
  final Color? tabsFill;
  final Color? tabUnderline;
  // voice_rooms.bottom_bar
  final double barHeight;
  final double fieldWidth;
  final double fieldHeight;
  final Color? fieldFill;
  final Color? fieldBorder;
  final Color? fieldInk;
  final Color? giftFill;
  final double giftSize;
  final double giftLift;
  final bool barGlass;
  final double barMargin;
  final bool compactBottom;
  // voice_rooms.controls / visitors / room_layout
  final bool pictureIcons;
  final bool visitorsPill;
  final double seatScale;
  final double seatNameStep;
  final bool visitorsOnChairs;
  final Color accent;

  bool get themed => topLook != 'classic' || commentsLook != 'classic' ||
      bottomLook != 'classic';
  double get giftLiftInside =>
      (giftLift < (barHeight - giftSize) / 2
              ? giftLift
              : (barHeight - giftSize) / 2)
          .clamp(0, double.infinity)
          .toDouble();
}


/// The switch of the blur behind the glass of the room, verbatim from
/// voice_rooms 1.5.249 room_glass_blur.dart: on while the phone keeps
/// up, off for the rest of THIS stay in the room on a phone that does
/// not. No setting for the admin or the user, and nothing is kept.
abstract final class RoomGlassBlur {
  static const Duration slowFrame = Duration(milliseconds: 20);
  static const Duration warmUp = Duration(seconds: 3);
  static const int window = 90;
  static const int slowLimit = 30;
  static const int slowWindowsToOff = 2;
  static final ValueNotifier<bool> enabled = ValueNotifier<bool>(true);
  static final Stopwatch _stay = Stopwatch();
  static int _seen = 0;
  static int _slow = 0;
  static int _slowWindows = 0;
  static int _surfaces = 0;

  static void mount() {
    if (_surfaces++ == 0) {
      enabled.value = true;
      _seen = 0;
      _slow = 0;
      _slowWindows = 0;
      _stay
        ..reset()
        ..start();
      SchedulerBinding.instance.addTimingsCallback(_onTimings);
    }
  }

  static void unmount() {
    if (_surfaces > 0 && --_surfaces == 0) {
      SchedulerBinding.instance.removeTimingsCallback(_onTimings);
      _stay.stop();
    }
  }

  static void _onTimings(List<FrameTiming> timings) {
    for (final t in timings) {
      record(t.rasterDuration);
    }
  }

  static void record(Duration raster) {
    if (!enabled.value) return;
    if (_stay.elapsed < warmUp) return;
    _seen++;
    if (raster > slowFrame) _slow++;
    if (_seen < window) return;
    final tooSlow = _slow >= slowLimit;
    _seen = 0;
    _slow = 0;
    _slowWindows = tooSlow ? _slowWindows + 1 : 0;
    if (_slowWindows >= slowWindowsToOff) enabled.value = false;
  }
}

/// A glass surface of the zujaji room (room_stage_looks.dart
/// RoomGlassSurface): clipped, blurred behind while the phone keeps
/// up, filled and lined. The fill and the line stay when the blur
/// goes off.
class RoomGlassSurface extends StatefulWidget {
  const RoomGlassSurface({
    super.key,
    required this.fill,
    required this.border,
    required this.radius,
    this.blur = 14,
    required this.child,
  });
  final Color fill;
  final Color border;
  final double radius;
  final double blur;
  final Widget child;

  @override
  State<RoomGlassSurface> createState() => _RoomGlassSurfaceState();
}

class _RoomGlassSurfaceState extends State<RoomGlassSurface> {
  @override
  void initState() {
    super.initState();
    RoomGlassBlur.mount();
  }

  @override
  void dispose() {
    RoomGlassBlur.unmount();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final fixed = DecoratedBox(
      decoration: BoxDecoration(
        color: widget.fill,
        borderRadius: BorderRadius.circular(widget.radius),
        border: Border.all(color: widget.border, width: 1),
      ),
      child: widget.child,
    );
    return ClipRRect(
      borderRadius: BorderRadius.circular(widget.radius),
      child: widget.blur > 0
          ? ValueListenableBuilder<bool>(
              valueListenable: RoomGlassBlur.enabled,
              builder: (_, on, child) => on
                  ? BackdropFilter(
                      filter: ImageFilter.blur(
                          sigmaX: widget.blur, sigmaY: widget.blur),
                      child: child)
                  : child!,
              child: fixed,
            )
          : fixed,
    );
  }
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

  /// The palette accent the room stage styles read
  /// (paletteHomeColors().accent of the file): the gold of
  /// Naddy Star and the orange of V-One, the primary elsewhere.
  static Color get stageAccent {
    final id = looks.value['themes.palette'] ?? themeId.value;
    return (id == 'nuo' || id == 'snapy') ? palette.secondary : palette.primary;
  }

  /// Inside-room stage style of the active theme, each point read
  /// on its own exactly as the file registers it: a theme that
  /// leaves a point on default draws that part classic (Naddy Star
  /// picks no bottom_bar, so its bottom bar stays the room's own).
  static RoomStageStyle get roomStage {
    final accent = stageAccent;
    final shadow = Colors.black;
    Color scrim(double a) => shadow.withValues(alpha: a);
    final onCover = Colors.white;
    var top = look('voice_rooms.top_bar');
    var comments = look('voice_rooms.comments');
    var bottom = look('voice_rooms.bottom_bar');
    // V-One room = Naqi styles on the V-One palette (file comment).
    if (top == 'snapy') top = 'naqi';
    if (comments == 'snapy') comments = 'naqi';
    if (bottom == 'snapy') bottom = 'naqi';

    Color? capsuleFill;
    Color? capsuleBorder;
    var capsuleGlass = false;
    var glassBlur = 0.0;
    Color? circleFill;
    var circleSize = 36.0;
    Color? topInk;
    var inkHalo = false;
    var compactTop = false;
    var exitsDirectly = false;
    switch (top) {
      case 'asri': // capsule shadow 45% + accent line, no circles
        capsuleFill = scrim(0.45);
        capsuleBorder = accent;
        circleSize = 44;
      case 'mico': // dark see-through 35% capsule + circles 44
        capsuleFill = scrim(0.35);
        circleFill = scrim(0.35);
        circleSize = 44;
        inkHalo = true;
        compactTop = true;
        exitsDirectly = true;
        topInk = onCover;
      case 'naqi': // no capsule, no circles
        circleSize = 44;
      case 'nuo': // dark see-through capsule + circles
        capsuleFill = scrim(0.35);
        circleFill = scrim(0.35);
      case 'zujaji': // glass capsule scrim 70%, white line 28%
        capsuleFill = scrim(0.70);
        capsuleBorder = onCover.withValues(alpha: 0.28);
        capsuleGlass = true;
        glassBlur = 14;
        circleSize = 44;
    }

    Color? commentFill;
    Color? commentBorder;
    var commentRadius = 16.0;
    var commentMaxFactor = 0.78;
    Color? nameInk;
    Color? systemInk;
    Color? tabsFill;
    Color? tabUnderline;
    switch (comments) {
      case 'asri': // bubbles shadow 28%, radius 12, max 75%
        tabsFill = scrim(0.28);
        tabUnderline = accent;
        commentFill = scrim(0.28);
        commentRadius = 12;
        commentMaxFactor = 0.75;
        systemInk = accent;
        nameInk = accent;
      case 'mico': // dark see-through 35%, radius 14, halo
        tabsFill = scrim(0.35);
        tabUnderline = onCover;
        commentFill = scrim(0.35);
        commentRadius = 14;
        systemInk = onCover;
        inkHalo = true;
      case 'naqi': // boxes shadow 45%, radius 8, max 67%
        tabsFill = scrim(0.45);
        tabUnderline = accent;
        commentFill = scrim(0.45);
        commentRadius = 8;
        commentMaxFactor = 0.67;
        systemInk = accent;
      case 'nuo': // dark boxes radius 8, gold tab bar + system ink
        tabsFill = scrim(0.35);
        tabUnderline = accent;
        commentFill = scrim(0.35);
        commentRadius = 8;
        systemInk = accent;
      case 'zujaji': // glass bubbles radius 16, max 64%
        glassBlur = 14;
        tabsFill = scrim(0.70);
        tabUnderline = accent;
        commentFill = scrim(0.70);
        commentBorder = onCover.withValues(alpha: 0.28);
        commentRadius = 16;
        commentMaxFactor = 0.64;
        systemInk = onCover;
    }

    var barHeight = 52.0;
    var fieldWidth = 156.0;
    var fieldHeight = 36.0;
    Color? fieldFill;
    Color? fieldBorder;
    Color? fieldInk;
    Color? giftFill;
    var giftSize = 48.0;
    var giftLift = 6.0;
    var barGlass = false;
    var compactBottom = false;
    switch (bottom) {
      case 'asri': // field capsule 156x36, white line 50%, no fill
        fieldBorder = onCover.withValues(alpha: 0.5);
        fieldInk = onCover.withValues(alpha: 0.7);
      case 'mico': // bar 56, compact, gift plate 41 accent
        compactBottom = true;
        fieldFill = scrim(0.35);
        fieldInk = onCover.withValues(alpha: 0.7);
        barHeight = 56;
        giftFill = accent;
        giftSize = 41;
        giftLift = 0;
      case 'naqi': // bar 56, field 124x36 shadow 45%, gift 48 +6
        fieldFill = scrim(0.45);
        fieldInk = onCover.withValues(alpha: 0.7);
        barHeight = 56;
        fieldWidth = 124;
        giftFill = accent;
      case 'zujaji': // floating glass bar 56, field 40, gift 44
        glassBlur = 14;
        barGlass = true;
        barHeight = 56;
        fieldFill = scrim(0.25);
        fieldInk = onCover.withValues(alpha: 0.7);
        fieldHeight = 40;
        giftFill = accent;
        giftSize = 44;
        giftLift = 0;
    }

    final micoLayout = look('voice_rooms.room_layout') == 'mico';
    return RoomStageStyle(
      topLook: top,
      commentsLook: comments,
      bottomLook: bottom,
      capsuleFill: capsuleFill,
      capsuleBorder: capsuleBorder,
      capsuleGlass: capsuleGlass,
      glassBlur: glassBlur,
      circleFill: circleFill,
      circleSize: circleSize,
      topInk: topInk,
      inkHalo: inkHalo,
      compactTop: compactTop,
      exitsDirectly: exitsDirectly,
      commentFill: commentFill,
      commentBorder: commentBorder,
      commentRadius: commentRadius,
      commentMaxFactor: commentMaxFactor,
      nameInk: nameInk,
      systemInk: systemInk,
      tabsFill: tabsFill,
      tabUnderline: tabUnderline,
      barHeight: barHeight,
      fieldWidth: fieldWidth,
      fieldHeight: fieldHeight,
      fieldFill: fieldFill,
      fieldBorder: fieldBorder,
      fieldInk: fieldInk,
      giftFill: giftFill,
      giftSize: giftSize,
      giftLift: giftLift,
      barGlass: barGlass,
      compactBottom: compactBottom,
      pictureIcons: look('voice_rooms.controls') == 'picture_icons',
      visitorsPill: look('voice_rooms.visitors') == 'pill',
      seatScale: micoLayout ? 0.75 : 1,
      seatNameStep: micoLayout ? 1 : 0,
      visitorsOnChairs: micoLayout,
      accent: accent,
    );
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
  /// server for the active one (never blocks the app for long). After
  /// that the active theme is asked again when the app returns to the
  /// foreground, at most once every 5 minutes, so a theme changed on
  /// the panel reaches an app that stays open
  /// (themes_resume_refresh.dart of the file).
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
    _lastAsk = DateTime.now();
    _resumeObserver ??= _ThemeResumeObserver();
    WidgetsBinding.instance.addObserver(_resumeObserver!);
  }

  static DateTime? _lastAsk;
  static _ThemeResumeObserver? _resumeObserver;

  /// The least time between two asks on return to the foreground.
  static const Duration resumeMinGap = Duration(minutes: 5);

  static void _onResumed() {
    final last = _lastAsk;
    if (last != null && DateTime.now().difference(last) < resumeMinGap) {
      return;
    }
    _lastAsk = DateTime.now();
    unawaited(refresh());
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

/// The header file each theme brings inside the app
/// (themes_header_art.dart of the file), byte for byte:
/// Naddy Star's ornate header (the gold arch, the stars, the crescent,
/// the lantern, the mosque; assets/header/nuo_header.webp, 1080x486)
/// and V-One's (theme-headers/snapy_header.webp). ميكو brings a Lottie
/// file (assets/header/mico_header.json); the web build has no Lottie
/// player, so its header keeps the palette gradient until the admin
/// uploads a picture. An uploaded ملف الهيدر always wins.
const Map<String, String> _builtInHeaderArt = {
  'nuo': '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',
  'snapy': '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',
};

class _ThemeResumeObserver with WidgetsBindingObserver {
  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) HL._onResumed();
  }
}

/// The header of the active theme, drawn at the top of a page: the
/// uploaded ملف الهيدر when the admin set one, else the header file
/// the theme brings in the file, else the palette header gradient.
/// The ink follows the palette (Naddy Star's picture is light
/// lavender, so its ink is the palette's own dark purple).
class ThemeHeader extends StatelessWidget {
  const ThemeHeader({super.key, required this.child, this.height});
  final Widget child;
  final double? height;

  @override
  Widget build(BuildContext context) {
    final p = HL.palette;
    final image = HL.headerImage;
    final builtIn = _builtInHeaderArt[HL.looks.value['themes.palette']];
    final ImageProvider? picture = image != null
        ? NetworkImage(image)
        : builtIn != null
            ? MemoryImage(base64Decode(builtIn))
            : null;
    return Container(
      height: height,
      decoration: BoxDecoration(
        gradient: LinearGradient(
          begin: Alignment.topCenter,
          end: Alignment.bottomCenter,
          colors: [p.header, p.headerBand, p.backgroundEnd],
        ),
        image: picture == null
            ? null
            : DecorationImage(image: picture, fit: BoxFit.cover),
      ),
      child: child,
    );
  }
}

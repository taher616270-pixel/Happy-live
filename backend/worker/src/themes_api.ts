// Themes (themes 1.18.5) for the web track: a theme is a name plus a look
// per page (point -> look), exactly as the feature declares it. The seven
// ready-made templates (asri, classic, mico, naqi, nuo = Naddy Star,
// snapy = V-One, zujaji), their looks and their fixed palettes below are
// copied verbatim from the feature files (Resources/presets,
// Resources/palettes, Resources/base_looks.json). The admin builds themes
// (or makes one from a template), edits the look of each page, uploads the
// header file / bottom bar file, and turns one theme on; the app reads the
// active theme from GET /api/v1/app/theme. Storage is D1 (migration 0080:
// app_themes, app_theme_looks, app_theme_images, app_theme_state). Before
// 0080 is applied the public answer falls back to the legacy platform
// setting so the app never loses its theme, and admin writes answer
// 503 themes_migration_pending.

export type ThemesAdmin = { id: string; username: string; display_name: string; role: string };
export type ThemesDeps = {
  json: (data: unknown, status?: number) => Response;
  authenticatedAdmin: (request: Request, db: D1Database) => Promise<ThemesAdmin | null>;
  hasAdminPermission: (actor: ThemesAdmin, permission: string) => boolean;
};

type Palette = Record<string, string>;
type Template = { key: string; name: string; looks: Record<string, string>;
  palette: { light: Palette; dark: Palette; fixed: boolean } };
type DeclaredLook = { id: string; label: string; default?: boolean; preset_only?: boolean };
type DeclaredPoint = { point: string; label: string; feature: string; group: string; looks: DeclaredLook[] };

export const THEME_CATALOG: { templates: Template[]; declared: DeclaredPoint[] } = {"templates": [{"key": "asri", "name": "عصري", "looks": {"profile.me": "grid", "voice_rooms.home": "header_tabs", "ranking.board": "unified", "voice_rooms.card": "flat", "voice_rooms.header": "bar_games", "layout.bottom_bar": "compact", "auth.welcome": "gradient", "auth.login": "gradient", "gifts.sheet": "modern", "live.controls": "side_tools", "layout.shell": "party", "live.list": "list", "sheet.scene": "asri", "voice_rooms.top_bar": "asri", "voice_rooms.comments": "asri", "voice_rooms.bottom_bar": "asri", "themes.palette": "asri"}, "palette": {"light": {"background": "#F6F6F9", "background_alt": "#EFEFF4", "background_end": "#F3EEF6", "card": "#FFFFFF", "surface_alt": "#ECECF2", "field": "#F1F1F6", "text": "#15141C", "header": "#15141C", "header_band": "#221F2E", "nav_background": "#FFFFFF", "backdrop_top": "#221F2E", "backdrop_bottom": "#15141C", "icon": "#15141C", "text_secondary": "#5E5C6B", "border": "#DEDDE6", "border_strong": "#888698", "primary": "#D6247A", "secondary": "#4F46E5", "tertiary": "#DD7010", "on_primary": "#FFFFFF", "checkbox": "#D6247A", "checkbox_check": "#FFFFFF", "on_header": "#FFFFFF", "nav_active": "#D6247A", "nav_inactive": "#767489", "info": "#4F46E5", "message_read_tick": "#89D7FC", "on_dark": "#F7F5FB", "scrim": "#6615141C", "cover_glass": "#5915141C", "glow_1": "#F0489A", "glow_2": "#6D63FF", "glow_3": "#F2994A", "avatar_placeholder": "#BDBDBF", "avatar_initials_1": "#952360", "avatar_initials_2": "#2A2395", "avatar_initials_3": "#955823", "avatar_initials_4": "#237695", "avatar_initials_5": "#862395", "avatar_initials_6": "#234D95", "avatar_initials_7": "#582395", "avatar_initials_8": "#1E7E64", "shimmer_base": "#E3E3E4", "shimmer_highlight": "#F6F6F6", "primary_edge": "#D6247A"}, "dark": {"background": "#100F16", "background_alt": "#15141C", "background_end": "#1A1524", "card": "#1B1926", "surface_alt": "#242131", "field": "#242131", "text": "#F3F1F9", "header": "#15141C", "header_band": "#15141C", "nav_background": "#15141C", "backdrop_top": "#221F2E", "backdrop_bottom": "#15141C", "icon": "#F3F1F9", "text_secondary": "#ADA9BF", "border": "#2E2B3D", "border_strong": "#7A7690", "primary": "#FF6FB0", "secondary": "#A5A0FF", "tertiary": "#F5B26B", "on_primary": "#0B1220", "checkbox": "#FF6FB0", "checkbox_check": "#0B1220", "on_header": "#FFFFFF", "nav_active": "#FF6FB0", "nav_inactive": "#9A96AF", "info": "#A5A0FF", "message_read_tick": "#0C4A6E", "on_dark": "#F7F5FB", "scrim": "#6615141C", "cover_glass": "#5915141C", "glow_1": "#F0489A", "glow_2": "#6D63FF", "glow_3": "#F2994A", "avatar_placeholder": "#575561", "avatar_initials_1": "#952360", "avatar_initials_2": "#2A2395", "avatar_initials_3": "#955823", "avatar_initials_4": "#237695", "avatar_initials_5": "#862395", "avatar_initials_6": "#234D95", "avatar_initials_7": "#582395", "avatar_initials_8": "#1E7E64", "shimmer_base": "#393744", "shimmer_highlight": "#4F4D59", "primary_edge": "#FF6FB0"}, "fixed": true}}, {"key": "classic", "name": "كلاسيك", "looks": {}, "palette": {"light": {"background": "#F6F8FC", "background_alt": "#EAF1F8", "card": "#FFFFFF", "surface_alt": "#EEF3F9", "text": "#0B1020", "text_secondary": "#64748B", "border": "#DCE5F0", "header": "#FFFFFF", "on_header": "#0B1020", "nav_background": "#FFFFFF", "nav_active": "#047857", "nav_inactive": "#64748B", "primary": "#047857", "secondary": "#1D4ED8", "on_primary": "#FFFFFF"}, "dark": {"background": "#0B1221", "background_alt": "#0E1830", "card": "#101B30", "surface_alt": "#16243E", "text": "#F1F5F9", "text_secondary": "#94A3B8", "border": "#1F2A3D", "header": "#0B1221", "on_header": "#F1F5F9", "nav_background": "#0B1221", "nav_active": "#06A779", "nav_inactive": "#8A97AB", "primary": "#06A779", "secondary": "#60A5FA", "on_primary": "#052E1F"}, "fixed": false}}, {"key": "mico", "name": "ميكو", "looks": {"profile.me": "mico", "voice_rooms.home": "mico", "ranking.board": "unified", "voice_rooms.card": "mico", "voice_rooms.header": "mico", "layout.bottom_bar": "mico", "layout.shell": "audio_social", "voice_rooms.room_layout": "mico", "sheet.scene": "mico", "voice_rooms.top_bar": "mico", "voice_rooms.comments": "mico", "voice_rooms.bottom_bar": "mico", "themes.palette": "mico"}, "palette": {"light": {"background": "#FFFFFF", "background_alt": "#F7F8FC", "background_end": "#FFFFFF", "card": "#FFFFFF", "surface_alt": "#F2F3FD", "field": "#FAFBFD", "text": "#1D2025", "header": "#DC67E9", "header_band": "#7FA7FF", "nav_background": "#FFFFFF", "backdrop_top": "#2A1458", "backdrop_bottom": "#100A1F", "icon": "#1D2025", "text_secondary": "#656565", "border": "#E6E8F0", "border_strong": "#878CA0", "primary": "#8132FF", "secondary": "#FF5785", "tertiary": "#F36A00", "on_primary": "#FFFFFF", "checkbox": "#8132FF", "checkbox_check": "#FFFFFF", "on_header": "#FFFFFF", "nav_active": "#000000", "nav_inactive": "#656565", "info": "#8132FF", "message_read_tick": "#7DD3FC", "on_dark": "#F7F4FF", "scrim": "#66100A1F", "cover_glass": "#59100A1F", "glow_1": "#DC67E9", "glow_2": "#7FA7FF", "glow_3": "#FFAC6C", "avatar_placeholder": "#C0C1C2", "avatar_initials_1": "#4F2791", "avatar_initials_2": "#91275C", "avatar_initials_3": "#274791", "avatar_initials_4": "#915127", "avatar_initials_5": "#7F2791", "avatar_initials_6": "#276E91", "avatar_initials_7": "#312791", "avatar_initials_8": "#227D6D", "shimmer_base": "#E4E4E5", "shimmer_highlight": "#F6F6F6", "primary_edge": "#8132FF"}, "dark": {"background": "#0E0A18", "background_alt": "#130E20", "background_end": "#160F26", "card": "#1A1430", "surface_alt": "#241C40", "field": "#241C40", "text": "#F3EFFF", "header": "#DC67E9", "header_band": "#7FA7FF", "nav_background": "#130E20", "backdrop_top": "#2A1458", "backdrop_bottom": "#100A1F", "icon": "#F3EFFF", "text_secondary": "#B3ABCB", "border": "#2E2550", "border_strong": "#7C74A0", "primary": "#B79BFF", "secondary": "#FF8FAE", "tertiary": "#FFB884", "on_primary": "#0B1220", "checkbox": "#B79BFF", "checkbox_check": "#0B1220", "on_header": "#FFFFFF", "nav_active": "#FFFFFF", "nav_inactive": "#A39BBB", "info": "#B79BFF", "message_read_tick": "#0C4A6E", "on_dark": "#F7F4FF", "scrim": "#66100A1F", "cover_glass": "#59100A1F", "glow_1": "#DC67E9", "glow_2": "#7FA7FF", "glow_3": "#FFAC6C", "avatar_placeholder": "#57516A", "avatar_initials_1": "#4F2791", "avatar_initials_2": "#91275C", "avatar_initials_3": "#274791", "avatar_initials_4": "#915127", "avatar_initials_5": "#7F2791", "avatar_initials_6": "#276E91", "avatar_initials_7": "#312791", "avatar_initials_8": "#227D6D", "shimmer_base": "#38334D", "shimmer_highlight": "#4E4962", "primary_edge": "#B79BFF"}, "fixed": true}}, {"key": "naqi", "name": "نقي", "looks": {"profile.me": "header_art", "voice_rooms.home": "sticky_tabs", "voice_rooms.controls": "picture_icons", "voice_rooms.visitors": "pill", "banners_splash.carousel": "compact", "layout.bottom_bar": "icons_only", "layout.shell": "party", "gifts.sheet": "modern", "gifts.button": "picture_icons", "live.controls": "picture_icons", "live.profile_card": "picture_icons", "voice_rooms.top_bar": "naqi", "voice_rooms.comments": "naqi", "voice_rooms.bottom_bar": "naqi", "themes.palette": "naqi"}, "palette": {"light": {"background": "#FFFFFF", "background_alt": "#F4F8F8", "background_end": "#EAF6F5", "card": "#FFFFFF", "surface_alt": "#EEF4F4", "field": "#F4F8F8", "text": "#10201F", "header": "#FFFFFF", "header_band": "#EAF6F5", "nav_background": "#FFFFFF", "backdrop_top": "#0F3B3A", "backdrop_bottom": "#0A2625", "icon": "#10201F", "text_secondary": "#5B6B6A", "border": "#DCE6E5", "border_strong": "#7E8F8E", "primary": "#0A7C76", "secondary": "#2B7FD9", "tertiary": "#32A776", "on_primary": "#FFFFFF", "checkbox": "#0A7C76", "checkbox_check": "#FFFFFF", "on_header": "#10201F", "nav_active": "#0A7C76", "nav_inactive": "#6A7978", "info": "#2370C3", "message_read_tick": "#7BD3FA", "on_dark": "#F2FBFA", "scrim": "#660A2625", "cover_glass": "#590A2625", "glow_1": "#19B5AC", "glow_2": "#4C9BEA", "glow_3": "#5AD0A0", "avatar_placeholder": "#BCC1C0", "avatar_initials_1": "#227F79", "avatar_initials_2": "#275891", "avatar_initials_3": "#238152", "avatar_initials_4": "#4E2791", "avatar_initials_5": "#277591", "avatar_initials_6": "#273591", "avatar_initials_7": "#238330", "avatar_initials_8": "#7F2791", "shimmer_base": "#E2E4E4", "shimmer_highlight": "#F5F6F6", "primary_edge": "#0A7C76"}, "dark": {"background": "#0B1415", "background_alt": "#0E191A", "background_end": "#0D1F20", "card": "#132021", "surface_alt": "#1A2A2B", "field": "#1A2A2B", "text": "#E9F5F4", "header": "#0B1415", "header_band": "#0B1415", "nav_background": "#0E191A", "backdrop_top": "#0F3B3A", "backdrop_bottom": "#0A2625", "icon": "#E9F5F4", "text_secondary": "#A3B5B4", "border": "#26393A", "border_strong": "#6F8483", "primary": "#3ED6CC", "secondary": "#7CB8F5", "tertiary": "#5AD0A0", "on_primary": "#0B1220", "checkbox": "#3ED6CC", "checkbox_check": "#0B1220", "on_header": "#FFFFFF", "nav_active": "#3ED6CC", "nav_inactive": "#8FA3A2", "info": "#7CB8F5", "message_read_tick": "#0C4A6E", "on_dark": "#F2FBFA", "scrim": "#660A2625", "cover_glass": "#590A2625", "glow_1": "#19B5AC", "glow_2": "#4C9BEA", "glow_3": "#5AD0A0", "avatar_placeholder": "#4F5C5C", "avatar_initials_1": "#227F79", "avatar_initials_2": "#275891", "avatar_initials_3": "#238152", "avatar_initials_4": "#4E2791", "avatar_initials_5": "#277591", "avatar_initials_6": "#273591", "avatar_initials_7": "#238330", "avatar_initials_8": "#7F2791", "shimmer_base": "#313E3F", "shimmer_highlight": "#465354", "primary_edge": "#3ED6CC"}, "fixed": true}}, {"key": "nuo", "name": "Naddy Star", "looks": {"profile.me": "nuo", "layout.bottom_bar": "nuo", "layout.shell": "party", "ranking.board": "naddy", "themes.palette": "nuo", "themes.mode": "light", "voice_rooms.header_image": "header", "voice_rooms.home": "nuo", "voice_rooms.header": "nuo", "voice_rooms.top_bar": "nuo", "voice_rooms.comments": "nuo", "gifts.sheet": "nuo"}, "palette": {"light": {"background": "#F6EBFF", "background_alt": "#EDE2F6", "background_end": "#F6EBFF", "card": "#FFFFFF", "surface_alt": "#EDE2F6", "field": "#FBF6FF", "text": "#190626", "header": "#8C34D8", "header_band": "#7A00B3", "nav_background": "#7A00B3", "backdrop_top": "#3A1A5E", "backdrop_bottom": "#12071F", "icon": "#190626", "text_secondary": "#5A4470", "border": "#E2D3F0", "border_strong": "#907AA8", "primary": "#8A12D0", "secondary": "#FFD814", "tertiary": "#E040A8", "on_primary": "#FFFFFF", "checkbox": "#8A12D0", "checkbox_check": "#FFFFFF", "on_header": "#FFFFFF", "nav_active": "#FFD814", "nav_inactive": "#FFFFFF", "info": "#8A12D0", "message_read_tick": "#FFD814", "on_dark": "#FBF5FF", "scrim": "#6612071F", "cover_glass": "#5912071F", "glow_1": "#A618EE", "glow_2": "#FFD814", "glow_3": "#E040A8", "avatar_placeholder": "#BFB9C2", "avatar_initials_1": "#5F2791", "avatar_initials_2": "#91277F", "avatar_initials_3": "#352791", "avatar_initials_4": "#276E91", "avatar_initials_5": "#7F2791", "avatar_initials_6": "#273F91", "avatar_initials_7": "#91275C", "avatar_initials_8": "#227F6F", "shimmer_base": "#E3E1E5", "shimmer_highlight": "#F6F5F6", "primary_edge": "#8A12D0"}, "dark": {"background": "#12071F", "background_alt": "#180A2A", "background_end": "#1A0B30", "card": "#20123A", "surface_alt": "#2B1A4C", "field": "#2B1A4C", "text": "#F5EEFF", "header": "#8C34D8", "header_band": "#3A1A5E", "nav_background": "#2B0A4A", "backdrop_top": "#3A1A5E", "backdrop_bottom": "#12071F", "icon": "#F5EEFF", "text_secondary": "#B9A9D6", "border": "#3A2562", "border_strong": "#8672A8", "primary": "#D9A6FF", "secondary": "#FFD814", "tertiary": "#F27CC4", "on_primary": "#0B1220", "checkbox": "#D9A6FF", "checkbox_check": "#0B1220", "on_header": "#FFFFFF", "nav_active": "#FFD814", "nav_inactive": "#FFFFFF", "info": "#D9A6FF", "message_read_tick": "#3A1A5E", "on_dark": "#FBF5FF", "scrim": "#6612071F", "cover_glass": "#5912071F", "glow_1": "#A618EE", "glow_2": "#FFD814", "glow_3": "#E040A8", "avatar_placeholder": "#5C5071", "avatar_initials_1": "#5F2791", "avatar_initials_2": "#91277F", "avatar_initials_3": "#352791", "avatar_initials_4": "#276E91", "avatar_initials_5": "#7F2791", "avatar_initials_6": "#273F91", "avatar_initials_7": "#91275C", "avatar_initials_8": "#227F6F", "shimmer_base": "#3E3156", "shimmer_highlight": "#534769", "primary_edge": "#D9A6FF"}, "fixed": true}}, {"key": "snapy", "name": "V-One", "looks": {"profile.me": "snapy", "layout.bottom_bar": "snapy", "layout.shell": "party", "themes.palette": "snapy", "themes.mode": "light", "voice_rooms.home": "snapy", "voice_rooms.card": "snapy", "voice_rooms.header": "snapy", "voice_rooms.top_bar": "snapy", "voice_rooms.comments": "snapy", "voice_rooms.bottom_bar": "snapy", "gifts.sheet": "snapy", "ranking.board": "classic"}, "palette": {"light": {"background": "#F7F7F7", "background_alt": "#FFF7E8", "background_end": "#F7F7F7", "card": "#FFFFFF", "surface_alt": "#FFF2DC", "field": "#FFFCF6", "text": "#333333", "header": "#FFE3AF", "header_band": "#FFF7E8", "nav_background": "#FFFFFF", "backdrop_top": "#4A3410", "backdrop_bottom": "#1A140D", "icon": "#333333", "text_secondary": "#6B6B6B", "border": "#EDE6D8", "border_strong": "#978B78", "primary": "#E5A44F", "secondary": "#8A4B00", "tertiary": "#E76658", "on_primary": "#3A2400", "checkbox": "#E5A44F", "checkbox_check": "#3A2400", "on_header": "#795200", "nav_active": "#AB6600", "nav_inactive": "#757582", "info": "#8A4B00", "message_read_tick": "#8A4B00", "on_dark": "#FFF3DD", "scrim": "#661A140D", "cover_glass": "#591A140D", "glow_1": "#E5A44F", "glow_2": "#FFD4C5", "glow_3": "#FFE3AF", "avatar_placeholder": "#C6C6C6", "avatar_initials_1": "#916327", "avatar_initials_2": "#914E27", "avatar_initials_3": "#816E23", "avatar_initials_4": "#276E91", "avatar_initials_5": "#915827", "avatar_initials_6": "#4E2791", "avatar_initials_7": "#896B25", "avatar_initials_8": "#227D5F", "shimmer_base": "#E7E7E7", "shimmer_highlight": "#F7F7F7", "primary_edge": "#C77E1D"}, "dark": {"background": "#1A140D", "background_alt": "#201810", "background_end": "#1A140D", "card": "#2A2117", "surface_alt": "#342A1D", "field": "#342A1D", "text": "#FFF3DD", "header": "#4A3410", "header_band": "#1A140D", "nav_background": "#2A2117", "backdrop_top": "#4A3410", "backdrop_bottom": "#1A140D", "icon": "#FFF3DD", "text_secondary": "#C9B99C", "border": "#3D3122", "border_strong": "#8C7D66", "primary": "#E5A44F", "secondary": "#FFB95C", "tertiary": "#F2A093", "on_primary": "#3A2400", "checkbox": "#E5A44F", "checkbox_check": "#3A2400", "on_header": "#FFE3AF", "nav_active": "#E5A44F", "nav_inactive": "#9A8F80", "info": "#FFB95C", "message_read_tick": "#3A2400", "on_dark": "#FFF3DD", "scrim": "#661A140D", "cover_glass": "#591A140D", "glow_1": "#E5A44F", "glow_2": "#FFD4C5", "glow_3": "#FFE3AF", "avatar_placeholder": "#665C4E", "avatar_initials_1": "#916327", "avatar_initials_2": "#914E27", "avatar_initials_3": "#816E23", "avatar_initials_4": "#276E91", "avatar_initials_5": "#915827", "avatar_initials_6": "#4E2791", "avatar_initials_7": "#896B25", "avatar_initials_8": "#227D5F", "shimmer_base": "#483E33", "shimmer_highlight": "#5D5347", "primary_edge": "#E5A44F"}, "fixed": true}}, {"key": "zujaji", "name": "زجاجي", "looks": {"profile.me": "chips", "voice_rooms.home": "chip_filters", "ranking.board": "unified", "voice_rooms.card": "glass", "voice_rooms.header": "slim", "layout.bottom_bar": "floating", "auth.welcome": "gradient", "auth.login": "gradient", "gifts.sheet": "zujaji", "layout.shell": "party", "live.list": "grid", "voice_rooms.top_bar": "zujaji", "voice_rooms.comments": "zujaji", "voice_rooms.bottom_bar": "zujaji", "themes.palette": "zujaji"}, "palette": {"light": {"background": "#EEF3FD", "background_alt": "#E4ECFB", "background_end": "#F1E9FB", "card": "#FFFFFF", "surface_alt": "#E1E8F8", "field": "#F5F8FE", "text": "#101736", "header": "#EEF3FD", "header_band": "#DCE7FC", "nav_background": "#FFFFFF", "backdrop_top": "#2A2550", "backdrop_bottom": "#14102C", "icon": "#101736", "text_secondary": "#55608A", "border": "#D3DCF2", "border_strong": "#7683AC", "primary": "#2B5BE8", "secondary": "#0E94B5", "tertiary": "#8A5CF6", "on_primary": "#FFFFFF", "checkbox": "#2B5BE8", "checkbox_check": "#FFFFFF", "on_header": "#101736", "nav_active": "#2B5BE8", "nav_inactive": "#6975A0", "info": "#0B718A", "message_read_tick": "#67E8F9", "on_dark": "#F3F6FF", "scrim": "#6614102C", "cover_glass": "#5914102C", "glow_1": "#4C7DFF", "glow_2": "#22C3E6", "glow_3": "#A78BFA", "avatar_placeholder": "#BCBEC7", "avatar_initials_1": "#274391", "avatar_initials_2": "#267B8D", "avatar_initials_3": "#4E2791", "avatar_initials_4": "#227F60", "avatar_initials_5": "#276391", "avatar_initials_6": "#2E2791", "avatar_initials_7": "#782791", "avatar_initials_8": "#227D73", "shimmer_base": "#E2E3E7", "shimmer_highlight": "#F5F6F7", "primary_edge": "#2B5BE8"}, "dark": {"background": "#0E0C22", "background_alt": "#14102C", "background_end": "#1B1238", "card": "#1C1840", "surface_alt": "#2A2550", "field": "#2A2550", "text": "#EEF1FF", "header": "#0E0C22", "header_band": "#14102C", "nav_background": "#14102C", "backdrop_top": "#2A2550", "backdrop_bottom": "#14102C", "icon": "#EEF1FF", "text_secondary": "#AEB4DA", "border": "#34306A", "border_strong": "#7E82B5", "primary": "#8FB0FF", "secondary": "#67DDF2", "tertiary": "#B9A2FF", "on_primary": "#0B1220", "checkbox": "#8FB0FF", "checkbox_check": "#0B1220", "on_header": "#FFFFFF", "nav_active": "#8FB0FF", "nav_inactive": "#9AA0CC", "info": "#67DDF2", "message_read_tick": "#0C4A6E", "on_dark": "#F3F6FF", "scrim": "#6614102C", "cover_glass": "#5914102C", "glow_1": "#4C7DFF", "glow_2": "#22C3E6", "glow_3": "#A78BFA", "avatar_placeholder": "#575575", "avatar_initials_1": "#274391", "avatar_initials_2": "#267B8D", "avatar_initials_3": "#4E2791", "avatar_initials_4": "#227F60", "avatar_initials_5": "#276391", "avatar_initials_6": "#2E2791", "avatar_initials_7": "#782791", "avatar_initials_8": "#227D73", "shimmer_base": "#39365B", "shimmer_highlight": "#4E4C6E", "primary_edge": "#8FB0FF"}, "fixed": true}}], "declared": [{"point": "layout.bottom_bar", "label": "شريط التنقل السفلي", "feature": "base", "group": "التطبيق نفسه", "looks": [{"id": "classic", "label": "كلاسيكي", "default": true}, {"id": "icons_only", "label": "أيقونات فقط"}, {"id": "compact", "label": "مدمج"}, {"id": "floating", "label": "عائم بزر وسط"}, {"id": "mico", "label": "ميكو"}, {"id": "nuo", "label": "Naddy Star", "preset_only": true}, {"id": "snapy", "label": "V-One", "preset_only": true}]}, {"point": "layout.shell", "label": "سلوك الصفحات فوق الشريط", "feature": "base", "group": "التطبيق نفسه", "looks": [{"id": "classic", "label": "كلاسيكي (صفحة واحدة تُبنى عند كل تبديل)", "default": true}, {"id": "keep_alive", "label": "إبقاء التبويبات المفتوحة (يُزال تبويب الألعاب من الشريط)"}, {"id": "party", "label": "تبويب الغرف اسمه «حفلة» (والبث تبويب لوحده)، وتبقى التبويبات المفتوحة حيّة ويُزال تبويب الألعاب من الشريط"}, {"id": "audio_social", "label": "شريط من أربع تبويبات: الرئيسية وصوتي واجتماعي وأنا (الدردشة واللحظات والريلز في صفحة واحدة)", "preset_only": true}]}, {"point": "auth.welcome", "label": "شاشة الترحيب", "feature": "base", "group": "التطبيق نفسه", "looks": [{"id": "classic", "label": "كلاسيكي", "default": true}, {"id": "gradient", "label": "تدرّج"}]}, {"point": "auth.login", "label": "شاشة تسجيل الدخول", "feature": "base", "group": "التطبيق نفسه", "looks": [{"id": "classic", "label": "كلاسيكي", "default": true}, {"id": "gradient", "label": "تدرّج"}]}, {"point": "profile.me", "label": "صفحة حسابي", "feature": "base", "group": "التطبيق نفسه", "looks": [{"id": "classic", "label": "كلاسيكي (بطاقة من الأيقونات)", "default": true}, {"id": "header_art", "label": "غلاف فني مع شبكات أيقونات"}, {"id": "grid", "label": "شبكة اختصارات"}, {"id": "chips", "label": "شرائح وأيقونات سريعة"}, {"id": "mico", "label": "رأس متدرّج مع زرّين للرصيد وبانر VIP وبلاطات"}, {"id": "nuo", "label": "Naddy Star", "preset_only": true}, {"id": "snapy", "label": "V-One", "preset_only": true}]}, {"point": "sheet.scene", "label": "القوائم المنسدلة فوق الغرفة أو البث", "feature": "base", "group": "التطبيق نفسه", "looks": [{"id": "classic", "label": "كلاسيكي (القائمة الداكنة بمقبض)", "default": true}, {"id": "mico", "label": "ميكو (أسود من غير مقبض ولا شريط عنوان ومن غير تعتيم وراها)"}, {"id": "asri", "label": "عصري (بنفسجي داكن جدًا وزوايا 20)"}]}, {"point": "themes.palette", "label": "ألوان الثيم", "feature": "base", "group": "التطبيق نفسه", "looks": [{"id": "classic", "label": "ألوان لوحة التحكم", "default": true}, {"id": "nuo", "label": "Naddy Star: بنفسجي ودهبي", "preset_only": true}, {"id": "snapy", "label": "V-One: كريمي وبرتقالي", "preset_only": true}, {"id": "mico", "label": "ميكو: بنفسجي وألوان الشريط (ألوان ثابتة للثيم)", "preset_only": true}, {"id": "naqi", "label": "نقي: فيروزي على أبيض (ألوان ثابتة للثيم)", "preset_only": true}, {"id": "asri", "label": "عصري: ماجنتا بهيدر جرافيت (ألوان ثابتة للثيم)", "preset_only": true}, {"id": "zujaji", "label": "زجاجي: أزرق على تدرّج تلجي (ألوان ثابتة للثيم)", "preset_only": true}]}, {"point": "themes.mode", "label": "المظهر لحد ما المستخدم يختار", "feature": "base", "group": "التطبيق نفسه", "looks": [{"id": "follow", "label": "يتبع الهاتف (فاتح أو غامق)", "default": true}, {"id": "light", "label": "فاتح (والمستخدم يقدر يختار الغامق من الإعدادات)"}]}, {"point": "banners_splash.carousel", "label": "الشريط المتحرك للبنرات", "feature": "banners_splash", "group": "البنرات وشاشة الافتتاح", "looks": [{"id": "classic", "label": "كلاسيكي", "default": true}, {"id": "compact", "label": "مدمج"}]}, {"point": "gifts.sheet", "label": "قائمة الهدايا", "feature": "gifts", "group": "الهدايا", "looks": [{"id": "classic", "label": "كلاسيكي", "default": true}, {"id": "modern", "label": "حديث"}, {"id": "mico", "label": "ميكو"}, {"id": "nuo", "label": "نو (معمول لنو لايف)", "preset_only": true}, {"id": "zujaji", "label": "زجاجي (معمول لثيم زجاجي)", "preset_only": true}, {"id": "snapy", "label": "سنابي (معمول لثيم سنابي)", "preset_only": true}]}, {"point": "gifts.button", "label": "زر الهدية", "feature": "gifts", "group": "الهدايا", "looks": [{"id": "classic", "label": "أيقونة كلاسيكية", "default": true}, {"id": "picture_icons", "label": "أيقونة بصورة"}]}, {"point": "live.controls", "label": "أدوات البث", "feature": "live", "group": "البث المباشر", "looks": [{"id": "classic", "label": "كلاسيكي", "default": true}, {"id": "side_tools", "label": "أدوات جانبية"}, {"id": "picture_icons", "label": "أيقونات بالصور"}]}, {"point": "live.profile_card", "label": "بطاقة الملف في البث", "feature": "live", "group": "البث المباشر", "looks": [{"id": "classic", "label": "كلاسيكي", "default": true}, {"id": "picture_icons", "label": "أيقونات بالصور"}]}, {"point": "live.list", "label": "قائمة البثوث", "feature": "live", "group": "البث المباشر", "looks": [{"id": "classic", "label": "كلاسيكي", "default": true}, {"id": "list", "label": "قائمة"}, {"id": "grid", "label": "شبكة"}]}, {"point": "ranking.board", "label": "صفحة الترتيب", "feature": "ranking", "group": "الترتيب", "looks": [{"id": "classic", "label": "كلاسيكي", "default": true}, {"id": "unified", "label": "موحّد"}, {"id": "naddy", "label": "نادي ستار"}]}, {"point": "voice_rooms.home", "label": "صفحة الغرف الرئيسية", "feature": "voice_rooms", "group": "الغرف الصوتية", "looks": [{"id": "classic", "label": "كلاسيكي", "default": true}, {"id": "sticky_tabs", "label": "تبويبات ثابتة"}, {"id": "header_tabs", "label": "تبويبات في الترويسة"}, {"id": "chip_filters", "label": "شرائح تصفية"}, {"id": "mico", "label": "Mico"}, {"id": "snapy", "label": "سنابي (معمول لسنابي لايف)", "preset_only": true}, {"id": "nuo", "label": "نو (معمول لنو لايف)", "preset_only": true}]}, {"point": "voice_rooms.card", "label": "بطاقة الغرفة", "feature": "voice_rooms", "group": "الغرف الصوتية", "looks": [{"id": "classic", "label": "كلاسيكي", "default": true}, {"id": "flat", "label": "مسطّح"}, {"id": "glass", "label": "زجاجي"}, {"id": "mico", "label": "Mico"}, {"id": "snapy", "label": "سنابي (معمول لسنابي لايف)", "preset_only": true}]}, {"point": "voice_rooms.header", "label": "ترويسة الصفحة الرئيسية وزر الألعاب", "feature": "voice_rooms", "group": "الغرف الصوتية", "looks": [{"id": "classic", "label": "كلاسيكي", "default": true}, {"id": "bar_games", "label": "شريط مع زر ألعاب بارز"}, {"id": "slim", "label": "شريط مبسّط"}, {"id": "mico", "label": "Mico"}, {"id": "snapy", "label": "سنابي (معمول لسنابي لايف)", "preset_only": true}, {"id": "nuo", "label": "نو (معمول لنو لايف)", "preset_only": true}]}, {"point": "voice_rooms.controls", "label": "أزرار التحكم في الغرفة", "feature": "voice_rooms", "group": "الغرف الصوتية", "looks": [{"id": "classic", "label": "كلاسيكي", "default": true}, {"id": "picture_icons", "label": "أيقونات بصور"}]}, {"point": "voice_rooms.visitors", "label": "عدّاد الزوار", "feature": "voice_rooms", "group": "الغرف الصوتية", "looks": [{"id": "classic", "label": "كلاسيكي", "default": true}, {"id": "pill", "label": "حبّة"}]}, {"point": "voice_rooms.room_layout", "label": "تخطيط الغرفة وحجم المقاعد", "feature": "voice_rooms", "group": "الغرف الصوتية", "looks": [{"id": "classic", "label": "كلاسيكي", "default": true}, {"id": "mico", "label": "ميكو"}]}, {"point": "voice_rooms.top_bar", "label": "الشريط العلوي للغرفة (الاسم والصورة والأزرار)", "feature": "voice_rooms", "group": "الغرف الصوتية", "looks": [{"id": "classic", "label": "كلاسيك", "default": true}, {"id": "nuo", "label": "نو (معمول لنو لايف)", "preset_only": true}, {"id": "asri", "label": "عصري (معمول لثيم عصري)", "preset_only": true}, {"id": "naqi", "label": "نقي (معمول لثيم نقي)", "preset_only": true}, {"id": "zujaji", "label": "زجاجي (معمول لثيم زجاجي)", "preset_only": true}, {"id": "mico", "label": "ميكو (معمول لثيم ميكو)", "preset_only": true}, {"id": "snapy", "label": "سنابي (معمول لثيم سنابي)", "preset_only": true}]}, {"point": "voice_rooms.comments", "label": "كومنتات الغرفة (التابات والسطور)", "feature": "voice_rooms", "group": "الغرف الصوتية", "looks": [{"id": "classic", "label": "كلاسيك", "default": true}, {"id": "nuo", "label": "نو (معمول لنو لايف)", "preset_only": true}, {"id": "asri", "label": "عصري (معمول لثيم عصري)", "preset_only": true}, {"id": "naqi", "label": "نقي (معمول لثيم نقي)", "preset_only": true}, {"id": "zujaji", "label": "زجاجي (معمول لثيم زجاجي)", "preset_only": true}, {"id": "mico", "label": "ميكو (معمول لثيم ميكو)", "preset_only": true}, {"id": "snapy", "label": "سنابي (معمول لثيم سنابي)", "preset_only": true}]}, {"point": "voice_rooms.bottom_bar", "label": "الشريط السفلي للغرفة (حقل الكتابة والأزرار)", "feature": "voice_rooms", "group": "الغرف الصوتية", "looks": [{"id": "classic", "label": "كلاسيك", "default": true}, {"id": "asri", "label": "عصري (معمول لثيم عصري)", "preset_only": true}, {"id": "naqi", "label": "نقي (معمول لثيم نقي)", "preset_only": true}, {"id": "zujaji", "label": "زجاجي (معمول لثيم زجاجي)", "preset_only": true}, {"id": "mico", "label": "ميكو (معمول لثيم ميكو)", "preset_only": true}, {"id": "snapy", "label": "سنابي (معمول لثيم سنابي)", "preset_only": true}]}, {"point": "voice_rooms.header_image", "label": "صورة الصفحة الرئيسية للغرف (بتترفع مع الثيم)", "feature": "voice_rooms", "group": "الغرف الصوتية", "looks": [{"id": "classic", "label": "من غير صورة (ألوان وتدرّج)", "default": true}, {"id": "header", "label": "فوق الهيدر"}, {"id": "background", "label": "خلف الصفحة كلها"}]}]};

const TEMPLATES = new Map(THEME_CATALOG.templates.map((t) => [t.key, t]));
const DECLARED = new Map(THEME_CATALOG.declared.map((d) => [d.point, d]));
const now = () => new Date().toISOString();

// Old ids from before the feature was installed map onto the classic theme;
// they are never offered or stored again.
const LEGACY_IDS: Record<string, string> = {
  happy_live: "classic", appgo_light: "classic", appgo_dark: "classic"
};

function paletteOf(looks: Record<string, string>) {
  const key = looks["themes.palette"] ?? "classic";
  const template = TEMPLATES.get(key) ?? TEMPLATES.get("classic")!;
  return { key, light: template.palette.light, dark: template.palette.dark, fixed: template.palette.fixed };
}

function themeAnswer(theme: { id: string; name: string; templateKey: string | null;
    looks: Record<string, string>; images: Record<string, string>;
    version: number; updatedAt: string | null }) {
  const palette = paletteOf(theme.looks);
  return {
    id: theme.id, themeId: theme.templateKey ?? theme.id, name: theme.name,
    template: theme.templateKey, looks: theme.looks,
    mode: theme.looks["themes.mode"] ?? "follow",
    palette, images: theme.images, version: theme.version, updatedAt: theme.updatedAt
  };
}

function templateTheme(key: string) {
  const t = TEMPLATES.get(key) ?? TEMPLATES.get("classic")!;
  return themeAnswer({ id: t.key, name: t.name, templateKey: t.key, looks: { ...t.looks },
    images: {}, version: 1, updatedAt: null });
}

async function readBody(request: Request): Promise<Record<string, unknown>> {
  try {
    const body = await request.json();
    return body && typeof body === "object" && !Array.isArray(body)
      ? (body as Record<string, unknown>) : {};
  } catch { return {}; }
}

// A look the form may not pick (preset_only) is refused unless it arrives
// with its template; a point left on its default is not stored.
function cleanLooks(input: unknown, fromTemplate: boolean):
    { looks: Record<string, string> } | { error: string; point: string } {
  const out: Record<string, string> = {};
  if (!input || typeof input !== "object" || Array.isArray(input)) return { looks: out };
  for (const [point, look] of Object.entries(input as Record<string, unknown>)) {
    if (typeof look !== "string" || look === "") continue;
    const declared = DECLARED.get(point);
    const found = declared?.looks.find((l) => l.id === look);
    if (!declared || !found) return { error: "look_unknown", point };
    if (found.preset_only && !fromTemplate) return { error: "look_preset_only", point };
    if (found.default && point !== "ranking.board") continue;
    out[point] = look;
  }
  return { looks: out };
}

type ThemeRow = { id: string; name: string; template_key: string | null;
  version: number; created_at: string; updated_at: string };

async function loadThemes(db: D1Database) {
  const [themes, looks, images, state] = await Promise.all([
    db.prepare("SELECT * FROM app_themes ORDER BY created_at ASC, id ASC").all<ThemeRow>(),
    db.prepare("SELECT theme_id, point, look_id FROM app_theme_looks").all<{ theme_id: string; point: string; look_id: string }>(),
    db.prepare("SELECT theme_id, slot, url FROM app_theme_images").all<{ theme_id: string; slot: string; url: string }>(),
    db.prepare("SELECT active_theme_id, version, updated_at FROM app_theme_state WHERE id = 1 LIMIT 1")
      .first<{ active_theme_id: string | null; version: number; updated_at: string | null }>()
  ]);
  const looksOf = new Map<string, Record<string, string>>();
  for (const r of looks.results ?? []) {
    if (!looksOf.has(r.theme_id)) looksOf.set(r.theme_id, {});
    looksOf.get(r.theme_id)![r.point] = r.look_id;
  }
  const imagesOf = new Map<string, Record<string, string>>();
  for (const r of images.results ?? []) {
    if (!imagesOf.has(r.theme_id)) imagesOf.set(r.theme_id, {});
    imagesOf.get(r.theme_id)![r.slot] = r.url;
  }
  return {
    themes: (themes.results ?? []).map((row) => themeAnswer({
      id: row.id, name: row.name, templateKey: row.template_key,
      looks: looksOf.get(row.id) ?? {}, images: imagesOf.get(row.id) ?? {},
      version: row.version, updatedAt: row.updated_at })),
    activeId: state?.active_theme_id ?? null,
    stateVersion: state?.version ?? 0
  };
}

async function audit(db: D1Database, actor: ThemesAdmin, action: string, id: string) {
  try {
    await db.prepare(
      "INSERT INTO admin_audit_logs (id, actor_user_id, actor_admin_id, action, target_type, target_id, details_json, created_at) VALUES (?, NULL, ?, ?, 'theme', ?, ?, ?)"
    ).bind(crypto.randomUUID(), actor.id, action, id,
      JSON.stringify({ adminUsername: actor.username }), now()).run();
  } catch { /* audit is best-effort */ }
}

async function saveTheme(db: D1Database, actor: ThemesAdmin, id: string | null,
    name: string, templateKey: string | null, looks: Record<string, string>) {
  const ts = now();
  const themeId = id ?? crypto.randomUUID();
  if (id) {
    await db.prepare("UPDATE app_themes SET name = ?, version = version + 1, updated_at = ? WHERE id = ?")
      .bind(name, ts, id).run();
    // Preset-only looks of a template theme survive a form save.
    const current = await db.prepare("SELECT point, look_id FROM app_theme_looks WHERE theme_id = ?")
      .bind(id).all<{ point: string; look_id: string }>();
    for (const r of current.results ?? []) {
      const declared = DECLARED.get(r.point);
      if (declared?.looks.find((l) => l.id === r.look_id)?.preset_only && !(r.point in looks)) {
        looks[r.point] = r.look_id;
      }
    }
    await db.prepare("DELETE FROM app_theme_looks WHERE theme_id = ?").bind(id).run();
  } else {
    await db.prepare(
      "INSERT INTO app_themes (id, name, template_key, version, created_by_admin_id, created_at, updated_at) VALUES (?, ?, ?, 1, ?, ?, ?)"
    ).bind(themeId, name, templateKey, actor.id, ts, ts).run();
  }
  for (const [point, look] of Object.entries(looks)) {
    await db.prepare("INSERT INTO app_theme_looks (theme_id, point, look_id) VALUES (?, ?, ?)")
      .bind(themeId, point, look).run();
  }
  await audit(db, actor, id ? "themes.update" : "themes.create", themeId);
  return themeId;
}

export async function handleThemesApi(
  request: Request,
  env: { DB?: D1Database },
  deps: ThemesDeps
): Promise<Response | null> {
  const url = new URL(request.url);
  const path = url.pathname;
  const isPublic = path === "/api/v1/app/theme" && request.method === "GET";
  const isAdmin = path === "/api/v1/admin/themes" || path.startsWith("/api/v1/admin/themes/") ||
    path === "/api/v1/admin/app/theme";
  if (!isPublic && !isAdmin) return null;
  if (!env.DB) {
    return isPublic
      ? deps.json({ ok: true, theme: templateTheme("classic"), themes_version: 1 })
      : deps.json({ ok: false, error: "database_unavailable" }, 503);
  }
  const db = env.DB;

  if (isPublic) {
    try {
      const { themes, activeId, stateVersion } = await loadThemes(db);
      const active = themes.find((t) => t.id === activeId);
      if (active) return deps.json({ ok: true, theme: active, themes_version: stateVersion });
      // No active theme means the classic default (photo design);
      // never fall back to the legacy app_theme setting, which can
      // resurrect an old theme the panel no longer shows as active.
      if (stateVersion > 0) return deps.json({ ok: true, theme: templateTheme("classic"), themes_version: stateVersion });
    } catch { /* 0080 not applied yet: fall through to the legacy setting */ }
    try {
      const row = await db.prepare("SELECT setting_value FROM platform_settings WHERE setting_key = 'app_theme' LIMIT 1")
        .first<{ setting_value: string }>();
      let saved: Record<string, unknown> = {};
      try { saved = row?.setting_value ? JSON.parse(row.setting_value) as Record<string, unknown> : {}; } catch { saved = {}; }
      const raw = typeof saved.themeId === "string" ? saved.themeId : "classic";
      const key = LEGACY_IDS[raw] ?? (TEMPLATES.has(raw) ? raw : "classic");
      return deps.json({ ok: true, theme: templateTheme(key), themes_version: 1 });
    } catch {
      return deps.json({ ok: true, theme: templateTheme("classic"), themes_version: 1 });
    }
  }

  const actor = await deps.authenticatedAdmin(request, db);
  if (!actor) return deps.json({ ok: false, error: "authentication_required" }, 401);
  const canManage = actor.role === "owner" || actor.role === "admin";

  try {
    // Legacy panel route, kept working: GET lists the templates, PATCH
    // activates the theme made from the named template (creating it once).
    if (path === "/api/v1/admin/app/theme") {
      if (request.method === "GET") {
        const { themes, activeId } = await loadThemes(db).catch((): Awaited<ReturnType<typeof loadThemes>> => ({ themes: [], activeId: null, stateVersion: 0 }));
        const active = themes.find((t) => t.id === activeId);
        return deps.json({ ok: true,
          theme: active ?? templateTheme("classic"),
          themes: THEME_CATALOG.templates.map((t) => t.key) });
      }
      if (request.method === "PATCH") {
        if (!canManage) return deps.json({ ok: false, error: "permission_denied" }, 403);
        const body = await readBody(request);
        const raw = typeof body.themeId === "string" ? body.themeId : "";
        const key = LEGACY_IDS[raw] ?? raw;
        if (!TEMPLATES.has(key)) return deps.json({ ok: false, error: "invalid_theme", message: "اختر ثيمًا من القائمة." }, 400);
        const { themes } = await loadThemes(db);
        let theme = themes.find((t) => t.template === key);
        if (!theme) {
          const t = TEMPLATES.get(key)!;
          const id = await saveTheme(db, actor, null, t.name, key, { ...t.looks });
          theme = (await loadThemes(db)).themes.find((x) => x.id === id)!;
        }
        await activate(db, actor, theme.id);
        return deps.json({ ok: true, theme });
      }
      return deps.json({ ok: false, error: "method_not_allowed" }, 405);
    }

    const parts = path.slice("/api/v1/admin/themes".length).split("/").filter(Boolean)
      .map((p) => decodeURIComponent(p));

    if (parts.length === 0 && request.method === "GET") {
      const { themes, activeId } = await loadThemes(db);
      return deps.json({ ok: true, themes, activeId,
        templates: THEME_CATALOG.templates, declared: THEME_CATALOG.declared });
    }
    if (!canManage) return deps.json({ ok: false, error: "permission_denied" }, 403);

    if (parts.length === 0 && request.method === "POST") {
      const body = await readBody(request);
      const name = typeof body.name === "string" ? body.name.trim() : "";
      if (!name || name.length > 120) return deps.json({ ok: false, error: "name_required", message: "اكتب اسمًا للثيم (حتى 120 حرفًا)." }, 400);
      const cleaned = cleanLooks(body.looks, false);
      if ("error" in cleaned) return deps.json({ ok: false, error: cleaned.error, point: cleaned.point,
        message: `الشكل المختار للصفحة «${cleaned.point}» غير متاح.` }, 400);
      const id = await saveTheme(db, actor, null, name, null, cleaned.looks);
      const { themes } = await loadThemes(db);
      return deps.json({ ok: true, theme: themes.find((t) => t.id === id) }, 201);
    }

    if (parts.length === 1 && parts[0] === "from-template" && request.method === "POST") {
      const body = await readBody(request);
      const key = typeof body.template === "string" ? body.template : "";
      const t = TEMPLATES.get(key);
      if (!t) return deps.json({ ok: false, error: "template_not_found" }, 404);
      const id = await saveTheme(db, actor, null, t.name, key, { ...t.looks });
      const { themes } = await loadThemes(db);
      return deps.json({ ok: true, theme: themes.find((x) => x.id === id) }, 201);
    }

    if (parts.length === 1 && parts[0] === "deactivate" && request.method === "POST") {
      await db.prepare(
        "INSERT INTO app_theme_state (id, active_theme_id, version, updated_at, updated_by_admin_id) VALUES (1, NULL, 1, ?, ?) " +
        "ON CONFLICT(id) DO UPDATE SET active_theme_id = NULL, version = version + 1, updated_at = excluded.updated_at, updated_by_admin_id = excluded.updated_by_admin_id"
      ).bind(now(), actor.id).run();
      await audit(db, actor, "themes.deactivate", "");
      return deps.json({ ok: true, activeId: null });
    }

    const id = parts[0] ?? "";
    const { themes, activeId } = await loadThemes(db);
    const theme = themes.find((t) => t.id === id);
    if (!theme) return deps.json({ ok: false, error: "theme_not_found" }, 404);

    if (parts.length === 1 && (request.method === "PATCH" || request.method === "PUT")) {
      const body = await readBody(request);
      const name = typeof body.name === "string" ? body.name.trim() : theme.name;
      if (!name || name.length > 120) return deps.json({ ok: false, error: "name_required", message: "اكتب اسمًا للثيم (حتى 120 حرفًا)." }, 400);
      const cleaned = cleanLooks(body.looks ?? theme.looks, false);
      // A look only a ready-made template gives (a client's package:
      // palette, profile page, bar, room bars) is never offered by the
      // form, so a form save keeps the ones the theme already has
      // (ThemeBook::save of the feature file).
      if (!("error" in cleaned)) {
        for (const [point, look] of Object.entries(theme.looks)) {
          const found = DECLARED.get(point)?.looks.find((l) => l.id === look);
          if (found?.preset_only && !(point in cleaned.looks)) cleaned.looks[point] = look;
        }
      }
      if ("error" in cleaned) return deps.json({ ok: false, error: cleaned.error, point: cleaned.point,
        message: `الشكل المختار للصفحة «${cleaned.point}» غير متاح.` }, 400);
      await saveTheme(db, actor, id, name, theme.template, cleaned.looks);
      const after = await loadThemes(db);
      return deps.json({ ok: true, theme: after.themes.find((t) => t.id === id) });
    }

    if (parts.length === 1 && request.method === "DELETE") {
      if (activeId === id) return deps.json({ ok: false, error: "cannot_delete_active",
        message: "هذا هو الثيم الذي يستخدمه التطبيق الآن. فعّل ثيمًا آخر أولًا." }, 400);
      await db.prepare("DELETE FROM app_themes WHERE id = ?").bind(id).run();
      await audit(db, actor, "themes.delete", id);
      return deps.json({ ok: true, deleted: id });
    }

    if (parts.length === 2 && parts[1] === "activate" && request.method === "POST") {
      await activate(db, actor, id);
      return deps.json({ ok: true, theme, activeId: id });
    }

    // ملف الهيدر / ملف الشريط السفلي: one uploaded file per theme and slot,
    // stored by URL (the panel uploads through the existing media route).
    if (parts.length === 2 && parts[1] === "images" && (request.method === "PUT" || request.method === "POST")) {
      const body = await readBody(request);
      const slot = typeof body.slot === "string" ? body.slot : "";
      const fileUrl = typeof body.url === "string" ? body.url.trim() : "";
      if (!["header_image", "navbar_image"].includes(slot) ||
          !/^https:\/\//i.test(fileUrl) || fileUrl.length > 2048) {
        return deps.json({ ok: false, error: "image_invalid", message: "خانة الصورة أو الشكل ده مش متاح." }, 400);
      }
      await db.prepare(
        "INSERT INTO app_theme_images (theme_id, slot, url, updated_at) VALUES (?, ?, ?, ?) " +
        "ON CONFLICT(theme_id, slot) DO UPDATE SET url = excluded.url, updated_at = excluded.updated_at"
      ).bind(id, slot, fileUrl, now()).run();
      await audit(db, actor, "themes.image", id);
      const after = await loadThemes(db);
      return deps.json({ ok: true, theme: after.themes.find((t) => t.id === id) });
    }
    if (parts.length === 3 && parts[1] === "images" && request.method === "DELETE") {
      if (!["header_image", "navbar_image"].includes(parts[2] ?? "")) {
        return deps.json({ ok: false, error: "image_invalid" }, 400);
      }
      await db.prepare("DELETE FROM app_theme_images WHERE theme_id = ? AND slot = ?")
        .bind(id, parts[2]).run();
      await audit(db, actor, "themes.image.remove", id);
      const after = await loadThemes(db);
      return deps.json({ ok: true, theme: after.themes.find((t) => t.id === id) });
    }

    return deps.json({ ok: false, error: "not_found" }, 404);
  } catch (error) {
    const message = error instanceof Error ? error.message : "";
    if (/no such table/i.test(message)) {
      return deps.json({ ok: false, error: "themes_migration_pending",
        message: "هجرة الثيمات (0080) لم تُطبق بعد على قاعدة البيانات." }, 503);
    }
    console.error("[themes] failed", message);
    return deps.json({ ok: false, error: "themes_unavailable" }, 500);
  }
}

async function activate(db: D1Database, actor: ThemesAdmin, id: string) {
  await db.prepare(
    "INSERT INTO app_theme_state (id, active_theme_id, version, updated_at, updated_by_admin_id) VALUES (1, ?, 1, ?, ?) " +
    "ON CONFLICT(id) DO UPDATE SET active_theme_id = excluded.active_theme_id, version = version + 1, updated_at = excluded.updated_at, updated_by_admin_id = excluded.updated_by_admin_id"
  ).bind(id, now(), actor.id).run();
  // Keep the legacy setting in step for anything still reading it.
  const row = await db.prepare("SELECT template_key FROM app_themes WHERE id = ? LIMIT 1")
    .bind(id).first<{ template_key: string | null }>();
  if (row?.template_key) {
    await db.prepare(
      "INSERT INTO platform_settings (setting_key, setting_value, updated_at) VALUES ('app_theme', ?, ?) " +
      "ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value, updated_at = excluded.updated_at"
    ).bind(JSON.stringify({ themeId: row.template_key, updatedAt: now(), updatedBy: actor.id }), now()).run();
  }
  await audit(db, actor, "themes.activate", id);
}

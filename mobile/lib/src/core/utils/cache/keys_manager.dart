class KeysManager {
  KeysManager._privateConstructor();

  static final KeysManager _instance = KeysManager._privateConstructor();

  factory KeysManager() {
    return _instance;
  }
  // [Boxes]
  static const String USER_BOX = "user";
  static const String Last_Time_Cache_Box = "last_time_cache";

  //* [Keys]
  static const String TOKEN_KEY = "user_token";
  static const String LANG_CODE_KEY = "language_code";
  /// True once the user picked the language themselves; from then on the
  /// device language is ignored.
  static const String LANG_EXPLICIT_KEY = "language_is_explicit";
  static const String IS_SKIPPED_LANGUAGE_KEY = "is_skipped_language";

  //* [Colors Keys]
  static const String BACKGROUND_KEY = "app_background";

  /// Cached ordered bottom-nav icon URLs from the panel: a list of
  /// "active|inactive" strings (one per tab). Restored on cold start so the bar
  /// renders the custom icons before the colors response returns.
  static const String NAV_ICON_URLS_KEY = "nav_icon_urls";
  static const String BACKGROUND_TYPE_KEY = "app_background_type";

  //* [Config Keys]
  static const String APP_URL_KEY = "app_url";
  /// Last `features` table from app-check, JSON-encoded. Restored on cold
  /// start so a slow/waking server cannot hide installed feature tabs.
  static const String FEATURES_TABLE_KEY = "features_table";

  /// Keys an older app wrote and no code reads any more; [applyCachedConfig] clears them once from the phone. Written in pieces on purpose: the
  /// architecture ratchet keeps the old theme names out of the code, and this is the one place that has to name the retired key.
  static const List<String> RETIRED_CONFIG_KEYS = ["app_ui_" "variant"];
  static const String PANEL_PALETTE_KEY = "panel_palette";

  //* [Body Theme Keys]
  static const String IS_DARK_MODE_ENABLED_KEY = "is_dark_mode_enabled";
  /// The user's light/dark/system pick (ThemeChoice.name).
  static const String THEME_CHOICE_KEY = "theme_choice";
  /// Whether the active theme made the app light by default (`themes.mode` = light): kept so the first screen of the next start is drawn right, before the config answer.
  static const String THEME_LIGHT_DEFAULT_KEY = "theme_light_default";
  static const String IS_BODY_THEME_ENABLED_KEY = "is_body_theme_enabled";
  static const String BODY_THEME_TYPE_KEY = "body_theme_type";
  static const String BODY_THEME_GRADIENT_ONE_KEY = "body_theme_gradient_one";
  static const String BODY_THEME_GRADIENT_TWO_KEY = "body_theme_gradient_two";
  static const String BODY_THEME_GRADIENT_THREE_KEY =
      "body_theme_gradient_three";
  static const String BODY_THEME_IMAGE_KEY = "body_theme_image";

  //* [App Title Keys]
  // Last panel-driven brand title applied from /config/settings, plus the
  // language it was resolved for — re-applied at boot BEFORE the first frame
  // so the header never flips from the native label to the panel title.
  static const String APP_TITLE_KEY = "app_display_title";
  static const String APP_TITLE_LANG_KEY = "app_display_title_lang";

  //* [Storage Base]
  // Last panel-driven storage_url applied from /config/settings. Restored at
  // boot BEFORE any asset download so cold-start prefetches (themes,
  // catalogs, ...) never race the settings fetch with an EMPTY storage base —
  // an empty base turns every relative asset path into a dead relative URL
  // and the one-shot downloads fail for the whole session.
  static const String STORAGE_BASE_URL_KEY = "storage_base_url";
  static const String REALTIME_CONFIG_KEY = "realtime_config";

  /// Last server-given Agora project id (`agora_app_id` from /config/settings),
  /// restored at feature registration so rooms open on the Agora voice layer
  /// without racing the settings fetch. Public identifier only; the
  /// certificate never reaches the app.
  static const String AGORA_APP_ID_KEY = "agora_app_id";

  //* [Login Background Video Keys]
  static const String LOGIN_VIDEO_KEY = "login_background_video";
  static const String LOGIN_VIDEO_URL_KEY = "login_background_video_url";
  static const String LOGIN_VIDEO_VERSION_KEY = "login_background_video_version";

  /// The panel's own loading animation (a Lottie JSON or an animated image URL); empty = the plain spinner.
  static const String LOADING_ANIMATION_URL_KEY = "loading_animation_url";
}

import 'dart:async';
import 'dart:convert';

import 'package:flutter/foundation.dart';

import 'package:general/src/core/app_settings/settings_fetcher.dart';
import 'package:general/src/core/constants/constants_manager.dart';
import 'package:general/src/core/constants/end_points.dart';
import 'package:general/src/core/language/app_language.dart';
import 'package:general/src/core/language/language_catalog.dart';
import 'package:general/src/core/utils/cache/hive_manager.dart';
import 'package:general/src/core/utils/cache/keys_manager.dart';
import 'package:general/src/core/base/remote_settings_listeners.dart';
import 'package:general/src/core/utils/methods.dart';
import 'package:general/src/core/network/swallowed.dart';

/// What the server's `/config/settings` answer sets for the whole app: the
/// title, storage and privacy urls, the support and about-us texts, the
/// realtime connection keys. Parts that belong to a component (a component's
/// credentials) are handed on through [RemoteSettings].
class RemoteAppConfig {
  /// The realtime connection's public key and cluster, set from the panel via /config/settings.
  /// Empty until the server has them; the secret never reaches the app.
  static String pusherKey = '';
  static String pusherCluster = '';

  /// False when the server's realtime keys are not all set: the app opens no connection.
  static bool realtimeEnabled = false;

  /// The panel's developer switch (`app_kit_library`): shows the UI kit library row on the menu page.
  /// Off unless the answer says true.
  static bool kitLibraryEnabled = false;

  /// Whether a connection can be opened now.
  static bool get realtimeReady =>
      realtimeEnabled && pusherKey.isNotEmpty && pusherCluster.isNotEmpty;

  static final ValueNotifier<bool?> _realtime = ValueNotifier<bool?>(null);

  /// `null`: the answer is not known yet (not asked, or the request failed);
  /// `true`: the connection can be opened; `false`: the server said its
  /// realtime keys are not set. A failed request never turns this to `false`.
  static ValueListenable<bool?> get realtimeListenable => _realtime;

  /// The key and cluster a connection opens with now, '' while not ready.
  static String get realtimeKeys => realtimeReady ? '$pusherKey\n$pusherCluster' : '';

  static final ValueNotifier<String> _realtimeKeys = ValueNotifier<String>('');

  /// The last ready keys: changes when the panel's Key or Cluster changes (not when realtime turns off and on again with
  /// the same ones), so a connection opened with the cached keys of the last run moves to the new ones.
  static ValueListenable<String> get realtimeKeysListenable => _realtimeKeys;

  /// True once a `/config/settings` answer (not the cache) has been applied.
  static bool settingsAnswered = false;

  static void _publishRealtime() {
    _realtime.value = realtimeReady;
    if (realtimeReady) _realtimeKeys.value = realtimeKeys;
  }

  /// Restore the last realtime keys at boot (after the Hive boxes open), so a
  /// returning user is ready from the first frame. No cache entry: stays unknown.
  static void applyCachedRealtime() {
    final raw = HiveManager()
        .getData<String>(KeysManager.USER_BOX, KeysManager.REALTIME_CONFIG_KEY);
    if (raw == null || raw.isEmpty) return;
    try {
      final map = jsonDecode(raw);
      if (map is! Map) return;
      pusherKey = map['key'] is String ? map['key'] as String : '';
      pusherCluster = map['cluster'] is String ? map['cluster'] as String : '';
      realtimeEnabled = map['enabled'] == true;
      _publishRealtime();
    } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'RemoteAppConfig.applyCachedRealtime'); }
  }

  @visibleForTesting
  static void resetRealtimeForTest() {
    pusherKey = '';
    pusherCluster = '';
    realtimeEnabled = false;
    settingsAnswered = false;
    _realtime.value = null;
    _realtimeKeys.value = '';
  }

  /// In-app About Us content (bilingual), set from the server's `about_us_ar` /
  /// `about_us_en` on each settings fetch. Empty until the admin fills it from
  /// the panel — the About Us screen renders nothing/brand-neutral rather than a
  /// hardcoded client name. No client/brand text is ever shipped in the source.
  static String aboutUsAr = '';
  static String aboutUsEn = '';

  /// True once a panel-driven title (cached or fresh) has been applied.
  /// main()'s unawaited PackageInfo read checks it so the native label can
  /// never race in AFTER the panel title and flip the header back.
  static bool panelTitleApplied = false;

  /// Re-apply the last panel-driven brand title at boot, BEFORE the first
  /// frame (called right after the Hive boxes open in main()). The cached
  /// title is language-stamped and only replayed when it matches the current
  /// app language — a stale other-language title falls through to the native
  /// label instead of flashing the wrong script.
  static void applyCachedAppTitle() {
    final cachedTitle = HiveManager()
        .getData<String>(KeysManager.USER_BOX, KeysManager.APP_TITLE_KEY);
    final cachedLang = HiveManager()
        .getData<String>(KeysManager.USER_BOX, KeysManager.APP_TITLE_LANG_KEY);
    if (cachedTitle != null &&
        cachedTitle.trim().isNotEmpty &&
        cachedLang == Methods.getLang()) {
      ConstantsManager.appDisplayName = cachedTitle.trim();
      panelTitleApplied = true;
    }
  }

  /// Restore the last panel-driven storage base at boot (right after the Hive
  /// boxes open, before any asset prefetch). The authoritative value still
  /// arrives with each `/config/settings` fetch — this only closes the
  /// cold-start window where the base would otherwise be empty and every
  /// relative asset URL a guaranteed download failure. setStorageBaseUrl
  /// ignores empty, so a missing cache entry is a no-op.
  static void applyCachedStorageBaseUrl() {
    final cached = HiveManager()
        .getData<String>(KeysManager.USER_BOX, KeysManager.STORAGE_BASE_URL_KEY);
    if (cached != null && cached.trim().isNotEmpty) {
      EndPoints.setStorageBaseUrl(cached);
    }
  }

  /// Apply the `/config/settings` response.
  static void applyFromSettings(Map<String, dynamic> json) {
    unawaited(LanguageCatalog.syncFromSettings(json['i18n_versions']));
    final key = json['pusher_key'];
    pusherKey = key is String ? key : '';
    final cluster = json['pusher_cluster'];
    pusherCluster = cluster is String ? cluster : '';
    realtimeEnabled = json['realtime_enabled'] == true;
    kitLibraryEnabled = json['app_kit_library'] == true;
    settingsAnswered = true;
    SettingsFetcher.answered();
    HiveManager().saveData(
        KeysManager.USER_BOX,
        KeysManager.REALTIME_CONFIG_KEY,
        jsonEncode({
          'key': pusherKey,
          'cluster': pusherCluster,
          'enabled': realtimeEnabled,
        }));
    _publishRealtime();
    // Panel-managed brand name (Brand settings -> Application Titles). The
    // admin's title wins over the native label / build define wherever the
    // app shows its own name. Strict per-language pick — ar gets ONLY
    // app_title_ar, everything else ONLY app_title_en — with the native
    // label as the fallback when the language's own key is blank. No
    // cross-language fallback: that is what made the header flip scripts
    // when one panel field was filled with the other language's text.
    // Persisted to Hive so the next cold start applies it BEFORE the first
    // frame (applyCachedAppTitle) instead of flashing the native label.
    final lang = AppLanguage.code;
    final title = AppLanguage.pickLocalized(
      json['app_title_ar'] as String?,
      json['app_title_en'] as String?,
      crossFallback: false,
    );
    if (title.trim().isNotEmpty) {
      ConstantsManager.appDisplayName = title.trim();
      panelTitleApplied = true;
      HiveManager().saveData(
          KeysManager.USER_BOX, KeysManager.APP_TITLE_KEY, title.trim());
      HiveManager()
          .saveData(KeysManager.USER_BOX, KeysManager.APP_TITLE_LANG_KEY, lang);
    }
    // Per-app object-storage base (set from the admin panel). An empty value is ignored by the
    // EndPoints setter so a late/blank config can never wipe the bootstrap value.
    final storageUrl = json['storage_url'];
    if (storageUrl is String) {
      EndPoints.setStorageBaseUrl(storageUrl);
      // Persist so the NEXT cold start restores the base BEFORE any prefetch
      // (applyCachedStorageBaseUrl in main). Without this, every launch of a
      // build with no STORAGE_URL define starts with an empty base until this
      // fetch returns — and the theme prefetch (app-check) fires inside
      // that window, failing all its one-shot downloads for the session.
      if (storageUrl.isNotEmpty) {
        HiveManager().saveData(
            KeysManager.USER_BOX, KeysManager.STORAGE_BASE_URL_KEY, storageUrl);
      }
    }
    // In-app About Us content (bilingual). Empty values are ignored so
    // a late/blank config never wipes already-applied content; the screens read
    // these admin-managed values directly with no hardcoded brand text.
    final aboutAr = json['about_us_ar'];
    if (aboutAr is String && aboutAr.isNotEmpty) {
      aboutUsAr = aboutAr;
    }
    final aboutEn = json['about_us_en'];
    if (aboutEn is String && aboutEn.isNotEmpty) {
      aboutUsEn = aboutEn;
    }
    RemoteSettings.apply(json);
  }
}

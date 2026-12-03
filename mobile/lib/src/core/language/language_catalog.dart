import 'package:general/src/core/index.dart';

/// The languages the panel has switched on, from the public `GET /i18n/languages`
/// (a bare list of `{code, native_name, direction, bundle_version, ...}`; no
/// session needed). The last answer is kept on the device, so the list is there
/// at the next start even offline. Before the first answer only [AppLanguage.builtIn]
/// is offered.
class LanguageCatalog {
  LanguageCatalog._();

  static const String _key = 'language_catalog';

  static List<AppLanguageInfo>? _languages;
  static Map<String, int> _versions = {};
  static String? _defaultCode;

  /// The language the panel marked as the default, as last read.
  static String? get defaultCode => languages == null ? null : _defaultCode;

  /// The version of [code]'s texts as the list last announced it.
  static int? versionOf(String code) {
    if (languages == null) return null;
    return _versions[code];
  }

  /// The enabled languages as last read, or null when never read.
  static List<AppLanguageInfo>? get languages =>
      _languages ??= _fromStore();

  /// The list as the answer carried it; null when the answer is not a usable list.
  static List<Map<String, dynamic>>? parse(dynamic body) {
    if (body is! List) return null;
    final rows = <Map<String, dynamic>>[];
    for (final e in body.whereType<Map>()) {
      final code = e['code'];
      final name = e['native_name'] ?? e['name'];
      final version = e['bundle_version'];
      if (code is! String || name is! String) continue;
      rows.add({
        'code': code,
        'native_name': name,
        'rtl': e['direction']?.toString().toLowerCase() == 'rtl',
        'version': version is int ? version : 0,
        'is_default': e['is_default'] == true,
      });
    }
    return rows.isEmpty ? null : rows;
  }

  static List<AppLanguageInfo>? _fromStore() {
    final stored = HiveManager().getData<List>(KeysManager.USER_BOX, _key);
    if (stored == null) return null;
    final rows = [
      for (final e in stored.whereType<Map>())
        if (e['code'] is String && e['native_name'] is String)
          Map<String, dynamic>.from(e),
    ];
    return rows.isEmpty ? null : _adopt(rows);
  }

  static List<AppLanguageInfo> _adopt(List<Map<String, dynamic>> rows) {
    _versions = {for (final r in rows) r['code'] as String: r['version'] as int};
    _defaultCode = null;
    for (final r in rows) {
      if (r['is_default'] == true) _defaultCode = r['code'] as String;
    }
    return [
      for (final r in rows)
        AppLanguageInfo(
          code: r['code'] as String,
          nativeName: r['native_name'] as String,
          isRtl: r['rtl'] == true,
        ),
    ];
  }

  /// Reads the list and keeps it. It does not touch the texts: those follow the
  /// version `/config/settings` carries ([syncFromSettings]). Returns true when
  /// the list was read. Never throws: offline keeps what was known.
  static Future<bool> load({DioFactory? dio}) async {
    try {
      final response =
          await (dio ?? di<DioFactory>()).get(EndPoints.i18nLanguages, forceRefresh: true);
      final rows = parse(response.data);
      if (rows == null) return false;
      _languages = _adopt(rows);
      await HiveManager().saveData(KeysManager.USER_BOX, _key, rows);
      AppLanguage.refreshLocales();
      return true;
    } catch (_) {
      return false;
    }
  }

  /// Before sign-in `/config/settings` is closed, so a signed-out start reads the
  /// version from the language list instead (`bundle_version`) and downloads only
  /// what changed.
  static Future<void> syncFromList({DioFactory? dio}) async {
    if (!await load(dio: dio)) return;
    final code = AppLanguage.code;
    final latest = _versions[code];
    if (latest != null && await LanguageBundles.sync(code, latest, dio: dio)) {
      await _reloadUi();
    }
  }

  /// `/config/settings` carries `i18n_versions` (`{code: version}`). When the
  /// version of the language in use differs from the stored one, only what changed
  /// is downloaded and the screen is rebuilt with it.
  static Future<void> syncFromSettings(dynamic versions, {DioFactory? dio}) async {
    if (versions is! Map) return;
    final code = AppLanguage.code;
    final latest = versions[code];
    if (latest is! int) return;
    _versions[code] = latest;
    if (await LanguageBundles.sync(code, latest, dio: dio)) await _reloadUi();
  }

  static Future<bool> _syncCode(String code, {DioFactory? dio}) {
    final latest = _versions[code];
    return latest == null ? Future.value(false) : LanguageBundles.sync(code, latest, dio: dio);
  }

  /// Makes sure [code]'s texts are on the device (downloaded the first time, only
  /// the changes after that).
  static Future<void> ensureBundle(String code) => _syncCode(code);

  static Future<void> _reloadUi() async {
    final context = navKey.currentContext;
    if (context == null || !context.mounted) return;
    // setLocale with the locale already in use does nothing, so the texts that just landed would stay unread until the screen is reopened.
    // Reload them in place: the controller reads the stored bundle again, the delegate hands it to the holder `.tr()` reads, and every
    // element is marked for a rebuild (easy_localization only tells its dependents when the locale changes, not when its texts do).
    // The language and its direction never change.
    final holder = EasyLocalization.of(context);
    final controller = holder?.delegate.localizationController;
    if (holder == null || controller == null) return;
    await controller.loadTranslations();
    await holder.delegate.load(AppLanguage.locale);
    void rebuild(Element element) {
      element.markNeedsBuild();
      element.visitChildren(rebuild);
    }

    WidgetsBinding.instance.rootElement?.visitChildren(rebuild);
  }

  /// What a language picker offers: the enabled ones, plus the one in use right now
  /// so the reader can always see where they are.
  static List<AppLanguageInfo> available() {
    final current = AppLanguage.code;
    final list = AppLanguage.supported;
    return list.any((l) => l.code == current)
        ? list
        : [...list, AppLanguage.infoFor(current)];
  }

  @visibleForTesting
  static void setForTest(List<AppLanguageInfo>? languages) => _languages = languages;
}

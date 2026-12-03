import 'package:general/src/core/index.dart';
import 'package:intl/intl.dart' as intl;

/// One language, as the app knows it.
class AppLanguageInfo {
  const AppLanguageInfo({
    required this.code,
    required this.nativeName,
    required this.isRtl,
  });

  /// ISO 639-1 code — the single identifier used everywhere: the translation
  /// asset filename, the persisted preference, and the `X-localization` header.
  final String code;

  /// The language's own name. Deliberately NOT a translation key: every locale
  /// shows "Türkçe", so adding a language never adds a string to translate.
  final String nativeName;

  /// Layout direction. Read this — never compare a code against 'ar'. Urdu is
  /// right-to-left too, and the next RTL language we add will be as well.
  final bool isRtl;

  Locale get locale => Locale(code);
}

/// The single source of truth for the app's language.
///
/// Before this existed the current language lived in two places at once —
/// easy_localization's own storage drove the UI text while a Hive key drove the
/// API header, the date format, the layout direction and the panel content.
/// They were only ever aligned by two consecutive calls in the language screen,
/// so any other path (or a failure between those calls) left the app showing
/// one language and asking the server for another.
///
/// Now there is one storage and [change] is its only writer.
class AppLanguage {
  AppLanguage._();

  /// Plural keys (zero/one/two/few/many/other) follow each language's own
  /// rules (Arabic: 3 is few, 11 is many). The package default ignores them.
  static const bool ignorePluralRules = false;

  /// The two languages the build carries, used until the panel's list has been
  /// read once. Every other language comes from the server and is kept on the
  /// device when the user picks it.
  static const List<AppLanguageInfo> builtIn = <AppLanguageInfo>[
    AppLanguageInfo(code: 'en', nativeName: 'English', isRtl: false),
    AppLanguageInfo(code: 'ar', nativeName: 'العربية', isRtl: true),
  ];

  /// What the panel has switched on (as last read), or [builtIn] before that.
  static List<AppLanguageInfo> get supported => LanguageCatalog.languages ?? builtIn;

  /// Last resort only. English needs no translation file: the lookup key IS the
  /// English text, so a miss renders correctly.
  static const String fallbackCode = 'en';

  /// One list for the life of the app: easy_localization keeps this very object,
  /// so a language the panel adds later becomes pickable without a restart.
  static final List<Locale> supportedLocales = <Locale>[
    for (final l in builtIn) l.locale,
  ];

  static void refreshLocales() {
    final wanted = <Locale>{
      for (final l in supported) l.locale,
      locale,
    };
    supportedLocales
      ..removeWhere((l) => !wanted.contains(l))
      ..addAll(wanted.where((l) => !supportedLocales.contains(l)));
  }

  static bool isSupported(String code) => supported.any((l) => l.code == code);

  static AppLanguageInfo infoFor(String code) =>
      [...supported, ...builtIn].firstWhere(
        (l) => l.code == code,
        orElse: () => builtIn.firstWhere((l) => l.code == fallbackCode),
      );

  // ─────────────────────────────── current state

  static String get code =>
      HiveManager().getData<String>(
          KeysManager.USER_BOX, KeysManager.LANG_CODE_KEY) ??
      fallbackCode;

  static AppLanguageInfo get current => infoFor(code);

  /// The locale a date is written in: [code] when Flutter has date data for it, else its base language, else English.
  /// The panel may serve a language Flutter does not carry; formatting with it would throw.
  static String get dateLocale {
    final c = code;
    if (intl.DateFormat.localeExists(c)) return c;
    final base = c.split(RegExp('[-_]')).first;
    return intl.DateFormat.localeExists(base) ? base : fallbackCode;
  }

  static bool get isRtl => current.isRtl;

  static Locale get locale => current.locale;

  /// True once the user has picked a language themselves. From then on the
  /// device language is ignored forever — their choice is the answer.
  static bool get isExplicit =>
      HiveManager().getData<bool>(
          KeysManager.USER_BOX, KeysManager.LANG_EXPLICIT_KEY) ??
      false;

  // ─────────────────────────────── device detection

  /// The device's preferred language, narrowed to one this build can serve.
  /// Returns null when none of the user's languages is supported.
  static String? deviceCode() {
    // Read through the binding, not PlatformDispatcher.instance: the binding is
    // what carries the platform's real value at runtime and the overridden one
    // under test.
    for (final locale in WidgetsBinding.instance.platformDispatcher.locales) {
      final code = _normalise(locale.languageCode);
      if (isSupported(code)) return code;
    }
    return null;
  }

  static String _normalise(String code) => code.toLowerCase();

  // ─────────────────────────────── lifecycle

  /// Resolves the startup language once, before the first frame:
  ///
  ///   explicit user choice → device language → English
  ///
  /// Must run after the Hive boxes are open and before `runApp`.
  static Future<void> initialise() async {
    if (isExplicit) return;
    await _persist(deviceCode() ?? LanguageCatalog.defaultCode ?? fallbackCode,
        explicit: false);
  }

  /// Once the panel's language list is known: keeps an explicit choice the panel
  /// still serves, otherwise picks the device language if enabled, else the
  /// panel's default.
  static Future<void> settleWithList() async {
    if (isExplicit && isSupported(code)) return;
    await _persist(
        deviceCode() ?? LanguageCatalog.defaultCode ?? supported.first.code,
        explicit: false);
    refreshLocales();
    DioFactory().updateLanguageHeader(code);
  }

  /// The only way the app language ever changes.
  ///
  /// Writes the preference, refreshes the API header and switches the UI in one
  /// step, so the three can never disagree.
  ///
  /// Returns false, and changes nothing, when the language's texts are not on the
  /// device and could not be downloaded (offline): switching anyway would leave
  /// English texts under an Arabic header.
  static Future<bool> change(
    BuildContext context,
    String code, {
    bool explicit = true,
  }) async {
    final target = infoFor(code);
    // The texts are on the device before the screen switches, so it works offline.
    await LanguageCatalog.ensureBundle(target.code);
    if (target.code != fallbackCode && !await LanguageBundles.has(target.code)) {
      return false;
    }
    await _persist(target.code, explicit: explicit);
    refreshLocales();
    DioFactory().updateLanguageHeader(target.code);
    if (context.mounted) {
      await context.setLocale(target.locale);
    }
    return true;
  }

  /// Picks between the two language columns some panel content still ships
  /// (`title_ar` / `title_en`, `description_ar` / `description_en`, …).
  ///
  /// This is a **bridge, not the destination**. Those columns cap panel content
  /// at two languages no matter how many the app speaks, so the server is being
  /// moved to a translations table that returns one already-localised field
  /// (Layer 2 of DESIGN-language-system.md). Until that lands, every caller
  /// goes through here so there is exactly one place to change — instead of the
  /// `== 'ar'` checks that were scattered across models, blocs and screens.
  /// [crossFallback] false means: if the reader's column is blank, render
  /// nothing rather than the other language's text. The app title needs that —
  /// falling back there once flipped the header's script when the panel filled
  /// only one of the two fields.
  static String pickLocalized(
    String? arabic,
    String? english, {
    bool crossFallback = true,
  }) {
    final preferred = code == 'ar' ? arabic : english;
    if (!crossFallback) return preferred ?? '';
    // Skip empties as well as nulls: a column the panel left blank must fall
    // through to a language that has text, never render as a blank label.
    for (final candidate in [preferred, english, arabic]) {
      if (candidate != null && candidate.isNotEmpty) return candidate;
    }
    return '';
  }

  static Future<void> _persist(String code, {required bool explicit}) async {
    await HiveManager()
        .saveData(KeysManager.USER_BOX, KeysManager.LANG_CODE_KEY, code);
    await HiveManager()
        .saveData(KeysManager.USER_BOX, KeysManager.LANG_EXPLICIT_KEY, explicit);
  }
}

import 'package:general/src/core/index.dart';

/// The texts half of the first start (`AppBoot` holds the screen back for it and for the colours). The app ships no
/// translation file, so before the first screen the texts of one language have to be on the device: the device language
/// when the panel has it enabled, else the panel's default. Every later start finds the texts stored and skips this.
class LanguageBoot {
  LanguageBoot._();

  /// True when the texts of the language in use are already on the device.
  static Future<bool> isReady() => LanguageBundles.has(AppLanguage.code);

  /// One try: the language list, the language to use, its texts. False when any of
  /// them could not be read.
  static Future<bool> attempt({DioFactory? dio}) async {
    if (LanguageCatalog.languages == null &&
        !await LanguageCatalog.load(dio: dio)) {
      return false;
    }
    await AppLanguage.settleWithList();
    final code = AppLanguage.code;
    final latest = LanguageCatalog.versionOf(code);
    if (latest == null) return false;
    await LanguageBundles.sync(code, latest, dio: dio);
    return LanguageBundles.has(code);
  }
}

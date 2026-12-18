import 'dart:convert';
import 'dart:io';

import 'package:easy_localization/src/localization.dart';
import 'package:easy_localization/src/translations.dart';
import 'package:general/src/core/index.dart';
import 'package:intl/date_symbol_data_local.dart' show initializeDateFormatting;

import 'translation_files.dart';

/// The chat's Arabic is delivered by the server (each module keeps `Resources/i18n/app/ar.json`), so a screenshot in the real Arabic
/// needs the server checkout: CHAT_I18N_ROOT names its `Modules` folder. Null when it is not set (the shot tool then draws English).
String? get shotArabicRoot {
  final root = Platform.environment['CHAT_I18N_ROOT'];
  return root == null || root.isEmpty ? null : root;
}

const _chatModules = ['Chat', 'ChatChannels', 'ChatGroups', 'ChatStories', 'CustomerService'];

/// Loads the server's Arabic (every module's app texts, then the chat modules again as a check that they are there) as easy_localization, and puts Arabic in the Hive language key
/// (the Hive box must already be open on a temp folder), so `.tr()`, the clock and `AppLanguage.isRtl` all answer as on a phone.
Future<void> useRealArabic(String modulesRoot) async {
  final map = <String, dynamic>{...translationsOf('ar', serverRepo: '$modulesRoot/..')};
  // The base words (All, Yesterday...) are the server's own file, next to the Modules folder.
  final base = File('$modulesRoot/../resources/lang/ar.json');
  if (base.existsSync()) map.addAll(jsonDecode(base.readAsStringSync()) as Map<String, dynamic>);
  for (final m in _chatModules) {
    final f = File('$modulesRoot/$m/Resources/i18n/app/ar.json');
    if (!f.existsSync()) throw StateError('missing ${f.path}');
    map.addAll(jsonDecode(f.readAsStringSync()) as Map<String, dynamic>);
  }
  Localization.load(const Locale('ar'), translations: Translations(map));
  await initializeDateFormatting('ar');
  await Hive.box(KeysManager.USER_BOX).put(KeysManager.LANG_CODE_KEY, 'ar');
}

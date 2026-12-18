import 'dart:convert';
import 'dart:io';

/// The app texts of one language the way the server hands them to the app. **The app ships no translation file:**
/// the texts are the server's own, read from the backend checkout named by I18N_SERVER_REPO (or [serverRepo]):
/// `database/i18n/app/<code>.json` (the base) and every `Modules/*/Resources/i18n/app/<code>.json` (the features).
/// Read the way tools/i18n_coverage.py reads them: the base file is read last and wins over a module's, and a blank
/// value never replaces a written one. English has no file anywhere (the key is the English text), so it is empty.
/// A test that needs another language without a server checkout fails here, saying so, instead of on an Arabic it never got.
Map<String, dynamic> translationsOf(String code, {String? serverRepo}) {
  if (code == 'en') return <String, dynamic>{};
  final root = serverRepo ?? Platform.environment['I18N_SERVER_REPO'];
  if (root == null || root.isEmpty) {
    throw StateError('translationsOf("$code") reads the server texts: set I18N_SERVER_REPO to the backend checkout');
  }
  final files = <File>[];
  final modules = Directory('$root/Modules');
  if (modules.existsSync()) {
    final dirs = modules.listSync().whereType<Directory>().toList()..sort((a, b) => a.path.compareTo(b.path));
    for (final d in dirs) {
      files.add(File('${d.path}/Resources/i18n/app/$code.json'));
    }
  }
  files.add(File('$root/database/i18n/app/$code.json'));
  final out = <String, dynamic>{};
  for (final f in files) {
    if (!f.existsSync()) continue;
    final data = jsonDecode(f.readAsStringSync()) as Map<String, dynamic>;
    data.forEach((k, v) {
      if (v is String && (v.trim().isNotEmpty || !out.containsKey(k))) out[k] = v;
    });
  }
  return out;
}

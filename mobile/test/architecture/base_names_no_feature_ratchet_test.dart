import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

import '../support/feature_catalog.dart';

/// The base names no feature. Every file under the base paths that still
/// carries the name of a feature is counted
/// here, per file and per feature, and the count only goes DOWN: a base file
/// may not gain a mention (nor may a new base file carry one), and a file whose
/// count dropped must lower its line in base_names_baseline.json in the same
/// commit (UPDATE_NAMES_BASELINE=1 rewrites it). The goal is an empty file.
///
/// The words are matched in code only: comments, imports/exports/parts are left
/// out. A word that is also plain English counts too; the line is deleted from the
/// baseline when the file is read and found to be the base's own use of the word.
///
/// The words are not listed here: each feature declares its own (`guard:` lines of its
/// feature.yaml) and they are read from the features that are there. A base-only copy has
/// none, so there is nothing to look for.
const _roots = [
  'lib/src/core',
  'lib/src/features/layout',
  'lib/src/features/ui_theme',
  'lib/src/features/user_search',
  'lib/src/features/auth',
  'lib/src/features/setting',
  'lib/main.dart',
];

final List<FeatureDecl> _decls = featureDecls();

final Map<String, RegExp> _names = {
  for (final f in _decls)
    for (final g in f.guards.entries) g.key: RegExp(g.value),
};

/// Text that looks like a feature's name and is not (`guard_ok:` of the feature.yaml files).
final RegExp? _notAFeature = () {
  final parts = [for (final f in _decls) ...f.guardOk];
  return parts.isEmpty ? null : RegExp(parts.join('|'));
}();

/// Files a feature's words do not apply to (`guard_skip:`), per guard name.
final Map<String, List<String>> _skipFiles = {
  for (final f in _decls)
    for (final g in f.guards.keys) g: f.guardSkip,
};

String _code(String text) {
  final out = <String>[];
  for (final line in text.split('\n')) {
    final s = line.trim();
    if (s.startsWith('//') || s.startsWith('*')) continue;
    if (s.startsWith('import ') || s.startsWith('export ') || s.startsWith('part ')) continue;
    final code = line.replaceAll(RegExp(r'//.*$'), '');
    out.add(_notAFeature == null ? code : code.replaceAll(_notAFeature!, ''));
  }
  return out.join('\n');
}

Map<String, Map<String, int>> _measure() {
  final result = <String, Map<String, int>>{};
  void scan(File f) {
    final path = f.path.replaceAll(r'\', '/');
    if (!path.endsWith('.dart')) return;
    final code = _code(f.readAsStringSync().replaceAll('\r\n', '\n'));
    final hits = <String, int>{};
    _names.forEach((name, re) {
      if ((_skipFiles[name] ?? const []).any(path.endsWith)) return;
      final n = re.allMatches(code).length;
      if (n > 0) hits[name] = n;
    });
    if (hits.isNotEmpty) result[path] = hits;
  }

  for (final root in _roots) {
    if (File(root).existsSync()) {
      scan(File(root));
    } else if (Directory(root).existsSync()) {
      for (final e in Directory(root).listSync(recursive: true)) {
        if (e is File && !e.uri.pathSegments.last.startsWith('zz_')) scan(e);
      }
    }
  }
  return result;
}

void main() {
  final baselineFile = File('test/architecture/base_names_baseline.json');
  final now = _measure();

  // The rewrite only LOWERS: a line stays at the smaller of the old and the
  // measured count, a line that reached zero goes, and a mention that was not
  // in the baseline is never added (the first test still fails on it).
  if (Platform.environment['UPDATE_NAMES_BASELINE'] == '1') {
    final old = (jsonDecode(baselineFile.readAsStringSync()) as Map<String, dynamic>)
        .map((k, v) => MapEntry(k, (v as Map<String, dynamic>).map((n, c) => MapEntry(n, c as int))));
    final lowered = <String, Map<String, int>>{};
    for (final file in old.keys.toList()..sort()) {
      final kept = <String, int>{};
      old[file]!.forEach((name, allowed) {
        final count = now[file]?[name] ?? 0;
        final next = count < allowed ? count : allowed;
        if (next > 0) kept[name] = next;
      });
      if (kept.isNotEmpty) lowered[file] = kept;
    }
    baselineFile.writeAsStringSync(
        '${const JsonEncoder.withIndent('  ').convert(lowered)}\n');
  }

  final baseline = (jsonDecode(baselineFile.readAsStringSync()) as Map<String, dynamic>)
      .map((k, v) => MapEntry(k, (v as Map<String, dynamic>).map((n, c) => MapEntry(n, c as int))));

  test('no base file gains a feature name, and no new base file carries one', () {
    final grew = <String>[];
    now.forEach((file, hits) {
      hits.forEach((name, count) {
        final allowed = baseline[file]?[name] ?? 0;
        if (count > allowed) grew.add('$file: $name $count > $allowed');
      });
    });
    expect(grew, isEmpty,
        reason: 'the base names no feature: reach it through a place or a registry, '
            'do not add a mention (lower counts only)');
  });

}

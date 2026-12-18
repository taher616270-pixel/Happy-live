// `lib/src/core` must not import `lib/src/features`. Core reaches a feature
// only through a contract it owns (FeatureModule, a static handler a module
// installs, a route parameter the feature interprets) — never by URI.
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:path/path.dart' as p;

/// Nothing is exempt: `core` imports no feature.
const Set<String> allowedUntil95Merges = {};

const String _core = 'lib/src/core';
const String _features = 'lib/src/features/';

/// Every `import`/`export` directive in [source], comments skipped, with each
/// URI it names (conditional imports name several).
Iterable<({int line, String directive, List<String> uris})> directives(
  String source,
) sync* {
  final lines = source.split('\n');
  var inBlockComment = false;
  for (var i = 0; i < lines.length; i++) {
    var text = lines[i].trim();
    if (inBlockComment) {
      final end = text.indexOf('*/');
      if (end < 0) continue;
      inBlockComment = false;
      text = text.substring(end + 2).trim();
    }
    if (text.startsWith('/*')) {
      final end = text.indexOf('*/', 2);
      if (end < 0) {
        inBlockComment = true;
        continue;
      }
      text = text.substring(end + 2).trim();
    }
    if (text.startsWith('//')) continue;
    if (!RegExp(r'^(import|export)\s').hasMatch(text)) continue;

    // A directive may wrap; read on to its terminating `;`.
    final start = i;
    var directive = text;
    while (!directive.contains(';') && i + 1 < lines.length) {
      directive += ' ${lines[++i].trim()}';
    }
    final uris =
        RegExp(
          r'''['"]([^'"]+)['"]''',
        ).allMatches(directive).map((m) => m.group(1)!).toList();
    yield (line: start + 1, directive: directive, uris: uris);
  }
}

/// The repo-relative path [uri] resolves to from [fromFile], or null when it
/// points outside this package (dart:, other packages).
String? resolve(String uri, String fromFile) {
  if (uri.startsWith('package:general/')) {
    return p.url.normalize('lib/${uri.substring('package:general/'.length)}');
  }
  if (uri.contains(':')) return null;
  return p.url.normalize(p.url.join(p.url.dirname(fromFile), uri));
}

/// `file:line: directive` for every core directive that reaches into features.
List<String> coreImportsOfFeatures(Directory root) {
  final offenders = <String>[];
  final coreDir = Directory(p.join(root.path, _core));
  for (final entity in coreDir.listSync(recursive: true)) {
    if (entity is! File || !entity.path.endsWith('.dart') || entity.uri.pathSegments.last.startsWith('zz_')) continue;
    final rel = p.relative(entity.path, from: root.path).replaceAll(r'\', '/');
    for (final d in directives(entity.readAsStringSync())) {
      if (d.uris.any((u) => resolve(u, rel)?.startsWith(_features) ?? false)) {
        offenders.add('$rel:${d.line}: ${d.directive}');
      }
    }
  }
  offenders.sort();
  return offenders;
}

void main() {
  test('lib/src/core imports nothing from lib/src/features', () {
    final offenders =
        coreImportsOfFeatures(Directory.current)
            .where((o) => !allowedUntil95Merges.contains(o.split(':').first))
            .toList();

    expect(
      offenders,
      isEmpty,
      reason:
          'core must not import features — invert the dependency '
          '(a contract in core the feature installs from its FeatureModule), '
          'move generic code into core, or move feature code into its '
          'feature:\n${offenders.join('\n')}',
    );
  });

}

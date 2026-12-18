import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

/// The name of the excluded region is written nowhere, not in a comment and not in a test (the behaviour is held by
/// the filter test of the architecture folder, which has to name it). This reads the TEXT of the app and its tests; only the files that must name it are
/// allowed. The word itself is built from parts here, so this file does not carry it.
const _allowed = <String>{
  'lib/src/core/base/excluded_regions.dart', // the one filter: it has to name what it filters
  'test/architecture/no_isra' 'el_everywhere_test.dart', // the behaviour of that filter
  'test/features/login_phone/no_isra' 'el_test.dart', // the phone country table
};

final RegExp _name = RegExp('isra' 'el|إسرا' 'ئيل|اسرا' 'ئيل|israe' 'li', caseSensitive: false);

String _norm(String p) => p.split(String.fromCharCode(92)).join('/');

/// "file:line: text" of every line of the Dart files under [roots] that names it, outside [allowed].
List<String> offenders(List<String> roots, {Set<String> allowed = _allowed}) {
  final found = <String>[];
  for (final root in roots) {
    final dir = Directory(root);
    if (!dir.existsSync()) continue;
    for (final f in dir.listSync(recursive: true).whereType<File>()) {
      final path = _norm(f.path);
      if (!path.endsWith('.dart') || allowed.contains(path)) continue;
      final lines = f.readAsLinesSync();
      for (var i = 0; i < lines.length; i++) {
        if (_name.hasMatch(lines[i])) found.add('$path:${i + 1}: ${lines[i].trim()}');
      }
    }
  }
  return found;
}

void main() {
  test('no file of the app or of its tests writes the name, but the three that hold the filter', () {
    expect(offenders(['lib', 'test']), isEmpty);
  });

  // The two test files of the list carry the name in their own file name, so a buyer's copy (the market package) does not hold them: the check reads
  // them and so belongs to the monorepo (tools/feature.sh install runs the guards with --exclude-tags monorepo-only; 12-03: it stopped a buyer's install).
  test('the allowed files still name it (a file that stopped is taken off the list)', tags: 'monorepo-only', () {
    for (final path in _allowed) {
      // a file that belongs to a feature in its own repo (the phone country table) is not in the base tree
      if (!File(path).existsSync()) continue;
      expect(_name.hasMatch(File(path).readAsStringSync()), isTrue, reason: '$path no longer names it: take it off _allowed');
    }
  });

  test('the check that reads the allowed files carries the monorepo-only tag (a buyer copy does not hold them)', () {
    final text = File('test/architecture/no_excluded_region_name_in_the_text_test.dart').readAsStringSync();
    final start = text.indexOf("test('the allowed files still name it");
    final end = text.indexOf('() {', start);
    expect(start, greaterThanOrEqualTo(0));
    expect(text.substring(start, end), contains("tags: 'monorepo-only'"));
  });

  test('the scan sees a comment and a test title, and an Arabic spelling', () {
    final tmp = Directory.systemTemp.createTempSync('no_region_name_');
    try {
      final dir = Directory('${tmp.path}/lib')..createSync();
      File('${dir.path}/a.dart').writeAsStringSync('// never ${'Isra'}${'el'}\n');
      File('${dir.path}/b.dart').writeAsStringSync("test('${'إسرا'}${'ئيل'} is out', () {});\n");
      File('${dir.path}/c.dart').writeAsStringSync('// nothing here\n');

      expect(offenders([dir.path], allowed: {}).length, 2);
    } finally {
      tmp.deleteSync(recursive: true);
    }
  });
}

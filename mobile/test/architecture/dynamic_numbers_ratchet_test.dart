import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

import 'arch_scope.dart';

/// One number formatter for the whole app: `AppNum` (core/utils/app_num.dart).
/// A coin / diamond / point figure goes through `AppNum.adaptive` (small ones in
/// full with grouping, from 100,000 shortened: 12.5K, 1.2M, 1B) and a plain
/// count through `AppNum.compact`. A screen that writes its own thousands
/// separator with `NumberFormat`, or its own K/M/B table, gives the same
/// number a different shape from the screen next to it and does not follow the
/// app's setting.
///
/// This counts those private formatters per file under lib/src; the count may
/// only go DOWN. `dynamic_numbers_baseline.json` is the ceiling, a file that
/// is not in it has a ceiling of zero (base files are all at zero), and the
/// one formatter itself is exempt.
///
/// After moving a file to `AppNum`, run with `UPDATE_DYNAMIC_NUMBERS=1` to
/// lower the ceiling (it never raises one); `=init` writes the current counts.
// Q is a quote (single or double), U a unit letter in either case.
final _private = RegExp(
  [
    r'\bNumberFormat\b(?!\s*(?:show|;))', // a hand-made thousands separator
    r'MapEntry\(\s*Q U Q', // MapEntry('K', 1e3), MapEntry("k", ...)
    r'\(\s*[\d_]{4,}\s*,\s*Q U Q\s*\)', // a tuple table: (1000000, 'M')
    r'Q(?:suffix|unit|symbol)Q\s*:\s*Q U Q', // {'suffix': 'M'}
    r'\}U Q', // '${n ~/ 1000}K', "${x}m"
    r'Q U Q\s*,\s*Q U Q', // ['', 'K', 'M']: a unit list
  ].join('|').replaceAll(' ', '').replaceAll('Q', r'[\x27\x22]').replaceAll('U', '[kKmMbBtTqQ]'),
);

/// How many lines of [source] write a number by hand. Comments, strings that
/// are only an import and `DateFormat` do not count.
int countPrivateFormatters(String source) {
  final code = source
      .replaceAll(String.fromCharCode(13), '')
      .replaceAll(RegExp(r'/\*[\s\S]*?\*/'), ' ')
      .replaceAll(RegExp(r'(?<!:)//[^\n]*'), '');
  var n = 0;
  for (final line in code.split('\n')) {
    final t = line.trimLeft();
    if (t.startsWith('import ') || t.startsWith('export ')) continue;
    if (_private.hasMatch(line)) n++;
  }
  return n;
}

void main() {
  String norm(String p) => p.replaceAll(r'\', '/');

  group('countPrivateFormatters', () {
    test('counts a hand-made separator, a K/M/B table and a K/M/B suffix', () {
      expect(countPrivateFormatters("final s = NumberFormat.decimalPattern('en').format(n);"), 1);
      expect(countPrivateFormatters("final s = intl.NumberFormat('#,###').format(n);"), 1);
      expect(countPrivateFormatters("const u = [MapEntry('K', 1e3)];"), 1);
      expect(countPrivateFormatters("final u = [{'suffix': 'M', 'value': 1e6}];"), 1);
      expect(countPrivateFormatters(r"return '${(p / 1000).toStringAsFixed(1)}K';"), 1);
    });
    test('every shape that slipped through before is caught', () {
      expect(countPrivateFormatters("const u = [(1000000, 'M'), (1000, 'K')];"), 1, reason: 'tuple table');
      expect(countPrivateFormatters('const u = [(1_000_000_000, "B")];'), 1, reason: 'tuple table, digits with _');
      expect(countPrivateFormatters('final u = [MapEntry("K", 1e3)];'), 1, reason: 'MapEntry in double quotes');
      expect(countPrivateFormatters("final u = [MapEntry('k', 1e3)];"), 1, reason: 'lower-case k');
      expect(countPrivateFormatters(r"return '${n ~/ 1000}K';"), 1, reason: 'integer division then K');
      expect(countPrivateFormatters(r"return '${n ~/ 1000}k';"), 1, reason: 'lower-case k suffix');
      expect(countPrivateFormatters(r'return "${n ~/ 1000000}M";'), 1, reason: 'double quotes');
      expect(countPrivateFormatters("const units = ['', 'K', 'M', 'B'];"), 1, reason: 'unit list');
      expect(countPrivateFormatters('const units = ["", "k", "m"];'), 1, reason: 'unit list, double quotes');
      expect(countPrivateFormatters('final u = {"suffix": "B"};'), 1, reason: 'suffix map, double quotes');
    });
    test('an import, a comment, a date format and AppNum do not count', () {
      expect(countPrivateFormatters("import 'package:intl/intl.dart' show NumberFormat;"), 0);
      expect(countPrivateFormatters("// NumberFormat.decimalPattern('en')\nfinal a = 1;"), 0);
      expect(countPrivateFormatters("final d = DateFormat('yyyy').format(t);"), 0);
      expect(countPrivateFormatters('final s = AppNum.adaptive(balance);'), 0);
    });
  });

  Map<String, int> count() {
    final result = <String, int>{};
    for (final entity in Directory('lib/src').listSync(recursive: true)) {
      if (entity is! File || !entity.path.endsWith('.dart')) continue;
      if (entity.path.endsWith('.g.dart') || entity.path.endsWith('.freezed.dart')) continue;
      final rel = norm(entity.path).split('lib/src/').last;
      if (rel == 'core/utils/app_num.dart') continue;
      final n = countPrivateFormatters(entity.readAsStringSync());
      if (n > 0) result[rel] = n;
    }
    return result;
  }

  final baselineFile = File('test/architecture/dynamic_numbers_baseline.json');
  Map<String, int> readBaseline() => (jsonDecode(baselineFile.readAsStringSync()) as Map<String, dynamic>)
      .map((k, v) => MapEntry(k, v as int));

  test('no file writes numbers by hand more often than its ceiling', tags: 'look-ratchet', () {
    final baseline = readBaseline();
    final now = count();

    final mode = Platform.environment['UPDATE_DYNAMIC_NUMBERS'];
    if (mode != null && mode.isNotEmpty) {
      final keep = <String, int>{
        for (final e in now.entries)
          if (mode == 'init' || e.value <= (baseline[e.key] ?? 0)) e.key: e.value,
      };
      final sorted = Map.fromEntries(keep.entries.toList()..sort((a, b) => a.key.compareTo(b.key)));
      baselineFile.writeAsStringSync('${const JsonEncoder.withIndent('  ').convert(sorted)}\n');
      return;
    }

    final over = <String>[
      for (final e in now.entries)
        if (e.value > (baseline[e.key] ?? 0))
          '${e.key}: ${e.value} private formatters, ceiling ${baseline[e.key] ?? 0} '
              '(use AppNum.adaptive for coins/diamonds/points, AppNum.compact for counts)',
    ];
    expect(ArchScope.fromEnvironment().mine(over), isEmpty, reason: over.join('\n'));
  });

  test('the ceiling file names real files only, and no stale ceiling', tags: 'monorepo-only', () {
    final baseline = readBaseline();
    final now = count();
    final stale = <String>[
      for (final e in baseline.entries)
        if (!File('lib/src/${e.key}').existsSync())
          '${e.key}: file is gone'
        else if ((now[e.key] ?? 0) < e.value)
          '${e.key}: now ${now[e.key] ?? 0}, ceiling ${e.value} (run UPDATE_DYNAMIC_NUMBERS=1 to lower it)',
    ];
    expect(ArchScope.fromEnvironment().paidOff(stale), isEmpty, reason: stale.join('\n'));
  });
}

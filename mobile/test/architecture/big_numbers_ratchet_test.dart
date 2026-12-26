import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

import 'arch_scope.dart';

/// Coins, diamonds, points, exp, balances, prices, targets and ranking totals
/// reach 100 billion and past (clients price $1 at 10-50 million coins). A
/// value read with `as int` throws when the server sends 1.0E+11 or
/// "100000000000.00"; one read with `.toInt()` after a `double` loses units
/// past 2^53; `int.parse`/`int.tryParse` throw or give null on "1.5" and
/// "1.0E+11", and `double.parse`/`as double`/`.toDouble()` lose units past
/// 2^53. The reader for these is `AppNum.toInt64` /
/// `parseValue<int>` (core), so the count of the old reads per file under lib/src
/// may only go DOWN: `big_numbers_baseline.json` is that ceiling.
///
/// A file not in the baseline has a ceiling of zero.
///
/// After fixing a file, run with `UPDATE_BIGNUM_BASELINE=1` to lower the
/// ceiling (it never raises one). `UPDATE_BIGNUM_BASELINE=init` writes the
/// current counts as they are, for the first baseline only.
final _money = RegExp(
  r'coin|diamond|(?<!end)point(?!er)|exp(?!and|ire|ort|licit|ression|ected|lor|er|ense)|balance|price|target|total|score|amount|gold|reward|wallet|bonus|usd',
  caseSensitive: false,
);
final _risky = RegExp(
  r'\bas int\b|\.toInt\(\)|\bint\.(?:parse|tryParse)\(|\bdouble\.(?:parse|tryParse)\(|\bnum\.(?:parse|tryParse)\(|\bas double\b|\bas num\b|\.toDouble\(\)',
);

/// How many statements/arguments in [source] read a money-like name with one
/// of the lossy reads. A read written over several lines
/// (`json['coins']` then `as int` on the next) is one chunk: the source is
/// cut at `;`, `{`, `}` and `,`, not at line ends, and comments are dropped.
int countRisky(String source) {
  final code = source
      .replaceAll(String.fromCharCode(13), '')
      .replaceAll(RegExp(r'/\*[\s\S]*?\*/'), ' ')
      .replaceAll(RegExp(r'(?<!:)//[^\n]*'), '');
  var n = 0;
  for (final chunk in code.split(RegExp(r'[;{},]'))) {
    if (_money.hasMatch(chunk) && _risky.hasMatch(chunk)) n++;
  }
  return n;
}

void main() {
  String norm(String p) => p.replaceAll(r'\', '/');

  group('countRisky', () {
    test('catches a read split over two lines', () {
      expect(countRisky("final a = json['coins']\n    as int;"), 1);
      expect(countRisky("final a = (json['wallet_total'] ?? 0)\n  .toInt();"), 1);
    });
    test('catches the newer names and every lossy read', () {
      expect(countRisky("final a = json['gold'] as int;"), 1);
      expect(countRisky("final a = int.parse(reward);"), 1);
      expect(countRisky("final a = double.tryParse(bonus);"), 1);
      expect(countRisky("final a = usd.toDouble();"), 1);
      expect(countRisky("final a = json['wallet'] as num;"), 1);
    });
    test('two arguments of one call count separately; a comment counts for nothing', () {
      expect(countRisky("M(coins: j['coins'] as int, gold: j['gold'] as int)"), 2);
      expect(countRisky("// coins as int\nfinal a = 1;"), 0);
      expect(countRisky("final a = json['id'] as int;"), 0);
      expect(countRisky("final a = json['coins'] ?? 0;"), 0);
    });
  });

  Map<String, int> count() {
    final result = <String, int>{};
    for (final entity in Directory('lib/src').listSync(recursive: true)) {
      if (entity is! File || !entity.path.endsWith('.dart')) continue;
      if (entity.path.endsWith('.g.dart') || entity.path.endsWith('.freezed.dart')) continue;
      final rel = norm(entity.path).split('lib/src/').last;
      final n = countRisky(entity.readAsStringSync());
      if (n > 0) result[rel] = n;
    }
    return result;
  }

  final baselineFile = File('test/architecture/big_numbers_baseline.json');
  Map<String, int> readBaseline() => (jsonDecode(baselineFile.readAsStringSync()) as Map<String, dynamic>)
      .map((k, v) => MapEntry(k, v as int));

  test('no feature file reads money-like fields with more int/double reads than its ceiling', () {
    final baseline = readBaseline();
    final now = count();

    final mode = Platform.environment['UPDATE_BIGNUM_BASELINE'];
    if (mode != null && mode.isNotEmpty) {
      final keep = <String, int>{
        for (final e in now.entries)
          if (mode == 'init' || e.value <= (baseline[e.key] ?? 0)) e.key: e.value,
      };
      final sorted = Map.fromEntries(keep.entries.toList()..sort((a, b) => a.key.compareTo(b.key)));
      baselineFile.writeAsStringSync('${const JsonEncoder.withIndent('  ').convert(sorted)}\n');
      return;
    }

    final over = <String>[];
    for (final e in now.entries) {
      final ceiling = baseline[e.key] ?? 0;
      if (e.value > ceiling) {
        over.add('${e.key}: ${e.value} reads, ceiling $ceiling '
            '(use AppNum.toInt64 / parseValue<int>; a new file starts at 0)');
      }
    }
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
          '${e.key}: now ${now[e.key] ?? 0}, ceiling ${e.value} (run UPDATE_BIGNUM_BASELINE=1 to lower it)',
    ];
    expect(ArchScope.fromEnvironment().paidOff(stale), isEmpty, reason: stale.join('\n'));
  });
}

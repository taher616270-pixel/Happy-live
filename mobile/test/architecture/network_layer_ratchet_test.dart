import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

import 'arch_scope.dart';

/// One network layer: a request leaves the app through `core/network` (ApiClient on top of DioFactory) and a failure is
/// reported there (`logSwallowed`, `NetworkExceptions`, `AppErrorView.failure`), not handled in each feature its own way.
///
/// Three things are counted per zone (a feature folder, or `core`, `components`, `other`) outside `lib/src/core/network`:
///  * `dioRaw`     - a raw Dio: `Dio(...)`, a `Dio` typed field, `DioFactory().dio` (its exceptions and types are not a client).
///  * `dioFactory` - a use of `DioFactory` itself (new code goes through `ApiClient`).
///  * `emptyCatch` - a `catch`/`on`/`catchError` that does nothing with the failure (a comment is not a use).
/// The count in network_layer_baseline.json only goes DOWN: a zone may not gain one, a zone not in the file starts at 0
/// (UPDATE_NETWORK_LAYER_BASELINE=1 lowers it after a feature converted, and never raises it; a count that dropped
/// without the file being lowered fails as stale). The base (`core`, `components`, `other`) is
/// converted: raw Dio and empty catches are 0 there outright, whatever the baseline says.
const _metrics = ['dioRaw', 'dioFactory', 'emptyCatch'];

final _dioRaw = RegExp(
  r"\bDio\(|\bDio\??\s+\w|<Dio>|DioFactory\(\)\.dio\b|\.dio\.(?:get|post|put|patch|delete|request|download|fetch)\(",
);
final _dioFactory = RegExp(r'\bDioFactory\b');

/// What may sit inside a body that does nothing: blanks, a lone `;`, a block comment, a trailing line comment.
const _nothing = r'(?:\s|;|/\*[\s\S]*?\*/|//[^\n]*)*';
final _emptyCatch = RegExp(
  // ignore: prefer_interpolation_to_compose_strings
  r'catch\s*\(\s*\w+(?:\s*,\s*\w+)?\s*\)\s*\{' + _nothing + r'\}'
  // ignore: prefer_interpolation_to_compose_strings
  r'|\bon\s+\w+(?:<[^>]*>)?\s*\{' + _nothing + r'\}'
  r'|catchError\(\s*\(\s*\w*\s*(?:,\s*\w+\s*)?\)\s*(?:\{' + _nothing + r'\}|=>\s*(?:null|\{\}))',
);

String _withoutComments(String source) => source
    .replaceAll('\r\n', '\n')
    .split('\n')
    .where((l) => !l.trimLeft().startsWith('//'))
    .join('\n');

Map<String, int> measureSource(String source) {
  final text = _withoutComments(source);
  return {
    'dioRaw': _dioRaw.allMatches(text).length,
    'dioFactory': _dioFactory.allMatches(text).length,
    'emptyCatch': _emptyCatch.allMatches(text).length,
  };
}

String? zoneOf(String path) {
  final p = path.replaceAll(r'\', '/');
  if (p.contains('lib/src/core/network/')) return null;
  final feature = RegExp(r'lib/src/features/([^/]+)/').firstMatch(p);
  if (feature != null) return 'features/${feature.group(1)}';
  if (p.contains('lib/src/core/')) return 'core';
  if (p.contains('lib/src/components/')) return 'components';
  return 'other';
}

Map<String, Map<String, int>> measureTree() {
  final result = <String, Map<String, int>>{};
  for (final e in Directory('lib').listSync(recursive: true)) {
    if (e is! File || !e.path.endsWith('.dart')) continue;
    final zone = zoneOf(e.path);
    if (zone == null) continue;
    final counts = measureSource(e.readAsStringSync());
    final into = result.putIfAbsent(zone, () => {for (final m in _metrics) m: 0});
    counts.forEach((k, v) => into[k] = into[k]! + v);
  }
  return Map.fromEntries(result.entries.toList()..sort((a, b) => a.key.compareTo(b.key)));
}

/// What the baseline becomes after a conversion: every count the smaller of now and before, zeros left out. Never higher.
Map<String, Map<String, int>> lowered(Map<String, Map<String, int>> now, Map<String, Map<String, int>> baseline) {
  final result = <String, Map<String, int>>{};
  for (final z in baseline.entries) {
    final kept = <String, int>{};
    for (final m in _metrics) {
      final value = [z.value[m] ?? 0, now[z.key]?[m] ?? 0].reduce((a, b) => a < b ? a : b);
      if (value > 0) kept[m] = value;
    }
    if (kept.isNotEmpty) result[z.key] = kept;
  }
  return Map.fromEntries(result.entries.toList()..sort((a, b) => a.key.compareTo(b.key)));
}

/// A feature that is not in the tree (an install without it) has no count to compare: absent is not zero.
bool zoneInstalled(String zone) {
  final m = RegExp(r'^features/(.+)$').firstMatch(zone);
  return m == null || Directory('lib/src/features/${m.group(1)}').existsSync();
}

/// The zones whose count dropped below the baseline: the file still allows what is gone, so a regrowth would pass.
List<String> staleBaseline(
  Map<String, Map<String, int>> now,
  Map<String, Map<String, int>> baseline, {
  bool Function(String zone)? installed,
}) => [
      for (final z in baseline.entries)
        if ((installed ?? zoneInstalled)(z.key))
          for (final m in _metrics)
            if ((now[z.key]?[m] ?? 0) < (z.value[m] ?? 0))
              '${z.key}: $m is ${now[z.key]?[m] ?? 0}, baseline still ${z.value[m]}',
    ];

/// The zones whose count grew past the baseline (a missing zone or metric is 0, a lower count is fine).
List<String> networkLayerProblems(Map<String, Map<String, int>> now, Map<String, Map<String, int>> baseline) => [
      for (final z in now.entries)
        for (final m in _metrics)
          if ((z.value[m] ?? 0) > (baseline[z.key]?[m] ?? 0))
            '${z.key}: $m ${z.value[m]}, baseline ${baseline[z.key]?[m] ?? 0}',
    ];

void main() {
  const baselinePath = 'test/architecture/network_layer_baseline.json';

  Map<String, Map<String, int>> readBaseline() {
    final raw = jsonDecode(File(baselinePath).readAsStringSync()) as Map<String, dynamic>;
    return {for (final z in raw.entries) z.key: (z.value as Map).cast<String, int>()};
  }

  test('no zone gains a raw Dio, a DioFactory use or an empty catch beyond its baseline', () {
    final now = measureTree();
    final baseline = readBaseline();
    final problems = ArchScope.fromEnvironment().mine(networkLayerProblems(now, baseline));
    expect(problems, isEmpty, reason: problems.join('\n'));
    if (Platform.environment['UPDATE_NETWORK_LAYER_BASELINE'] == '1') {
      File(baselinePath).writeAsStringSync('${const JsonEncoder.withIndent('  ').convert(lowered(now, baseline))}\n');
    }
  });

  test('the baseline is not stale: a count that dropped is lowered in the same commit', tags: 'monorepo-only', () {
    if (Platform.environment['UPDATE_NETWORK_LAYER_BASELINE'] == '1') return;
    final problems = ArchScope.fromEnvironment().paidOff(staleBaseline(measureTree(), readBaseline()));
    expect(problems, isEmpty,
        reason: '${problems.join('\n')}\nrun with UPDATE_NETWORK_LAYER_BASELINE=1 to lower it');
  });

  test('the base is converted: raw Dio and empty catches are 0 in core, components and main', () {
    final now = measureTree();
    final problems = [
      for (final zone in const ['core', 'components', 'other'])
        for (final m in const ['dioRaw', 'emptyCatch'])
          if ((now[zone]?[m] ?? 0) > 0) '$zone: $m ${now[zone]![m]}',
    ];
    expect(problems, isEmpty, reason: problems.join('\n'));
  });

  test('the base keeps no baseline for what it must not have', () {
    final raw = jsonDecode(File(baselinePath).readAsStringSync()) as Map<String, dynamic>;
    for (final zone in const ['core', 'components', 'other']) {
      final entry = (raw[zone] as Map?) ?? const {};
      expect(entry.containsKey('dioRaw') || entry.containsKey('emptyCatch'), isFalse, reason: zone);
    }
  });

  group('the detector', () {
    test('sees every empty-catch shape, also with a comment inside', () {
      for (final shape in [
        'try { a(); } catch (_) {}',
        'try { a(); } catch (e) { }',
        'try { a(); } catch (e, s) {\n  // nothing to do\n}',
        'try { a(); } on StateError {}',
        'f().catchError((_) {});',
        'f().catchError((_) => null);',
        'try { a(); } on FormatException catch (_) {}',
      ]) {
        expect(measureSource(shape)['emptyCatch'], 1, reason: shape);
      }
    });

    test('does not count a catch that does something with the failure', () {
      for (final shape in [
        "try { a(); } catch (e, s) { logSwallowed(e, s, 'A.b'); }",
        'try { a(); } catch (e) { return null; }',
        'try { a(); } catch (e) { rethrow; }',
        'f().catchError((e) { handle(e); });',
        '// try { a(); } catch (_) {}',
      ]) {
        expect(measureSource(shape)['emptyCatch'], 0, reason: shape);
      }
    });

    test('sees a raw Dio, not a field named dio of another type', () {
      expect(measureSource('final d = Dio();')['dioRaw'], 1);
      expect(measureSource('final Dio dio;')['dioRaw'], 1);
      expect(measureSource('DioFactory().dio.get(x);')['dioRaw'], 1);
      expect(measureSource('client.dio.get(x);')['dioRaw'], 1);
      expect(measureSource('final DioFactory dio;')['dioRaw'], 0);
      expect(measureSource('final DioFactory dio;')['dioFactory'], 1);
      expect(measureSource('// Dio() is not used here')['dioRaw'], 0);
    });

    test('sees the shapes of a nearly empty catch: a block comment, a trailing comment, a lone semicolon', () {
      for (final shape in [
        'try { a(); } catch (_) {/* x */}',
        'try { a(); } catch (_) { // x\n}',
        'try { a(); } catch (e) { ; }',
        'try { a(); } catch (e, s) {\n  /* one\n     two */\n}',
        'f().catchError((_) {/* x */});',
        'try { a(); } on StateError { // x\n}',
      ]) {
        expect(measureSource(shape)['emptyCatch'], 1, reason: shape);
      }
      expect(measureSource('try { a(); } catch (e) { /* x */ log(e); }')['emptyCatch'], 0);
    });

    test('sees a container lookup of a Dio', () {
      expect(measureSource("final d = di<Dio>(instanceName: 'downloadDio');")['dioRaw'], 1);
      expect(measureSource('di.registerLazySingleton<Dio>(() => x);')['dioRaw'], 1);
      expect(measureSource('di<DioFactory>()')['dioRaw'], 0);
    });

    test('lowered never raises, drops zeros and keeps a zone only while it has a count', () {
      const baseline = {
        'features/a': {'dioFactory': 4, 'emptyCatch': 2},
        'features/b': {'dioRaw': 1},
      };
      final next = lowered({
        'features/a': {'dioRaw': 0, 'dioFactory': 9, 'emptyCatch': 0},
        'features/b': {'dioRaw': 0, 'dioFactory': 0, 'emptyCatch': 0},
        'features/c': {'dioRaw': 3, 'dioFactory': 0, 'emptyCatch': 0},
      }, baseline);
      expect(next, {
        'features/a': {'dioFactory': 4},
      });
    });

    test('a baseline above the real count is stale, one at the real count is not', () {
      const baseline = {
        'features/a': {'dioFactory': 4},
      };
      bool all(String z) => true;
      expect(staleBaseline({'features/a': {'dioFactory': 3}}, baseline, installed: all), ['features/a: dioFactory is 3, baseline still 4']);
      expect(staleBaseline({'features/a': {'dioFactory': 4}}, baseline, installed: all), isEmpty);
      expect(staleBaseline({}, baseline, installed: all), ['features/a: dioFactory is 0, baseline still 4']);
    });

    test('a feature whose folder is not in the tree is not stale, an installed one that dropped is', () {
      const baseline = {
        'features/gone': {'dioFactory': 2},
        'features/here': {'dioFactory': 2},
        'core': {'dioFactory': 5},
      };
      bool installed(String z) => z != 'features/gone';
      expect(staleBaseline({'features/here': {'dioFactory': 1}, 'core': {'dioFactory': 5}}, baseline, installed: installed),
          ['features/here: dioFactory is 1, baseline still 2']);
      expect(staleBaseline({'features/here': {'dioFactory': 2}, 'core': {'dioFactory': 5}}, baseline, installed: installed), isEmpty);
      expect(zoneInstalled('features/no_such_feature_xyz'), isFalse);
      expect(zoneInstalled('core'), isTrue);
    });

    test('network is exempt, a feature and the base are zones', () {
      expect(zoneOf('lib/src/core/network/dio_factory.dart'), isNull);
      expect(zoneOf(r'lib\src\features\gift\data\gift_remote.dart'), 'features/gift');
      expect(zoneOf('lib/src/core/utils/methods.dart'), 'core');
      expect(zoneOf('lib/src/components/web_view/x.dart'), 'components');
      expect(zoneOf('lib/main.dart'), 'other');
    });

    test('a zone that grows fails, a zone that shrinks or is new at 0 does not', () {
      const baseline = {
        'features/gift': {'dioFactory': 4, 'emptyCatch': 1},
      };
      expect(
        networkLayerProblems({
          'features/gift': {'dioRaw': 0, 'dioFactory': 5, 'emptyCatch': 1},
        }, baseline),
        ['features/gift: dioFactory 5, baseline 4'],
      );
      expect(
        networkLayerProblems({
          'features/gift': {'dioRaw': 0, 'dioFactory': 3, 'emptyCatch': 0},
          'features/new_one': {'dioRaw': 0, 'dioFactory': 0, 'emptyCatch': 0},
        }, baseline),
        isEmpty,
      );
      expect(
        networkLayerProblems({
          'features/new_one': {'dioRaw': 1, 'dioFactory': 0, 'emptyCatch': 0},
        }, baseline),
        ['features/new_one: dioRaw 1, baseline 0'],
      );
    });
  });
}

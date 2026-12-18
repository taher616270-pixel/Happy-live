import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

import 'arch_scope.dart';

/// A screen draws no age chip and no ID chip of its own: the identity row (core/widgets/identity) is the only place.
/// Every place that still draws a `GenderWidget` / `PublicIdView` / `DecoratedIdView` by itself is in the baseline with its count; a file may
/// only draw fewer, and a file not in it draws none. Lower the baseline with `UPDATE_IDENTITY_BASELINE=1 flutter test <this file>` (it only goes down).
const _baselinePath = 'test/architecture/identity_chip_baseline.json';
final _drawn = RegExp(r'\b(GenderWidget|PublicIdView|DecoratedIdView)(?:\.new)?\s*\(');
const _owners = {
  'lib/src/core/widgets/identity/',
  'lib/src/core/widgets/public_id/public_id_view.dart',
  'lib/src/components/person_look/gender_widget.dart',
  'lib/src/components/id_look/decorated_id_view.dart',
};

Map<String, int> _count() {
  final out = <String, int>{};
  for (final file in Directory('lib').listSync(recursive: true).whereType<File>()) {
    final path = file.path.replaceAll('\\', '/');
    if (!path.endsWith('.dart') || _owners.any(path.contains)) continue;
    // the whole file at once: `PublicIdView.new(` and a `(` on the next line count too
    final code = file.readAsLinesSync().where((l) => !l.trimLeft().startsWith('//')).join('\n');
    final n = _drawn.allMatches(code).length;
    if (n > 0) out[path] = n;
  }
  return out;
}

void main() {
  test('no screen draws an age or ID chip outside the identity row (only the baseline, and only fewer)', tags: 'monorepo-only', () {
    final now = _count();
    final file = File(_baselinePath);
    final base = file.existsSync()
        ? (jsonDecode(file.readAsStringSync()) as Map<String, dynamic>).map((k, v) => MapEntry(k, v as int))
        : <String, int>{};

    if (Platform.environment['UPDATE_IDENTITY_BASELINE'] == '1') {
      final next = <String, int>{
        for (final e in now.entries)
          if (base.isEmpty || (base[e.key] != null)) e.key: base.isEmpty ? e.value : (e.value < base[e.key]! ? e.value : base[e.key]!),
      };
      file.writeAsStringSync('${const JsonEncoder.withIndent('  ').convert(Map.fromEntries(next.entries.toList()..sort((a, b) => a.key.compareTo(b.key))))}\n');
      return;
    }

    final grew = [
      for (final e in now.entries)
        if (e.value > (base[e.key] ?? 0)) '${e.key}: ${e.value} (baseline ${base[e.key] ?? 0})',
    ];
    expect(ArchScope.fromEnvironment().mine(grew), isEmpty, reason: 'draw the identity with IdentityRow / IdentityChip (core/widgets/identity), not GenderWidget / PublicIdView');
  });
}

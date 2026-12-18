import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

import 'arch_scope.dart';

// The banners show only in the rooms and live lists, and the banners feature knows two places: `banners.strip` and `banners.load`.
// The old position-named places (home, room and live) were removed; a name left in `lib` draws or fires nothing, silently.
final _oldBannerPlace = RegExp(
  r'''['"](home\.(slots_load|slots_state|top_slot|middle_slot|discover_slot)|room\.slots_load|room\.slot_\w*|live\.(slots_load|slots_state|top_slot)|live\.slot_\w*)['"]''',
);

void main() {
  test('no file in lib names an old banner place', () {
    final hits = <String>[];
    for (final f in Directory('lib').listSync(recursive: true).whereType<File>().where((f) => !f.uri.pathSegments.last.startsWith('zz_')).where((f) => f.path.endsWith('.dart'))) {
      final lines = f.readAsLinesSync();
      for (var i = 0; i < lines.length; i++) {
        for (final m in _oldBannerPlace.allMatches(lines[i])) {
          hits.add('${f.path}:${i + 1}: ${m.group(1)}');
        }
      }
    }
    expect(ArchScope.fromEnvironment().mine(hits), isEmpty, reason: hits.join('\n'));
  });
}

import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

/// The games hold no colour of their own: every colour is an `AppRole`, computed from the panel's colours.
void main() {
  final legacy = RegExp(r'Color (?:get )?(\w+) = LegacyColors\.')
      .allMatches(File('lib/src/core/ui/color_manager.dart').readAsStringSync())
      .map((m) => m.group(1)!)
      .toList();

  final forbidden = <String, RegExp>{
    'Color(0x literal': RegExp(r'\bColor\(\s*0x'),
    'Color.fromARGB/RGBO/from': RegExp(r'\bColor\.(?:fromARGB|fromRGBO|from)\('),
    'Material named colour': RegExp(r'\bColors\.(?!transparent\b)\w+'),
    'ColorManager fixed colour': RegExp(r'\bColorManager\.(?:' + legacy.join('|') + r')\b'),
    'LegacyColors': RegExp(r'\bLegacyColors\b'),
    'PinnedColors': RegExp(r'\bPinnedColors\b'),
    'hex literal': RegExp(r"0x[0-9A-Fa-f]{8}\b|'#[0-9A-Fa-f]{3,8}'"),
  };

  test('the scan knows the fixed colour names', () {
    expect(legacy, containsAll(['white', 'black', 'onDark', 'pink', 'grayMouce4']));
  });

  test('no file under features/games or features/games_utd holds a fixed colour', () {
    final hits = <String>[];
    final files = [
      for (final d in ['games', 'games_utd'])
        ...Directory('lib/src/features/$d').listSync(recursive: true).whereType<File>(),
    ];
    for (final f in files) {
      if (!f.path.endsWith('.dart')) continue;
      final lines = f.readAsLinesSync();
      for (var i = 0; i < lines.length; i++) {
        final line = lines[i].trimLeft();
        if (line.startsWith('//')) continue;
        forbidden.forEach((name, re) {
          if (re.hasMatch(lines[i])) hits.add('${f.path}:${i + 1} [$name] $line');
        });
      }
    }
    expect(hits, isEmpty, reason: hits.join('\n'));
  });
}

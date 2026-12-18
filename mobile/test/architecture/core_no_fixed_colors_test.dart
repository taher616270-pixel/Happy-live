import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

/// The base paints with the panel's roles and nothing else: no literal colour in lib/src/core.
/// `Colors.transparent` is the one exception. `legacy_colors.dart` holds what features still name; it may only shrink.
///
/// The one allowance besides: the boot screen, which shows before any colour has reached the phone, names
/// white and black, two lines, in its own file, and reads no role. Nothing else is allowed in that file or any other.
void main() {
  final fixed = RegExp(r'\bColor\(\s*0x|\bColors\.(?!transparent\b)\w+|Color\.from(ARGB|RGBO)\b|Color\.from\(');
  const bootScreen = 'lib/src/core/boot/boot_screen.dart';
  const bootScreenLines = [
    'static const Color _light = Colors.white;',
    'static const Color _dark = Colors.black;',
  ];
  // The three reference colours of the contrast arithmetic (black, white, the grey scan) are maths, not looks:
  // only these files may name them, and only through Color.from(.
  const mathFiles = {'lib/src/core/ui/color_manager.dart'};
  final fixedButMath = RegExp(r'\bColor\(\s*0x|\bColors\.(?!transparent\b)\w+|Color\.from(ARGB|RGBO)\b');
  const legacy = 'lib/src/core/ui/legacy_colors.dart';
  const legacyCeiling = 56;

  String code(String line) {
    final i = line.indexOf('//');
    return i < 0 ? line : line.substring(0, i);
  }

  test('no file of lib/src/core names a colour (Colors.transparent aside)', () {
    final hits = <String>[];
    for (final f in Directory('lib/src/core').listSync(recursive: true).whereType<File>().where((f) => !f.uri.pathSegments.last.startsWith('zz_'))) {
      final path = f.path.replaceAll(r'\', '/');
      if (!path.endsWith('.dart') || path.endsWith(legacy) || path.endsWith(bootScreen)) continue;
      final math = mathFiles.any(path.endsWith);
      final lines = f.readAsLinesSync();
      for (var i = 0; i < lines.length; i++) {
        final hit = math ? fixedButMath.hasMatch(code(lines[i])) : fixed.hasMatch(code(lines[i]));
        if (hit) hits.add('$path:${i + 1}  ${lines[i].trim()}');
      }
    }
    expect(hits, isEmpty, reason: 'turn these into panel roles (PanelPalette / AppRole):\n${hits.join('\n')}');
  });

  test('the boot screen names white and black, those two lines and no others, and reads no role', () {
    final lines = File(bootScreen).readAsLinesSync();
    final named = [for (final l in lines) if (fixed.hasMatch(code(l))) l.trim()];
    expect(named, bootScreenLines, reason: 'the boot screen paints before any colour has reached the phone: white and black, nothing else');
    final reads = RegExp(r'\b(AppRole|ColorManager|PanelColors|PanelPalette|AppPalette|AppThemeMode|Theme\.of|ThemeData)\b');
    final read = [for (final l in lines) if (reads.hasMatch(code(l))) l.trim()];
    expect(read, isEmpty, reason: 'nothing a role or a theme could change may reach the boot screen');
  });

  test('the colours kept for features only shrink', () {
    final n = RegExp(r'Color\(\s*0x').allMatches(File(legacy).readAsStringSync()).length;
    expect(n, lessThanOrEqualTo(legacyCeiling), reason: 'a feature moved to the roles: lower legacyCeiling to $n');
  });

  test('the base does not read the colours kept for features', () {
    final legacyNames = RegExp(r'ColorManager\.(white|black|grey\w*|gray\w*|orange|pink|gold|blue2?|yellow|green|red\w*|hanPurple)\b|PinnedColors\.|LegacyColors\.');
    final hits = <String>[];
    for (final f in Directory('lib/src/core').listSync(recursive: true).whereType<File>().where((f) => !f.uri.pathSegments.last.startsWith('zz_'))) {
      final path = f.path.replaceAll(r'\', '/');
      if (!path.endsWith('.dart') || path.endsWith(legacy) || path.endsWith('color_manager.dart')) continue;
      final lines = f.readAsLinesSync();
      for (var i = 0; i < lines.length; i++) {
        if (legacyNames.hasMatch(code(lines[i]))) hits.add('$path:${i + 1}');
      }
    }
    expect(hits, isEmpty);
  });
}

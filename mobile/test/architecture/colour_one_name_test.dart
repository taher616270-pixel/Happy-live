import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

import 'arch_scope.dart';

/// A colour has one name: a screen asks `AppRole` for it (lib/src/core/ui/app_tokens.dart).
/// `ColorManager`, `PanelColors`, `AppPalette` and `LegacyColors` are the machinery that turns the panel's answer into those values; only the files
/// of [_machinery] name them.
///
///  * The base (lib/src outside lib/src/features/<feature> and lib/src/components, the base's own feature folders included) names none of them: 0.
///  * A feature or a component reads them at most as many times as colour_one_name_baseline.json says. The number only goes DOWN: a zone not in
///    the file starts at 0, a lower count passes (`UPDATE_COLOUR_NAME_BASELINE=1` lowers the file, never raises it). The numbers of 12-13 are the
///    larger of each feature repo's main and its open pull requests, so no feature was red on the day the ceiling came.
///
/// What a member of the machinery holds that is not a colour (the nav icon URLs, whether the panel's answer is loaded) is not a colour name: [_notAColour].
final _read = RegExp(
  r'\b(?:ColorManager|PanelColors|AppPalette|LegacyColors)\.(?!(?:navIcons|navIconAt|restoreCachedNavIcons|isLoaded|restoreCached|apply|keptAnswerWasShort)\b)\w+',
);

/// The members of the machinery that are not a colour, left out of [_read] (kept in one list for the message).
const _notAColour = 'navIcons, navIconAt, restoreCachedNavIcons, isLoaded, restoreCached, apply, keptAnswerWasShort';

/// The files and folders that ARE the colour machinery: the kit (where AppRole is defined from the panel), the theme and ThemeData, and the boot
/// that loads the panel's answer.
const _machinery = <String>[
  'lib/src/core/ui/',
  'lib/src/core/theme/',
  'lib/src/core/constants/theme/',
  'lib/src/core/boot/',
  'lib/main.dart',
  'lib/src/core/services/dependency_injection_service.dart',
  'lib/src/features/auth/presentation/splash/colors_bloc/',
];

const _baselinePath = 'test/architecture/colour_one_name_baseline.json';

String _code(String source) => source.replaceAll('\r\n', '\n').split('\n').where((l) => !l.trimLeft().startsWith('//')).join('\n');

int countReads(String source) => _read.allMatches(_code(source)).length;

/// `features/<id>` or `components/<id>` for a file of a feature or a component, `base` for the rest of lib, null for the machinery.
String? zoneOf(String path) {
  final p = path.replaceAll(r'\', '/');
  if (_machinery.any(p.startsWith)) return null;
  final feature = RegExp(r'^lib/src/features/([^/]+)/').firstMatch(p);
  if (feature != null) return ArchScope.baseFeatureDirs.contains(feature.group(1)) ? 'base' : 'features/${feature.group(1)}';
  final component = RegExp(r'^lib/src/components/([^/]+)/').firstMatch(p);
  if (component != null) return 'components/${component.group(1)}';
  return 'base';
}

/// Reads per zone, and per file of the base (the base's message names the file and the line).
({Map<String, int> zones, List<String> baseLines}) measureTree() {
  final zones = <String, int>{};
  final baseLines = <String>[];
  for (final e in Directory('lib').listSync(recursive: true)) {
    if (e is! File || !e.path.endsWith('.dart') || e.path.endsWith('.g.dart') || e.path.endsWith('.freezed.dart')) continue;
    final path = e.path.replaceAll(r'\', '/');
    final zone = zoneOf(path);
    if (zone == null) continue;
    final source = e.readAsStringSync();
    final n = countReads(source);
    if (n == 0) continue;
    zones[zone] = (zones[zone] ?? 0) + n;
    if (zone == 'base') {
      final lines = source.replaceAll('\r\n', '\n').split('\n');
      for (var i = 0; i < lines.length; i++) {
        if (countReads(lines[i]) > 0) baseLines.add('$path:${i + 1}: ${lines[i].trim()}');
      }
    }
  }
  return (zones: zones, baseLines: baseLines);
}

/// The zones over their ceiling (a zone missing from the baseline is 0; the base is never in it).
List<String> overCeiling(Map<String, int> now, Map<String, int> ceiling) => [
      for (final z in now.entries)
        if (z.key != 'base' && z.value > (ceiling[z.key] ?? 0)) '${z.key}: ${z.value} reads of an old colour name, ceiling ${ceiling[z.key] ?? 0}',
    ];

/// The baseline after a conversion: each zone the smaller of now and before (an installed zone only), zeros left out. Never higher.
Map<String, int> lowered(Map<String, int> now, Map<String, int> ceiling, {required bool Function(String zone) installed}) {
  final out = <String, int>{};
  for (final z in ceiling.entries) {
    final v = installed(z.key) ? ((now[z.key] ?? 0) < z.value ? now[z.key] ?? 0 : z.value) : z.value;
    if (v > 0) out[z.key] = v;
  }
  return Map.fromEntries(out.entries.toList()..sort((a, b) => a.key.compareTo(b.key)));
}

bool _installed(String zone) => Directory('lib/src/$zone').existsSync();

Map<String, int> _readBaseline() => (jsonDecode(File(_baselinePath).readAsStringSync()) as Map<String, dynamic>).cast<String, int>();

void main() {
  test('the scan counts a read of an old colour name in code, and nothing else', () {
    expect(countReads('color: ColorManager.textPrimary,'), 1);
    expect(countReads('a ? ColorManager.primary.withValues(alpha: .1) : PanelColors.of(Brightness.dark).card'), 2);
    expect(countReads('final p = AppPalette.defaultDark; final w = LegacyColors.white;'), 2);
    expect(countReads('color: AppRole.textPrimary,'), 0);
    expect(countReads('// color: ColorManager.textPrimary,'), 0);
    expect(countReads('/// the [ColorManager.primary] default'), 0);
    expect(countReads('if (error is PanelColorsNotLoaded) return;'), 0, reason: 'a type is not a read');
    expect(countReads('final AppPalette look;'), 0, reason: 'a type is not a read');
    expect(countReads('if (PanelColors.isLoaded) ColorManager.navIconAt(0);'), 0, reason: 'not a colour: $_notAColour');
  });

  test('a file of a feature or a component is its zone, the base is one zone, the machinery is none', () {
    expect(zoneOf('lib/src/features/live/live_page.dart'), 'features/live');
    expect(zoneOf('lib/src/components/utd_stream/x.dart'), 'components/utd_stream');
    expect(zoneOf('lib/src/features/layout/view/bars/classic_nav_bar.dart'), 'base');
    expect(zoneOf('lib/src/core/widgets/user_image.dart'), 'base');
    expect(zoneOf('lib/src/core/ui/color_manager.dart'), isNull);
    expect(zoneOf(r'lib\src\core\boot\app_boot.dart'), isNull);
  });

  test('every file or folder of the machinery list is in the tree', () {
    final gone = [
      for (final m in _machinery)
        if (!(m.endsWith('/') ? Directory(m).existsSync() : File(m).existsSync())) m,
    ];
    expect(gone, isEmpty, reason: 'a path that is gone lets nothing through: take it out of _machinery');
  });

  test('the base names a colour by AppRole only: no ColorManager, PanelColors, AppPalette or LegacyColors outside the machinery', () {
    final lines = measureTree().baseLines;
    expect(lines, isEmpty,
        reason: 'read the colour from AppRole (lib/src/core/ui/app_tokens.dart); a colour it does not have yet is added there first:\n${lines.join('\n')}');
  });

  test('no feature or component reads an old colour name more often than its ceiling', tags: 'look-ratchet', () {
    final now = measureTree().zones;
    final ceiling = _readBaseline();
    final problems = ArchScope.fromEnvironment().mine(overCeiling(now, ceiling));
    expect(problems, isEmpty, reason: '${problems.join('\n')}\nread the colour from AppRole (lib/src/core/ui/app_tokens.dart)');
    if (Platform.environment['UPDATE_COLOUR_NAME_BASELINE'] == '1') {
      File(_baselinePath).writeAsStringSync('${const JsonEncoder.withIndent('  ').convert(lowered(now, ceiling, installed: _installed))}\n');
    }
  });

  test('a zone over its ceiling fails, one under it or new at 0 does not, and lowering never raises', () {
    expect(overCeiling({'features/a': 3}, {'features/a': 2}), hasLength(1));
    expect(overCeiling({'features/a': 2, 'features/b': 0}, {'features/a': 2}), isEmpty);
    expect(overCeiling({'features/new': 1}, {}), hasLength(1), reason: 'a zone not in the file starts at 0');
    expect(overCeiling({'base': 9}, {}), isEmpty, reason: 'the base has its own test, at 0');
    expect(lowered({'features/a': 1}, {'features/a': 2, 'features/b': 4}, installed: (z) => z == 'features/a'), {'features/a': 1, 'features/b': 4});
    expect(lowered({'features/a': 5}, {'features/a': 2}, installed: (_) => true), {'features/a': 2});
    expect(lowered({}, {'features/a': 2}, installed: (_) => true), isEmpty, reason: 'a zone that reads none leaves the file');
  });
}

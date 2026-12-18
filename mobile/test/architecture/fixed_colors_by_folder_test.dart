import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

import 'arch_scope.dart';

/// One measure of the colours the panel cannot move: every line of `lib/src` that names a fixed colour,
/// counted per folder. The source of the names is `legacy_colors.dart` through its `ColorManager` aliases (`ColorManager.white` ...),
/// plus `PinnedColors`, `LegacyColors`, `Color(0x`, `Color(4286611584)` (the same colour as a decimal), `Color.from*`, `Colors.x` (but transparent) and hex literals.
/// A folder may never go above its number here; when it goes down, lower the number. A folder that is not in the table is at 0.
/// `core` and `components` are at 0, and so is every feature not listed. The rooms and the live stream carry their debt as written.
const _ceilings = <String, int>{
  // base
  'core': 0,
  'components': 0,
  // rooms and live: debt as written, nobody touches it for now
  // the mico palette file is part of this number: 7 lines of the theme's own FIXED colours (documented in mico_palette.dart); the rest is the debt as written
  'room': 447,
  'live': 0,
  'pk_live': 4,
  'music': 61,
  'room_boom': 49,
  'room_target': 47,
  'room_cinema': 33,
  'room_pk': 30,
  'room_emoji': 25,
  'room_backgrounds': 19,
  // an event add-on with its own colours (events are add-ons with their own artwork and animation, dark in both looks): its palette file only
  'event_weekly_cp': 1,
  // the mico look of the gift sheet: its palette file only (7 lines of the theme's own FIXED colours, documented in gift_mico_palette.dart)
  'gift': 7,
  'weekly_star': 1,
  // other features still holding colours
  // the themes feature's own FIXED colours, one colour a line: its sheet scenes and its palettes (the actual count, 741), written at the top of each file
  'themes': 742,
  'charizma': 5,
  'special_message': 4,
  'user_search': 0,
  'special_message_live': 3,
  'setting': 0,
  'family': 0,
  'layout': 0,
};

/// What counts as a fixed colour on a line of code. The per-feature `*_has_no_fixed_colors_test.dart` files copied from one another
/// (agency, auth, achievement, badges, cp, daily_prize, family, levels, login_phone, profile, ranking, reels, wallet) do not look for
/// `PinnedColors`; this pattern is the one that does, so a feature that copied the weaker scan is still caught here.
RegExp fixedColourPattern(List<String> aliases) => RegExp(
      r'\bColor\(\s*(?:0x|\d)|\bColor\.(?:fromARGB|fromRGBO|from)\(|\bColors\.(?!transparent\b)\w+|\bPinnedColors\b|\bLegacyColors\b'
      '|\\bColorManager\\.(?:${aliases.join('|')})\\b'
      r'|0x(?!7fffffff)[0-9A-Fa-f]{8}\b'
      r"|'#[0-9A-Fa-f]{3,8}'",
    );

/// Other architecture tests write `zz_*_probe.dart` files into lib/src and delete them while this one runs in a parallel process (-j): never count or read those.
bool _isProbe(String path) => path.split('/').last.startsWith('zz_');

void main() {
  const legacyFile = 'core/ui/legacy_colors.dart';
  const colorManager = 'core/ui/color_manager.dart';
  // The one allowance in the base: white and black, two lines, on the screen that shows before any colour
  // has reached the phone. core_no_fixed_colors_test pins those two lines and that the file reads no role.
  const bootScreen = 'core/boot/boot_screen.dart';

  String code(String line) {
    final i = line.indexOf('//');
    return i < 0 ? line : line.substring(0, i);
  }

  List<String> aliasNames() {
    final cm = File('lib/src/$colorManager').readAsStringSync();
    return RegExp(r'Color (?:get )?(\w+) = LegacyColors\.').allMatches(cm).map((m) => m.group(1)!).toList();
  }

  Map<String, List<String>> scan() {
    final fixed = fixedColourPattern(aliasNames());
    final hits = <String, List<String>>{};
    for (final f in Directory('lib/src').listSync(recursive: true).whereType<File>()) {
      final path = f.path.replaceAll(r'\', '/').substring('lib/src/'.length);
      if (!path.endsWith('.dart') || path.endsWith('.g.dart') || path == legacyFile || path == bootScreen || _isProbe(path)) continue;
      final parts = path.split('/');
      final key = parts[0] == 'features' ? parts[1] : parts[0];
      final lines = f.readAsLinesSync();
      for (var i = 0; i < lines.length; i++) {
        final line = code(lines[i]);
        if (path == colorManager && (line.contains('= LegacyColors.') || line.contains('Color.from(alpha'))) continue;
        if (fixed.hasMatch(line)) (hits[key] ??= []).add('$path:${i + 1}  ${lines[i].trim()}');
      }
    }
    return hits;
  }

  test('the scan sees every kind of fixed colour, PinnedColors included', () {
    final aliases = aliasNames();
    expect(aliases, containsAll(['white', 'black', 'onDark']), reason: 'the alias list is read from color_manager.dart');
    final fixed = fixedColourPattern(aliases);
    final samples = <String, String>{
      'PinnedColors': 'style: context.bodyLarge.colorExt(PinnedColors.textPrimary),',
      'LegacyColors': 'color: LegacyColors.white,',
      'alias of LegacyColors': 'color: ColorManager.${aliases.first},',
      'Color(0x': 'const Color(0xFF112233),',
      'Color(decimal)': 'const Color(4286611584),',
      'Color.fromARGB': 'Color.fromARGB(255, 1, 2, 3)',
      'Color.fromRGBO': 'Color.fromRGBO(1, 2, 3, 0.5)',
      'Material named colour': 'color: Colors.red,',
      '0x literal': 'final c = 0xFF00FF00;',
      'hex string': "final c = '#FFAA00';",
    };
    samples.forEach((kind, line) => expect(fixed.hasMatch(line), isTrue, reason: 'the scan misses $kind: $line'));
    for (final ok in ['color: Colors.transparent,', 'color: AppRole.surface,', 'color: ColorManager.primary,', 'final seed = 0x7fffffff;', 'final c = Color(seed);', 'final c = Color(value.toInt());']) {
      expect(fixed.hasMatch(ok), isFalse, reason: 'not a fixed colour: $ok');
    }
  });

  test('no folder holds more fixed colours than its number in the table', tags: 'look-ratchet', () {
    final hits = scan();
    final over = <String>[];
    hits.forEach((key, lines) {
      final ceiling = _ceilings[key] ?? 0;
      if (lines.length > ceiling) {
        over.add('$key: ${lines.length} > $ceiling\n  ${lines.take(8).join('\n  ')}');
      }
    });
    expect(ArchScope.fromEnvironment().mine(over), isEmpty, reason: 'use the panel roles (AppRole) instead of a fixed colour:\n${over.join('\n')}');
  });

  test('the base is at zero', () {
    final hits = scan();
    expect(hits['core'] ?? const [], isEmpty);
    expect(hits['components'] ?? const [], isEmpty);
  });

  test('legacy_colors.dart only shrinks, and has no constant nobody reads', tags: 'monorepo-only', () {
    final src = File('lib/src/$legacyFile').readAsStringSync();
    final names = RegExp(r'static const Color (\w+) = Color\(').allMatches(src.split('abstract final class PinnedColors').first).map((m) => m.group(1)!);
    final sources = Directory('lib/src').listSync(recursive: true).whereType<File>().where((f) {
      final p = f.path.replaceAll(r'\', '/');
      return p.endsWith('.dart') && !p.endsWith(legacyFile) && !p.endsWith(colorManager) && !_isProbe(p);
    });
    // a comment that names a constant does not read it
    final text = sources.map((f) => f.readAsLinesSync().map(code).join('\n')).join('\n');
    final dead = [
      for (final n in names)
        if (!RegExp('(ColorManager|LegacyColors)\\.$n\\b').hasMatch(text)) n,
    ];
    // The features that read these live in their own repos, so the base alone cannot tell a dead constant from one a feature still names:
    // the check of dead ones runs only where those features are present (the base keeps them, see color_manager.dart).
    if (Directory('lib/src/features/room').existsSync()) {
      expect(dead, isEmpty, reason: 'nobody reads these: delete them from legacy_colors.dart and color_manager.dart');
    }
    expect(names.length, lessThanOrEqualTo(_legacyCeiling), reason: 'lower _legacyCeiling to ${names.length}');
  });
}

/// When the table above is all zeros, `legacy_colors.dart` and the aliases in `ColorManager` go.
const _legacyCeiling = 35;

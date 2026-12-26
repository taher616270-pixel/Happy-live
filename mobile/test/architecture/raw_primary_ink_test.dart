import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

import 'arch_scope.dart';

/// Every read of `ColorManager.primary` in the base and in the features that are open, file by file, against a table that says what each file
/// does with it. The brand colour is whatever the buyer typed: a yellow, a pastel or a white is 1.3:1 on a light page, so a text, an icon, a
/// border or a ring drawn in it can vanish. The kit reads it once (`AppRole.accent`) and hands out the safe forms: `AppRole.actionInk` and
/// `AppRole.accentText` for ink, `AppRole.primaryEdge` and `AppRole.focusRing` for an edge, `AppRole.accentEdge` for a line, a ring, an indicator or the track of a switch, and
/// `ColorManager.inkOn` for the ink on a fill. A read that is not in the table fails (a file reads it once more than it did, or a new file reads it),
/// and so does a row that claims more reads than the file has (lower it when a read goes). The rooms, the live stream and the features that are
/// closed are outside this guard.
///
/// Since 2026-12-13 a colour has one name: the base outside the kit reads the brand colour as `AppRole.accent`
/// (test/architecture/colour_one_name_test.dart), so the base's rows left this table with the old name (the page-body gradient of
/// background_widget.dart, the fallback of body_theme_background.dart, the washes of about_us_page.dart: the same reads, by the one name).
/// What this table still holds is the kit's own definition and the features that read the old name.
///
/// What a row's kind says about the read (a row may hold several, joined with `+`):
///  - definition: the kit or the theme itself, where the colour is defined or defaulted.
///  - fill: a surface painted in the brand colour; its ink must come from the on-primary role or `inkOn`.
///  - tint: the brand colour at a low alpha as a wash behind something.
///  - control: the active colour of a Material control (spinner, caret, thumb, track, slider, dots).
///  - edge: a border, underline, ring, indicator or progress arc in the brand colour; it needs 3:1 on the surface (`primaryEdge`).
///  - ink: a text or an icon in the brand colour; it needs 4.5:1 / 3:1 on the surface (`actionInk`).
/// Kinds `edge` and `ink` are the ones that can still be unreadable on a pale brand colour: they are the debt the owner of the folder pays when
/// it touches the file.
class _Row {
  const _Row(this.file, this.reads, this.kind, this.reason);

  /// Relative to `lib/src`.
  final String file;
  final int reads;
  final String kind;
  final String reason;
}

const _kinds = {'definition', 'fill', 'tint', 'control', 'edge', 'ink'};

/// The folders under `lib/src` this guard covers.
const _scope = <String>[
  'core',
  'components',
  'features/vip',
  'features/mall',
  'features/mall_special_id',
  'features/ranking',
  'features/wallet',
  'features/payment_gateways',
  'features/payment_google_play',
  'features/invitation',
  'features/lucky_box',
  'features/banners',
  'features/chats',
  'features/messages',
  'features/groups',
  'features/channels',
  'features/chat_stories',
  'features/customer_service',
  'features/profile',
  'features/levels',
  'features/advanced_login',
  'features/login_phone',
  'features/setting',
  'features/layout',
  'features/auth',
  'features/onboarding',
  'features/user_search',
];

const _table = <_Row>[
  // core
  _Row('core/ui/app_button_styled.dart', 2, 'fill', 'the filled AppButton.styled background when the caller gives none, and the default fill of a button that has no gradient'),
  _Row('core/ui/app_tokens.dart', 2, 'definition', 'AppRole.accent and AppRole.accentSoft: the kit reads the panel colour here once, everything else asks for a role'),
];

/// `ColorManager.primary` as a whole name: not `primaryEdge`, `primaryGradient`, `primaryText`.
final _read = RegExp(r'\bColorManager\.primary\b');

String _code(String line) {
  final i = line.indexOf('//');
  return i < 0 ? line : line.substring(0, i);
}

int _count(String line) => _read.allMatches(_code(line)).length;

Map<String, int> _scan() {
  final found = <String, int>{};
  for (final folder in _scope) {
    final dir = Directory('lib/src/$folder');
    if (!dir.existsSync()) continue;
    for (final f in dir.listSync(recursive: true).whereType<File>().where((f) => !f.uri.pathSegments.last.startsWith('zz_'))) {
      final path = f.path.replaceAll(r'\', '/').substring('lib/src/'.length);
      if (!path.endsWith('.dart') || path.endsWith('.g.dart')) continue;
      var n = 0;
      for (final line in f.readAsLinesSync()) {
        n += _count(line);
      }
      if (n > 0) found[path] = n;
    }
  }
  return found;
}

void main() {
  test('the scan reads the whole name and only code', () {
    expect(_count('color: ColorManager.primary,'), 1);
    expect(_count('ColorManager.primary.withValues(alpha: 0.1)'), 1);
    expect(_count('activeColor: ColorManager.inkOn(ColorManager.primary),'), 1);
    expect(_count('a ? ColorManager.primary : ColorManager.primary,'), 2);
    expect(_count('color: AppRole.primaryEdge,'), 0);
    expect(_count('colors: ColorManager.primaryGradient,'), 0);
    expect(_count('// color: ColorManager.primary,'), 0);
    expect(_count('/// the theme-driven [ColorManager.primary] default'), 0);
    expect(_count('color: x, // was ColorManager.primary'), 0);
  });

  test('every row names a kind it understands and says why in words', () {
    final bad = <String>[];
    final seen = <String>{};
    for (final r in _table) {
      if (!seen.add(r.file)) bad.add('${r.file}: twice in the table');
      if (r.reads < 1) bad.add('${r.file}: a row with no reads (delete it)');
      if (r.reason.trim().split(' ').length < 4) bad.add('${r.file}: the reason is not a sentence');
      for (final k in r.kind.split('+')) {
        if (!_kinds.contains(k)) bad.add('${r.file}: kind "$k" is not one of $_kinds');
      }
    }
    expect(bad, isEmpty, reason: bad.join('\n'));
  });

  test('every file that reads ColorManager.primary is in the table with exactly its reads', tags: 'monorepo-only', () {
    final found = _scan();
    final table = {for (final r in _table) r.file: r};
    final fewer = <String>[];
    final problems = <String>[];
    found.forEach((file, n) {
      final row = table[file];
      if (row == null) {
        problems.add('$file: reads ColorManager.primary $n time(s) and is not in the table. Use AppRole.actionInk / primaryEdge / accentEdge / '
            'inkOn, or add a row that says what the read is.');
      } else if (n > row.reads) {
        problems.add('$file: $n reads, the table says ${row.reads}. One read more than before: use the role, or raise the row and say what it is.');
      } else if (n < row.reads) {
        fewer.add('$file: $n reads, the table says ${row.reads}. A read went: lower the row.');
      }
    });
    for (final r in _table) {
      if (!found.containsKey(r.file)) {
        fewer.add('${r.file}: the table says ${r.reads} read(s) and there are none (or the file is gone): delete the row.');
      }
    }
    expect(ArchScope.fromEnvironment().mine(problems), isEmpty, reason: problems.join('\n'));
    expect(ArchScope.fromEnvironment().paidOff(fewer), isEmpty, reason: fewer.join('\n'));
  });
}

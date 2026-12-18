// The games icon is one picture with one key (`games.menu.icon`, declared by the games feature): a place that shows it reads that key through
// `GamesIcon`. No second key (the old `games.home.button`), no bundled copy of the picture beside it (the old green circles drawn by the home looks), and no
// look that draws a games button of its own.

import 'dart:io';

import 'package:crypto/crypto.dart';
import 'package:flutter_test/flutter_test.dart';

List<File> _dart(String dir) => [
      for (final f in Directory(dir).listSync(recursive: true).whereType<File>())
        if (f.path.endsWith('.dart')) f,
    ];

String _p(File f) => f.path.replaceAll(r'\', '/');

void main() {
  final lib = _dart('lib');
  // The games feature lives in its own repo: its own files are checked there; the base keeps the parts that need no games file.
  final hasGames = Directory('lib/src/features/games').existsSync();

  test('the key "games.menu.icon" is written once as a literal in the app, and no other games icon key exists', tags: 'monorepo-only', () {
    final literal = [for (final f in lib) if (f.readAsStringSync().contains("'games.menu.icon'")) _p(f)];
    expect(literal.length, hasGames ? 2 : 0, reason: 'the constant gamesIconKey and the menu entry (the scanner of app_icons_declared wants the literal there): $literal');
    final others = [for (final f in lib) if (RegExp(r'''['"]games\.(home|nav|tab|room)\.\w+['"]''').hasMatch(f.readAsStringSync())) _p(f)];
    expect(others, isEmpty);
  });

  test('no other games icon file or builder is left in the app', () {
    final gone = [
      'lib/src/features/games/assets/icons/game_icon_home.png',
      'lib/src/features/room/assets/icons/home_looks/header_tabs_game_icon.png',
      'lib/src/features/room/assets/icons/home_looks/chip_filters_game_icon.png',
    ];
    expect([for (final f in gone) if (File(f).existsSync()) f], isEmpty);
    final bad = [
      for (final f in lib)
        if (RegExp(r'gameIconHome|DefaultGamesCircle|headerTabsGameIcon|chipFiltersGameIcon|gamesButton|Icons\.(sports_esports|videogame_asset|gamepad)').hasMatch(f.readAsStringSync())) _p(f),
    ];
    expect(bad, isEmpty);
  });

  test('the games picture is only drawn through GamesIcon, and the games tab does not read the panel nav slots', tags: 'monorepo-only',
      skip: hasGames ? false : 'games is in its own repo, not in the base', () {
    final bare = [
      for (final f in lib)
        if (!_p(f).endsWith('games/games_assets.dart') &&
            !_p(f).endsWith('home_actions/games_home_action.dart') &&
            RegExp(r'GamesAssets\.tab').hasMatch(f.readAsStringSync()))
          _p(f),
    ];
    expect(bare, isEmpty);
    expect(File('lib/src/features/games/presentation/nav/games_nav_tab.dart').readAsStringSync().contains(RegExp(r'tabIndex|NavBarIcon\(')), isFalse);
  });

  test('the old 3D games picture is in no bundled file: the game-pad is the default everywhere', tags: 'monorepo-only', () {
    const oldSha = 'f603d175a3c9a6d412e5fbe9d3ac488b4a8a2c57ae5b287587e3897557620dba';
    final back = [
      for (final f in Directory('lib/src/features').listSync(recursive: true).whereType<File>())
        if (_p(f).contains('/assets/') && sha256.convert(f.readAsBytesSync()).toString() == oldSha) _p(f),
    ];
    expect(back, isEmpty, reason: 'the old games icon came back: $back');
    if (!hasGames) return;
    expect(File('lib/src/features/games/assets/icons/games.webp').readAsBytesSync(), File('lib/src/features/room/assets/icons/games_bar.webp').readAsBytesSync());
  });
}

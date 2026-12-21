import 'package:hive/hive.dart';
import '../../support/feature_catalog.dart';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/realtime/realtime_event_handlers.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:get_it/get_it.dart';
import 'package:general/src/features/games/games_module.dart';
import 'package:general/src/features/games_utd/games_utd_module.dart';

/// `games_utd` is the part that PLAYS a game: the launcher and the win banner. The `games` module keeps the catalogue
/// page, the nav tab and the `game_available` signal, and registers none of the playing parts.
void main() {
  setUpAll(() => Hive.init(Directory.systemTemp.createTempSync('feat_hive').path));

  setUp(() {
    Places.clear();
    stripRenderers.clear();
    realtimeEventHandlers.clear();
    AppFeatures.reset();
  });
  tearDown(() {
    Places.clear();
    AppFeatures.reset();
  });

  test('the parent registers no launcher, no win banner and no win handler', () {
    GamesModule().registerDependencies(GetIt.asNewInstance());

    expect(Places.entries('games.launch'), isEmpty);
    expect(stripRenderers.all.where((b) => b.id == 'game'), isEmpty);
    expect(realtimeEventHandlers.all.map((h) => h.id), isNot(contains('game.win.event')));
  });

  test('the add-on registers the playing parts, each under its own switch', () {
    GamesUtdModule().registerDependencies(GetIt.asNewInstance());

    expect(Places.entries('games.launch'), isNotEmpty);
    expect(stripRenderers.all.map((b) => b.id), contains('game'));
    expect(stripRenderers.all.firstWhere((b) => b.id == 'game').feature, 'games_utd');
    final win = realtimeEventHandlers.all.firstWhere((h) => h.id == 'game.win.event');
    expect(win.feature, 'games_utd');
  });

  test('closing games_utd on the server hides the win banner and leaves the parent alone', () {
    GamesUtdModule().registerDependencies(GetIt.asNewInstance());
    AppFeatures.applyFromJson({
      'games_utd': {'enabled': false},
    });

    expect(stripRenderers.visible().where((b) => b.id == 'game'), isEmpty);

    AppFeatures.applyFromJson({
      'games_utd': {'enabled': true},
    });
    expect(stripRenderers.visible().where((b) => b.id == 'game'), isNotEmpty);
  });

  test('the games grid draws no game when nothing can launch one', () {
    final grid = File('lib/src/features/games/presentation/games/view/widgets/games_grid_widget.dart').readAsStringSync();
    expect(grid.contains("Places.entries('games.launch')"), isTrue);
    expect(grid.contains('GamesLauncher'), isFalse, reason: 'the parent opens a game through the port, never through the add-on class');
  });

  test('no file of the parent imports the add-on', () {
    for (final f in Directory('lib/src/features/games').listSync(recursive: true).whereType<File>()) {
      if (!f.path.endsWith('.dart')) continue;
      expect(f.readAsStringSync().contains('features/games_utd/'), isFalse, reason: f.path);
    }
  });

  test('games_utd is a feature of its own (no `of`): games is an inner unit shipped inside it', () {
    final decls = {for (final d in featureDecls()) d.id: d};
    expect(decls['games_utd'], isNotNull);
    expect(decls['games_utd']!.of, isNull, reason: 'UTD Games has no parent; the server manifest has no parent either');
    expect(decls['games_world']?.of ?? 'games_utd', 'games_utd', reason: 'the world stays an add-on of games_utd, never of games');
  });

  test('the games panel colours are palette roles: nothing hard-coded in the two folders', () {
    final pattern = RegExp(r'Color\(0x[0-9A-Fa-f]{8}\)|Color\.from(?:RGBO|ARGB)\(|(?<![A-Za-z0-9_])Colors\.(?!primaries\b|accents\b)[a-zA-Z]\w*');
    for (final dir in ['lib/src/features/games', 'lib/src/features/games_utd']) {
      for (final f in Directory(dir).listSync(recursive: true).whereType<File>()) {
        if (!f.path.endsWith('.dart') || f.path.endsWith('_colors.dart')) continue;
        final code = f.readAsStringSync().split('\n').where((l) => !l.trimLeft().startsWith('//')).join('\n');
        expect(pattern.hasMatch(code), isFalse, reason: f.path);
      }
    }
  });
}

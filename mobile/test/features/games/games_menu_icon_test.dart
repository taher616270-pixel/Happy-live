import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/features/games/games_assets.dart';
import 'package:general/src/features/games/presentation/menu/games_menu_entry.dart';

/// The games row of the profile menu has an icon the panel may swap: the entry names the key the server's
/// feature.json declares, and the bundled picture is the default.
void main() {
  test('the games menu row declares the panel icon key the server declares', () {
    expect(gamesMenuEntry.iconKey, 'games_utd.menu.icon');
  });

  test('the bundled default of that icon is a file of the app', () {
    expect(File(GamesAssets.tab).existsSync(), isTrue);
  });
}

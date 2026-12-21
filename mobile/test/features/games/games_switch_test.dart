import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:hive/hive.dart';
import 'package:general/src/core/base/payload_keys.dart';
import 'package:general/src/features/games/games_access.dart';
import 'package:general/src/features/games/games_config.dart';

/// The panel switch of the games (app-check `is_games_active`).
///
/// While it is off the games API answers 403, so every entry disappears, but the light chat games (dice,
/// rock-paper-scissors, lucky number) keep working and a game already open is left alone.
void main() {
  Map<String, dynamic> payload(Map<String, dynamic> extra) => {
        'is_auth': true,
        'is_last_version': true,
        'cache_update': const <String, dynamic>{},
        'room_boom': const <String, dynamic>{},
        'audio_room_enabled': const <String, dynamic>{
          'metadata': <String, dynamic>{},
        },
        ...extra,
      };

  setUp(() => GamesAccess.panelSwitchOn = () => gamesSwitch.value);
  tearDown(() => gamesSwitch.value = true);

  group('the games switch reads is_games_active from the answer', () {
    setUpAll(() => Hive.init(Directory.systemTemp.createTempSync('games_switch').path));
    setUp(() {
      PayloadKeys.clear();
      gamesSwitch.listen();
    });
    test('false is read as false', () {
      PayloadKeys.deliver(payload({'is_games_active': false}));
      expect(gamesSwitch.value, isFalse);
    });
    test('true is read as true', () {
      PayloadKeys.deliver(payload({'is_games_active': true}));
      expect(gamesSwitch.value, isTrue);
    });
    test('a server that never sends the key means ON (default true)', () {
      PayloadKeys.deliver(payload({}));
      expect(gamesSwitch.value, isTrue);
    });
  });

  group('GamesAccess.allowed (the one gate every entry shares)', () {
    test('switch off hides the entries even for an allowed user', () {
      gamesSwitch.value = false;
      expect(GamesAccess.allowed(true), isFalse);
    });
    test('switch on shows them for an allowed user', () {
      gamesSwitch.value = true;
      expect(GamesAccess.allowed(true), isTrue);
    });
    test('default (never set) shows them', () {
      expect(gamesSwitch.value, isTrue);
      expect(GamesAccess.allowed(true), isTrue);
    });
    test('the per-user flag still decides when the switch is on', () {
      expect(GamesAccess.allowed(false), isFalse);
      expect(GamesAccess.allowed(null), isFalse);
    });
  });

  group('wiring (source shape: pumping these screens needs the whole DI graph)', () {
    String src(String p) => File(p).readAsStringSync();
    const entries = [
      'lib/src/features/games/presentation/home_actions/games_home_action.dart',
      'lib/src/features/games/presentation/menu/games_menu_entry.dart',
      'lib/src/features/games/presentation/nav/games_nav_tab.dart',
    ];

    for (final p in entries) {
      test('$p reads game_available only through GamesAccess', () {
        final s = src(p).replaceAll(RegExp(r'//[^\n]*'), '');
        expect(s.contains('GamesAccess.'), isTrue);
        expect(RegExp(r'''flag\('game_available'\)\s*(\?\?|==\s*true)''').hasMatch(s), isFalse,
            reason: 'a raw read bypasses the master switch');
      });
    }

    test('the switch keeps the answer in the Hive cold-start cache', () {
      expect(src('lib/src/features/games/games_config.dart').contains("'is_games_active', 'is_games_active'"), isTrue);
    });
  });
}

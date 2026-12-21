import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/active_sessions.dart';

/// Closing the game page while a live session is open must not release the screen wake lock. The web view cannot be
/// built in a unit test, so the line is read from the source, and the session answer it asks is run for real.
void main() {
  tearDown(ActiveSessions.clear);

  test('the game page releases the wake lock only when no session is active', () {
    final src = File('lib/src/features/games_utd/web_view/leader_cc_game_web_view_screen.dart').readAsStringSync();
    final lines = src.split('\n').where((l) => l.contains('WakelockPlus.disable()')).toList();

    expect(lines, hasLength(1));
    expect(lines.single, contains('if (!ActiveSessions.any)'));
  });

  test('a live session is "any", a finished one is not', () {
    var live = true;
    ActiveSessions.register(ActiveSession(id: 't', isActive: () => live, leave: (c, t) async {}));

    expect(ActiveSessions.any, isTrue);
    live = false;
    expect(ActiveSessions.any, isFalse);
  });
}

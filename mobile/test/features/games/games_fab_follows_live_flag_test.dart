// Every games entry point follows the server's `game_available` flag live. The home button is the games' home action,
// and its builder is the live gate: here the action is checked by its source, and by its behaviour in
// games_home_action_test.dart.

import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

String _flat(String path) =>
    File(path).readAsStringSync().replaceAll(RegExp(r'\s+'), '');

void main() {
  test('the games action builder is the live gate', () {
    final src = _flat(
        'lib/src/features/games/presentation/home_actions/games_home_action.dart');
    expect(src.contains('BlocBuilder<FetchUserDataBloc,FetchUserDataState>'),
        isTrue);
    expect(src.contains("GamesAccess.allowed(state.userEntity?.extras.flag('game_available'))"),
        isTrue);
  });
}

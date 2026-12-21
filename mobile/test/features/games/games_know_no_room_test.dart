import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

/// The games know no room: the games tab, the launcher, the win banner and the url of a game never name a room, a
/// seat or a mic.
void main() {
  final word = RegExp(r'(?<![a-z])rooms?(?![a-z])|room_|_room|roomid|in-room|out-of-room|mic[-_ ]?seat|(?<![a-z])seats?(?![a-z])', caseSensitive: false);
  final camel = RegExp(r'[a-z]Room|Room[A-Z]|inRoom|hasRoom');

  test('no file of the games or of the UTD Games add-on names a room', () {
    final hits = <String>[];
    for (final dir in ['lib/src/features/games', 'lib/src/features/games_utd']) {
      for (final f in Directory(dir).listSync(recursive: true).whereType<File>()) {
        final path = f.path.replaceAll(r'\', '/');
        if (!RegExp(r'\.(dart|yaml)$').hasMatch(path)) continue;
        final text = f.readAsStringSync();
        if (word.hasMatch(text) || camel.hasMatch(text)) hits.add(path);
      }
    }
    expect(hits, isEmpty, reason: 'room words in: $hits');
  });

  test('the app has no mapping of a provider room parameter and the launcher builds none', () {
    expect(File('lib/src/features/games_utd/launcher/provider_url_params.dart').existsSync(), isFalse);
    final launcher = File('lib/src/features/games_utd/launcher/games_launcher.dart').readAsStringSync();
    expect(launcher.toLowerCase().contains('roomid'), isFalse);
    expect(launcher.contains('ProviderUrlParams'), isFalse);
  });

  test('the games tab asks the one catalogue route and no half-screen list', () {
    final source = File('lib/src/features/games/data/data_source/base_games_remote_data_source.dart').readAsStringSync();
    expect(source.contains('catalogue'), isTrue);
    expect(Directory('lib/src/features/games_utd/room_panel').existsSync(), isFalse);
  });
}

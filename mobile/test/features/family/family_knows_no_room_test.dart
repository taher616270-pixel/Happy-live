import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

/// The families know no room: the family page lists members and requests only; the rooms of the members, the
/// room row of a user's card and the request to the server for them belong to the rooms, who bring them when they are installed.
void main() {
  test('no text file of the family feature or of its tests names a room', () {
    final word = RegExp(r'(?<![A-Za-z])[Rr]ooms?(?![a-z])|Rooms?(?=[A-Z_])|room_|getFamilyRoom|غرف', unicode: true);
    const self = 'family_knows_no_room_test.dart';
    final hits = <String>[];
    for (final dir in ['lib/src/features/family', 'test/features/family']) {
      for (final f in Directory(dir).listSync(recursive: true).whereType<File>()) {
        final path = f.path.replaceAll(r'\', '/');
        if (path.endsWith(self) || !RegExp(r'\.(dart|md|yaml|json)$').hasMatch(path)) continue;
        final m = word.allMatches(f.readAsStringSync()).map((x) => x.group(0)).toSet();
        if (m.isNotEmpty) hits.add('$path : ${m.join(', ')}');
      }
    }
    expect(hits, isEmpty, reason: hits.join('\n'));
  });

  test('the family screen does not ask the server for rooms and registers no room place', () {
    final module = File('lib/src/features/family/family_module.dart').readAsStringSync();
    final endpoints = File('lib/src/features/family/data/family_end_points.dart').readAsStringSync();
    expect(module.contains('profile_row'), isFalse);
    expect(endpoints.contains('getFamilyRooms'), isFalse);
  });
}

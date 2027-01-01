import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

/// The VIP names no room, broadcast, PK, mic or seat anywhere in its code, assets or tests (owner 2026-11-06): those belong to a feature
/// that is not open, and bring their own words when it is. The words are built from pieces so this file does not name them itself.
void main() {
  test('no file of the VIP feature or of its tests names a room, a broadcast, a PK, a mic, a seat, a boom or a kick', () {
    final words = RegExp(
      '(?<![a-z])(${['ro', 'om'].join()}s?|${['seat', 's?'].join()}|${['mi', 'cs?'].join()}|${['p', 'k'].join()}|${['boo', 'm'].join()}|${['kic', 'k'].join()}|${['broad', 'cast'].join()}|anti_?${['ba', 'n'].join()})(?![a-z])|غرف|مايك|مقعد',
      caseSensitive: false,
    );
    const self = 'vip_knows_no_room_test.dart';
    final hits = <String>[];
    for (final dir in ['lib/src/features/vip', 'test/features/vip']) {
      for (final f in Directory(dir).listSync(recursive: true).whereType<File>()) {
        final path = f.path.replaceAll(String.fromCharCode(92), '/');
        if (path.endsWith(self) || !RegExp(r'\.(dart|yaml|json|md)$').hasMatch(path)) continue;
        final text = f.readAsStringSync().replaceAll('voice-room', '');
        final found = words.allMatches(text).map((m) => m.group(0)).toSet();
        if (found.isNotEmpty) hits.add('$path : ${found.join(', ')}');
      }
    }
    expect(hits, isEmpty, reason: hits.join('\n'));
  });
}

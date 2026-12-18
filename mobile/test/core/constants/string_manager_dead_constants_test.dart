import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

/// Three constants of the base's `StringManager` had no reader: `pickImage` (its key was removed from the server, so it would show in English
/// only), `invalidPhone` and `enterYourFullData` (the same two sentences are kept as the keys of the features that show them). A constant nobody reads
/// is a key nobody translates; they are gone and the base source must not bring them back.
String _read(String path) => File(path).readAsStringSync().replaceAll('\r\n', '\n');

Iterable<File> _dartFiles(String root) =>
    Directory(root).listSync(recursive: true).whereType<File>().where((f) => f.path.endsWith('.dart'));

void main() {
  const dead = ['pickImage', 'invalidPhone', 'enterYourFullData'];

  test('StringManager holds none of the three dead constants', () {
    final src = _read('lib/src/core/constants/string_manager.dart');
    for (final name in dead) {
      expect(RegExp('static const (String )?$name\b').hasMatch(src), isFalse, reason: '$name is dead and was removed');
    }
    expect(src.contains('sorry you have to pick image'), isFalse, reason: 'its server key is gone');
  });

  test('nothing in lib or test reads them', () {
    final readers = <String>[];
    for (final root in ['lib', 'test']) {
      for (final f in _dartFiles(root)) {
        if (f.path.replaceAll('\\', '/').endsWith('string_manager_dead_constants_test.dart')) continue;
        final text = _read(f.path);
        for (final name in dead) {
          if (text.contains('StringManager.$name')) readers.add('${f.path}: $name');
        }
      }
    }
    expect(readers, isEmpty);
  });
}

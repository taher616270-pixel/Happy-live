import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

import 'switched_off.dart';

void main() {
  late Directory dir;
  setUp(() => dir = Directory.systemTemp.createTempSync('switched-off'));
  tearDown(() => dir.deleteSync(recursive: true));

  void feature(String folder, String yaml) => File('${dir.path}/features/$folder/feature.yaml')
    ..createSync(recursive: true)
    ..writeAsStringSync(yaml);

  bool Function(String) read({String base = '[core]'}) {
    final catalog = File('${dir.path}/features.yaml')..writeAsStringSync('base_components: []\r\nbase: $base\r\n');
    final off = switchedOff(root: dir.path, catalog: catalog.path);
    return (rel) => off('${dir.path}/$rel');
  }

  test('a file of a feature that is off is off, in every folder the feature has and with either slash', () {
    feature('a', 'id: a\r\nenabled: false\r\npaths: [features/a, features/a_more]\r\n');
    feature('b', 'id: b\npaths: [features/b]\n');
    final off = read();
    expect(off('features/a/x.dart'), isTrue);
    expect(off(r'features\a_more\y\z.dart'), isTrue);
    expect(off('features/b/x.dart'), isFalse);
    expect(off('features/a_side/x.dart'), isFalse);
    expect(off('core/x.dart'), isFalse);
  });

  test('a feature that is on, or a folder of the base, inside one that is off is on', () {
    feature('a', 'id: a\nenabled: false\npaths: [features/a]\n');
    feature('a/part', 'id: part\nenabled: true\npaths: [features/a/part]\n');
    final off = read(base: '[core, features/a/notification]');
    expect(off('features/a/part/x.dart'), isFalse);
    expect(off('features/a/notification/x.dart'), isFalse);
    expect(off('features/a/x.dart'), isTrue);
  });

  test('a part that hangs under a feature that is not here is off, and on when it is', () {
    feature('a', 'id: a\nenabled: true\npaths: [features/a]\n');
    feature('a/part', 'id: part\nenabled: true\npaths: [features/a/part]\nof: levels\n');
    expect(read()('features/a/part/x.dart'), isTrue);
    expect(read()('features/a/x.dart'), isFalse);
    feature('levels', 'id: levels\nenabled: true\npaths: [features/levels]\n');
    expect(read()('features/a/part/x.dart'), isFalse);
  });

  test('a tree with no features has nothing off', () {
    expect(read()('core/x.dart'), isFalse);
  });
}

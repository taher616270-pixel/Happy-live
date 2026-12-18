// The retired voice/video provider's name must not come back into the app: not in lib/, test/, android/, ios/
// or pubspec.yaml, in any letter case (same guard as the server's NoRetiredProviderNameTest).
//
// This is the base's half: it judges every file that is not a feature's, and it works on any copy of the app, however
// few features are installed. The features' half, with the named lists of what a feature may still keep, is
// test/integration/retired_provider_name_features_test.dart (it needs the whole set).

import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

import '../support/retired_name_scan.dart';

void main() {
  test('no file of the base carries the retired provider name', () {
    final bad = findHits(Directory.current)
        .where((h) => !featureOwned(h.split(':').first))
        .where((h) => !h.startsWith('test/architecture/retired_provider_name_test.dart'))
        .toList();
    expect(bad, isEmpty, reason: 'Remove the name from the base.');
  });

  group('the scan', () {
    late Directory tmp;
    setUp(() => tmp = Directory.systemTemp.createTempSync('retired_name'));
    tearDown(() => tmp.deleteSync(recursive: true));

    void put(String rel, String text) {
      final f = File('${tmp.path}/$rel')..createSync(recursive: true);
      f.writeAsStringSync(text);
    }

    test('finds the name in any letter case, in each scanned place, and in file names', () {
      put('lib/a.dart', 'final x = "My' 'Ze' 'goThing";');
      put('test/b_test.dart', '// ZI' 'GO');
      put('android/app/src/main/AndroidManifest.xml', '<x name="im.ze' 'go.y"/>');
      put('ios/Runner/Info.plist', 'Zi' 'go');
      put('pubspec.yaml', 'ze' 'go_express_engine: 1');
      put('lib/ze' 'go_thing.dart', 'ok');
      final hits = findHits(tmp);
      expect(hits.map((h) => h.split(':').first).toSet(), {
        'lib/a.dart',
        'test/b_test.dart',
        'android/app/src/main/AndroidManifest.xml',
        'ios/Runner/Info.plist',
        'pubspec.yaml',
        'lib/ze' 'go_thing.dart',
      });
    });

    test('does not look in build output or other places', () {
      put('android/app/build/x.txt', 'ze' 'go');
      put('ios/Pods/y.h', 'ze' 'go');
      put('docs/z.md', 'ze' 'go');
      put('lib/clean.dart', 'nothing here');
      expect(findHits(tmp), isEmpty);
    });

    test('a feature file is not the base guard\'s to judge; a base file is', () {
      expect(featureOwned('lib/src/features/x/a.dart'), isTrue);
      expect(featureOwned('test/features/x/a_test.dart'), isTrue);
      expect(featureOwned('test/integration/a_test.dart'), isTrue);
      expect(featureOwned('lib/src/core/a.dart'), isFalse);
      expect(featureOwned('lib/src/featuresx/a.dart'), isFalse);
      expect(featureOwned('android/app/src/main/AndroidManifest.xml'), isFalse);
      expect(featureOwned('pubspec.yaml'), isFalse);
    });
  });
}

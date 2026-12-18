import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

/// The app ships no translation file: every language is the server's own (database/i18n/app and Modules/*/Resources/i18n/app
/// of the backend), and LocaleKeys reads only the bundle the device downloaded. A `translations/<code>.json` beside a feature, or
/// a pubspec / assets.yaml line for one, is a second copy nobody reads at run time that people keep editing.
String _posix(String path) => path.replaceAll('\\', '/');

void main() {
  test('no translations/<code>.json file under lib or assets', () {
    final found = <String>[
      for (final top in const ['lib', 'assets'])
        if (Directory(top).existsSync())
          for (final f in Directory(top).listSync(recursive: true).whereType<File>().where((f) => !f.uri.pathSegments.last.startsWith('zz_')))
            if (_posix(f.path).contains('/translations/') && f.path.endsWith('.json')) _posix(f.path),
    ];
    expect(found, isEmpty, reason: 'the texts live on the server (Modules/<Module>/Resources/i18n/app/ar.json)');
  });

  test('pubspec.yaml and every assets.yaml declare no translations path', () {
    final declared = <String>[];
    final files = <File>[
      File('pubspec.yaml'),
      for (final f in Directory('lib/src').listSync(recursive: true).whereType<File>().where((f) => !f.uri.pathSegments.last.startsWith('zz_')))
        if (_posix(f.path).endsWith('/assets.yaml')) f,
    ];
    for (final f in files) {
      var n = 0;
      for (final line in f.readAsLinesSync()) {
        n++;
        if (line.trimLeft().startsWith('-') && RegExp(r'(^|[ /])translations/').hasMatch(line)) {
          declared.add('${_posix(f.path)}:$n $line');
        }
      }
    }
    expect(declared, isEmpty);
  });
}

import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

/// An identity image is loaded when the widget that shows it is built, never ahead of time: no `precacheImage` in the
/// identity widgets nor in any catalogue file (a file whose name has `catalog`).
void main() {
  test('no precacheImage in core/widgets/identity or in catalogue files', () {
    final hits = <String>[];
    for (final file in Directory('lib').listSync(recursive: true).whereType<File>()) {
      final path = file.path.replaceAll('\\', '/');
      if (!path.endsWith('.dart')) continue;
      final name = path.split('/').last;
      if (!path.contains('lib/src/core/widgets/identity/') && !name.contains('catalog')) continue;
      final code = file.readAsLinesSync().where((l) => !l.trimLeft().startsWith('//')).join('\n');
      if (RegExp(r'\bprecacheImage\b').hasMatch(code)) hits.add(path);
    }
    expect(hits, isEmpty, reason: 'identity images load when shown, not before');
  });
}

import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

/// The header of every page is ONE widget that draws a file and melts it into the page: the motion and the colours are inside the file a theme brings. So the widget and its
/// registry name no theme, and no colour of a theme (no special code that draws one theme's header page by page).
void main() {
  const files = [
    'lib/src/core/ui/theme_header.dart',
    'lib/src/core/base/theme_header_arts.dart',
  ];

  test('the header widget and its registry never say mico (or any theme)', () {
    for (final path in files) {
      final text = File(path).readAsStringSync();
      final code = text.split('\n').where((l) => !l.trimLeft().startsWith('///') && !l.trimLeft().startsWith('//')).join('\n');
      for (final name in ['mico', 'naqi', 'asri', 'zujaji', 'naddy']) {
        expect(RegExp('(^|[^a-z])$name([^a-z]|\$)', caseSensitive: false).hasMatch(code), isFalse, reason: '$path names a theme ($name): a file the theme registers says it, not the widget');
      }
    }
  });

  test('the old special code that drew a header page by page is gone from the themes feature', tags: 'monorepo-only',
      skip: Directory('lib/src/features/themes').existsSync() ? false : 'the themes feature is in its own repo, not in the base', () {
    final themes = Directory('lib/src/features/themes').listSync(recursive: true).whereType<File>().where((f) => f.path.endsWith('.dart'));
    for (final f in themes) {
      final text = f.readAsStringSync();
      expect(text.contains('MicoMovingBand'), isFalse, reason: f.path);
      expect(text.contains('micoBandPlace'), isFalse, reason: f.path);
    }
  });
}

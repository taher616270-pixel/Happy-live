// The games page wears the header every page wears, with no colour of its own. The theme palettes belong to another
// feature, so the page is checked by its source: it draws its bar through the shared AppTopBar.
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

void main() {
  test('the games page draws its bar through GamesTopBar (AppTopBar) and the body holds no hand-made header row', () {
    final page = File('lib/src/features/games/presentation/games/view/games_page.dart').readAsStringSync();
    expect(page, contains('appBar: const GamesTopBar()'));
    expect(page, isNot(contains('showAppBar: false')));
    final body = File('lib/src/features/games/presentation/games/view/components/games_tab_view_body.dart').readAsStringSync();
    expect(body, contains('AppTopBar('));
    expect(body, isNot(contains('_ink(')));
  });
}

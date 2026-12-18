import 'dart:convert';
import 'dart:io';

/// The colours every test starts with: a complete panel answer (the `palette` block of `GET /colors/v2`, both looks, every role).
/// The app carries no colour of its own, so the tests bring theirs; this file is the only place a palette is written down.
const String panelColorsFixturePath = 'test/support/panel_colors_fixture.json';

Map<String, dynamic> panelColorsFixture() =>
    jsonDecode(File(panelColorsFixturePath).readAsStringSync()) as Map<String, dynamic>;

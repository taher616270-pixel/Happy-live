import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

/// Eight buyers' identities as the server computes them. `fixtures/identities.json` holds, for each, the six colours an admin typed (`six`) and the
/// 58 roles the panel's own `PanelPalette` (backend `app/Support/PanelPalette.php`) derives from them for the
/// `light` and the `dark` look: the app's green (default), a red, a purple whose header is the brand colour, a yellow, a yellow on cream, a pastel
/// green, a white, and a dark-page "night blue" in the light look. The pale brand colours are the ones a colour used as an edge or as ink fails on.
Map<String, Map<String, Object?>> loadIdentities() {
  final raw = jsonDecode(File('test/core/ui/fixtures/identities.json').readAsStringSync()) as Map<String, Object?>;
  return {for (final e in raw.entries) e.key: e.value! as Map<String, Object?>};
}

/// Runs [body] once for each identity in the light and in the dark look, with the identity's roles installed.
void forEveryIdentity(String name, Future<void> Function(WidgetTester tester, String identity, ThemeChoice look) body) {
  for (final identity in loadIdentities().entries) {
    for (final look in [ThemeChoice.light, ThemeChoice.dark]) {
      testWidgets('$name (${identity.key}, ${look.name})', (tester) async {
        addTearDown(() => AppThemeMode.setForTest(null));
        tester.view.physicalSize = const Size(375, 812);
        tester.view.devicePixelRatio = 1;
        addTearDown(tester.view.reset);
        PanelColors.install({'light': identity.value['light'], 'dark': identity.value['dark']});
        AppThemeMode.setForTest(look);
        await body(tester, identity.key, look);
      });
    }
  }
}

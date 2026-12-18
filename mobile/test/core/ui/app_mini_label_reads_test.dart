import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'identity_roles.dart';

/// The ink of an `AppMiniLabel` is laid on its own wash (the ink at 16%), so it reads against the wash, not against the surface: `accentText` was 4.44:1 on
/// its wash over the card of the yellow identity, 4.15-4.20 over the page and 3.71-4.03 over the recessed surface (the light yellow, yellow-cream, pastel
/// and white identities). Held here for the 8 identities in both looks: every tone reads 4.5:1 on its wash over every surface a text sits on.
void main() {
  forEveryIdentity('every tone of AppMiniLabel reads 4.5:1 on its own fill over the card, the page, a field, the alt and the recessed surface', (tester, identity, look) async {
    final unread = <String>[];
    for (final tone in AppMiniLabelTone.values) {
      final (fill, ink) = AppMiniLabel(label: 'x', tone: tone).colors;
      for (final s in AppRole.textSurfaces) {
        final seen = ColorManager.contrastRatio(ink, Color.alphaBlend(fill, s));
        if (seen < 4.5) unread.add('${tone.name} ${seen.toStringAsFixed(2)}:1 on $s');
      }
    }
    expect(unread, isEmpty, reason: '$identity ${look.name}: ${unread.join('; ')}');
  });

  forEveryIdentity('the solid tone keeps the accent fill and the on-accent ink', (tester, identity, look) async {
    final (fill, ink) = const AppMiniLabel(label: 'x', tone: AppMiniLabelTone.accentSolid).colors;
    expect(fill, AppRole.accent);
    expect(ink, AppRole.onAccent);
  });

  testWidgets('a label that already reads keeps its colour: the app\'s green accent text is the ink as it was', (tester) async {
    addTearDown(() => AppThemeMode.setForTest(null));
    PanelColors.install({'light': loadIdentities()['default']!['light'], 'dark': loadIdentities()['default']!['dark']});
    AppThemeMode.setForTest(ThemeChoice.dark);
    final (fill, ink) = const AppMiniLabel(label: 'x').colors;
    expect(ink.toARGB32(), AppRole.accentText.toARGB32());
    expect(fill.a, closeTo(0.16, 0.01));
  });
}

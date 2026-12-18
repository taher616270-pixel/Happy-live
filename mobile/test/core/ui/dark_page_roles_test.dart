import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'identity_roles.dart';

/// A dark-always page (VIP) paints its page, card, edge and quiet line from the page the panel gives (`coverBlack`), not from fixed colours.
/// The old result: card 1.04:1 from the page (was 1.08) and edge 1.24:1 (was 1.40); a darker page made the card vanish.
void main() {
  int ch(Color c, int i) => [(c.r * 255).round(), (c.g * 255).round(), (c.b * 255).round()][i];
  void near(Color got, int want, {int tol = 0, String? why}) {
    for (var i = 0; i < 3; i++) {
      final w = (want >> (16 - 8 * i)) & 0xFF;
      expect((ch(got, i) - w).abs(), lessThanOrEqualTo(tol), reason: '$why: got ${got.toARGB32().toRadixString(16)}, want ${want.toRadixString(16)}');
    }
  }

  void floors(String who) {
    final page = AppRole.darkPage, card = AppRole.darkCard;
    expect(ColorManager.contrastRatio(card, page), greaterThanOrEqualTo(1.08), reason: '$who card on page');
    expect(ColorManager.contrastRatio(AppRole.darkBorder, page), greaterThanOrEqualTo(1.40), reason: '$who border on page');
    expect(ColorManager.contrastRatio(AppRole.darkTextSecondary, card), greaterThanOrEqualTo(7), reason: '$who quiet line on card');
  }

  testWidgets('the default page gives the default card, border and quiet line', (tester) async {
    PanelColors.install({'light': loadIdentities()['default']!['light'], 'dark': loadIdentities()['default']!['dark']});
    near(AppRole.darkPage, 0x0F172E, why: 'page');
    near(AppRole.darkCard, 0x181F35, tol: 1, why: 'card');
    near(AppRole.darkBorder, 0x2C3347, why: 'border');
    near(AppRole.darkTextSecondary, 0xADAFB7, tol: 1, why: 'quiet line');
    floors('default');
  });

  forEveryIdentity('the floors hold in every identity', (tester, identity, look) async {
    expect(AppRole.darkPage.toARGB32(), AppRole.coverBlack.toARGB32());
    floors(identity);
  });

  testWidgets('a very dark page (#05070C) still keeps a card, an edge and a readable quiet line', (tester) async {
    final id = loadIdentities()['default']!;
    addTearDown(() => AppThemeMode.setForTest(null));
    Map<String, Object?> dark(String look) => Map<String, Object?>.from(id[look]! as Map)..['scrim'] = '#FF05070C';
    PanelColors.install({'light': dark('light'), 'dark': dark('dark')});
    for (final look in [ThemeChoice.light, ThemeChoice.dark]) {
      AppThemeMode.setForTest(look);
      near(AppRole.darkPage, 0x05070C, why: 'page');
      floors('#05070C/${look.name}');
      expect(AppRole.darkCard.toARGB32(), isNot(AppRole.darkPage.toARGB32()));
    }
  });
}

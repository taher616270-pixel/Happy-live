import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';
import 'identity_roles.dart';

/// `onDark` is the ink drawn on a picture under the scrim (a count on a trending card, a heart on a photo). A buyer's panel can hand it a brand
/// colour (nightblue: #7891BA, 2.06:1 on the scrim over a white picture), so the role the app reads is held to 4.5:1 over the scrim at the
/// strength the kit draws it (70%), over the whitest and the blackest picture, in every identity and both looks.
void main() {
  forEveryIdentity('onDark reads over the scrim on a white and on a black picture', (tester, identity, look) async {
    for (final picture in [const Color(0xFFFFFFFF), const Color(0xFF000000)]) {
      final under = Color.alphaBlend(AppRole.shadow(0.7), picture);
      expect(contrast(AppRole.onDark, under), greaterThanOrEqualTo(4.5), reason: '$identity ${look.name} over ${picture.toARGB32().toRadixString(16)}');
    }
  });

  forEveryIdentity('a role that already reads is left as the panel gave it', (tester, identity, look) async {
    final given = loadIdentities()[identity]![look.name]! as Map<String, Object?>;
    final raw = Color(int.parse((given['on_dark']! as String).substring(1), radix: 16) | 0xFF000000);
    final under = Color.alphaBlend(AppRole.shadow(0.7), const Color(0xFFFFFFFF));
    if (contrast(raw, under) >= 4.5) expect(AppRole.onDark, raw, reason: '$identity ${look.name}');
  });
}

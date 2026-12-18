import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/user_search/presentation/search_screen/view/widgets/custom_search_bar.dart';

import '../../core/ui/conversation_kit_helpers.dart' show contrast, kitHost;
import '../../core/ui/identity_roles.dart';

/// The hint of the search box ("Search by name or ID") was the secondary ink at 80% and its search and clear glyphs the same ink
/// at 40%: 3.32:1 on the light card and 2.69:1 on the dark one, in the send sheets of the VIP, the store and the bag. A hint is a text (4.5:1, WCAG
/// 1.4.3) and a glyph a mark (3:1, WCAG 1.4.11), on the fill the box is drawn with, as it is SEEN (an ink with an alpha is laid on the fill first).
/// Held in the eight identities of the panel (`fixtures/identities.json`) in both looks: 16 looks.
void main() {
  double reads(Color ink, Color on) => contrast(Color.alphaBlend(ink, on), on);
  String hex(Color c) => '#${(c.toARGB32() & 0xFFFFFF).toRadixString(16).padLeft(6, '0').toUpperCase()}';

  forEveryIdentity('the hint reads 4.5:1 and the search and clear glyphs 3:1 on the fill of the box', (tester, identity, look) async {
    await tester.pumpWidget(kitHost(CustomSearchBar(onChanged: (_) {})));
    await tester.pump();

    final decoration = tester.widget<TextField>(find.byType(TextField)).decoration!;
    final fill = decoration.fillColor!;
    expect(fill.a, 1, reason: 'the fill the ink is measured on is opaque');

    final hint = decoration.hintStyle!.color!;
    expect(reads(hint, fill), greaterThanOrEqualTo(4.5), reason: 'the hint ($identity, ${look.name}): ink ${hex(hint)} on ${hex(fill)}');

    for (final (what, icon) in [('the search glyph', Icons.search), ('the clear glyph', Icons.cancel)]) {
      final finder = find.byIcon(icon);
      expect(finder, findsOneWidget, reason: what);
      final ink = tester.widget<Icon>(finder).color!;
      expect(reads(ink, fill), greaterThanOrEqualTo(3.0), reason: '$what ($identity, ${look.name}): ink ${hex(ink)} on ${hex(fill)}');
    }
  });
}

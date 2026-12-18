import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';
import 'identity_roles.dart';

/// The switch that is on is the brand colour, and a pale brand colour (yellow, pastel, white) is 1.3:1 on a light page: the track was a
/// pale rectangle the thumb sat on, and the only thing that said "on" was a hairline. A non-text part of a control has to read 3:1 against
/// the surface under it (WCAG 1.4.11), so the track that is on is the panel's `primary_edge` (the brand colour where it shows, a deeper tone of
/// it where it does not), and the thumb reads 3:1 on it. Held for eight identities in both looks, on the card and on the page.
void main() {
  Future<Switch> pump(WidgetTester tester, {required bool value, bool enabled = true}) async {
    await tester.pumpWidget(kitHost(AppSwitch(value: value, onChanged: enabled ? (_) {} : null)));
    return tester.widget<Switch>(find.byType(Switch));
  }

  Color track(Switch s) => s.trackColor!.resolve({})!;
  Color thumb(Switch s) => s.thumbColor!.resolve({})!;

  forEveryIdentity('the track that is on reads 3:1 on the card and on the page, and the thumb reads 3:1 on the track', (tester, identity, look) async {
    final on = await pump(tester, value: true);
    for (final (name, under) in [('card', AppRole.surface), ('page', ColorManager.scaffoldBg)]) {
      expect(contrast(track(on), under), greaterThanOrEqualTo(3), reason: 'on track over the $name ($identity, ${look.name}): ${track(on)} over $under');
    }
    expect(contrast(thumb(on), track(on)), greaterThanOrEqualTo(3), reason: 'on thumb over its track ($identity, ${look.name})');
  });

  forEveryIdentity('the track that is off keeps its thumb at 3:1 and its edge at 3:1 on the card and the page', (tester, identity, look) async {
    final off = await pump(tester, value: false);
    expect(contrast(thumb(off), track(off)), greaterThanOrEqualTo(3), reason: 'off thumb over its track ($identity, ${look.name})');
    final edge = off.trackOutlineColor!.resolve({})!;
    for (final (name, under) in [('card', AppRole.surface), ('page', ColorManager.scaffoldBg)]) {
      expect(contrast(edge, under), greaterThanOrEqualTo(3), reason: 'off edge over the $name ($identity, ${look.name})');
    }
  });

  testWidgets('a brand colour that already shows is the track as it was: the same colour, not a deeper one', (tester) async {
    addTearDown(() => AppThemeMode.setForTest(null));
    AppThemeMode.setForTest(ThemeChoice.light);
    PanelColors.install({'light': loadIdentities()['default']!['light']});
    final on = await pump(tester, value: true);
    expect(track(on), AppRole.accent);
  });

  forEveryIdentity('a disabled switch that is on is the same colour dimmed, with its edge', (tester, identity, look) async {
    final on = await pump(tester, value: true, enabled: false);
    expect(on.onChanged, isNull);
    final enabledOn = track(await pump(tester, value: true));
    expect(track(on).toARGB32() & 0xFFFFFF, enabledOn.toARGB32() & 0xFFFFFF, reason: 'the same hue as the enabled track ($identity, ${look.name})');
    expect(track(on).a, lessThan(1));
    expect(on.trackOutlineColor!.resolve({}), AppRole.primaryEdge);
  });
}

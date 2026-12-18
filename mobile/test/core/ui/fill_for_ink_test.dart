import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';

/// `ColorManager.fillForInk` keeps a fill the ink already reads on, and otherwise moves the lightness of the SAME hue away from the ink
/// just until it reads: the fill stays the colour of the panel, only a little deeper (or lighter). `AppRole.dangerFill` is that for the
/// danger role with the white ink of the kit.
void main() {
  tearDown(() => AppThemeMode.setForTest(null));

  const darkDanger = Color(0xFFEB2E2E); // the dark look of the panel: 4.23:1 with white
  const white = Color(0xFFFFFFFF);

  test('a fill the ink already reads on is returned as it is', () {
    expect(ColorManager.fillForInk(const Color(0xFFC31313), white), const Color(0xFFC31313));
    expect(ColorManager.fillForInk(const Color(0xFF101B30), white), const Color(0xFF101B30));
  });

  test('a fill the white ink does not read on is deepened to 4.5:1, same hue, a little less light', () {
    final fill = ColorManager.fillForInk(darkDanger, white);
    expect(contrast(fill, white), greaterThanOrEqualTo(4.5));
    expect(contrast(darkDanger, white), lessThan(4.5), reason: 'the panel colour is the case that was wrong: ${contrast(darkDanger, white)}');
    final was = HSLColor.fromColor(darkDanger), now = HSLColor.fromColor(fill);
    expect((now.hue - was.hue).abs(), lessThan(1.5), reason: 'the same red');
    expect(now.lightness, lessThan(was.lightness));
    expect(was.lightness - now.lightness, lessThan(0.06), reason: 'a nudge, not another colour');
  });

  test('a dark ink on a deep fill lightens the fill instead', () {
    const deepGreen = Color(0xFF1B5E20);
    const black = Color(0xFF000000);
    expect(contrast(deepGreen, black), lessThan(4.5));
    final fill = ColorManager.fillForInk(deepGreen, black);
    expect(contrast(fill, black), greaterThanOrEqualTo(4.5));
    expect(HSLColor.fromColor(fill).lightness, greaterThan(HSLColor.fromColor(deepGreen).lightness));
  });

  test('a fill that cannot read stops at the end of the scale', () {
    const grey = Color(0xFF777777);
    final fill = ColorManager.fillForInk(grey, grey);
    expect(fill.computeLuminance(), anyOf(closeTo(0, 1e-9), closeTo(1, 1e-9)), reason: 'the loop ends: pure black or pure white');
  });

  for (final look in [ThemeChoice.light, ThemeChoice.dark]) {
    test('AppRole.dangerFill carries the white ink of the kit (${look.name} look)', () {
      AppThemeMode.setForTest(look);
      expect(contrast(AppRole.dangerFill, AppRole.onDark), greaterThanOrEqualTo(4.5));
      if (look == ThemeChoice.light) {
        expect(AppRole.dangerFill, AppRole.danger, reason: 'the light danger already reads: untouched');
      } else {
        expect(AppRole.dangerFill, isNot(AppRole.danger), reason: 'the dark danger is the lighter red: deepened');
        expect(HSLColor.fromColor(AppRole.dangerFill).hue, closeTo(HSLColor.fromColor(AppRole.danger).hue, 1.5));
      }
    });
  }
}

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

/// `ColorManager.fadedInk`: the quiet ink of a tab that is not selected. 60% of the ink where that reads 4.5:1 on every surface the ink is laid on,
/// the least stronger where it does not, and never stronger than that for a surface the ink could not be on in the first place.
void main() {
  const white = Color(0xFFFFFFFF);
  const page = Color(0xFFF6F8FC);
  const purple = Color(0xFF6D28D9);
  const ink = Color(0xFF0B1020);

  double reads(Color faded, Color surface) => ColorManager.contrastRatio(Color.alphaBlend(faded, surface), surface);
  int percentOf(Color c) => (c.a * 100).round();
  int rgbOf(Color c) => c.toARGB32() & 0xFFFFFF;

  test('an ink that reads at 60% on every surface it is laid on is given at 60%, and it is the same ink', () {
    final faded = ColorManager.fadedInk(ink, over: [white, page]);
    expect(percentOf(faded), 60);
    expect(rgbOf(faded), rgbOf(ink));
  });

  test('an ink that does not read at 60% is given the least stronger alpha that does', () {
    const grey = Color(0xFF555555);
    final faded = ColorManager.fadedInk(grey, over: [white, page]);
    expect(percentOf(faded), greaterThan(60));
    expect(percentOf(faded), lessThan(100), reason: 'it is the ink at a strength that reads, not the ink in full');
    for (final surface in [white, page]) {
      expect(reads(faded, surface), greaterThanOrEqualTo(4.5), reason: 'on $surface');
    }
    final oneStepLess = grey.withValues(alpha: (percentOf(faded) - 5) / 100);
    expect([white, page].any((surface) => reads(oneStepLess, surface) < 4.5), isTrue, reason: 'five points less would not read on both');
  });

  test('the white of a purple header is held to the purple, not to a white page it could never be on', () {
    final faded = ColorManager.fadedInk(white, over: [white, page, purple]);
    expect(percentOf(faded), greaterThan(60), reason: '60% of white on that purple is 3.48:1');
    expect(percentOf(faded), lessThan(100));
    expect(reads(faded, purple), greaterThanOrEqualTo(4.5));
    final oneStepLess = white.withValues(alpha: (percentOf(faded) - 5) / 100);
    expect(reads(oneStepLess, purple), lessThan(4.5), reason: 'the least that reads');
  });

  test('an ink that reads on none of the surfaces is given at the alpha asked for', () {
    expect(percentOf(ColorManager.fadedInk(white, over: [white, page])), 60);
    expect(percentOf(ColorManager.fadedInk(white, over: [white, page], alpha: 0.5)), 50);
  });

  test('with no surface at all it is the alpha asked for', () {
    expect(percentOf(ColorManager.fadedInk(ink, over: [])), 60);
  });

  test('an ink that only just reads in full is given in full: nothing weaker reads', () {
    const barely = Color(0xFF767676);
    expect(ColorManager.contrastRatio(barely, white), greaterThanOrEqualTo(4.5));
    expect(ColorManager.fadedInk(barely, over: [white]).toARGB32(), barely.toARGB32());
  });

  test('the ratio is the one asked for', () {
    final faded = ColorManager.fadedInk(ink, over: [white], minRatio: 7);
    expect(reads(faded, white), greaterThanOrEqualTo(7));
    expect(percentOf(faded), greaterThan(60));
  });
}

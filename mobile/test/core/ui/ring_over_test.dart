import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

/// The arithmetic behind the focus ring (`ColorManager.ringOver`), the "looks different" measure it uses (`colorDistance`, CIE76 ΔE) and the ink
/// the accent becomes as text (`tintedInk`). They take colours and return a colour: no screen, no panel.
void main() {
  const white = Color(0xFFFFFFFF);
  const page = Color(0xFFF6F8FC);
  const darkCard = Color(0xFF101B30);
  const darkPage = Color(0xFF0B1221);

  group('colorDistance', () {
    test('is 0 for the same colour, 100 for black against white, and does not depend on the order', () {
      expect(ColorManager.colorDistance(white, white), 0);
      expect(ColorManager.colorDistance(const Color(0xFF000000), white), closeTo(100, 0.01));
      expect(ColorManager.colorDistance(const Color(0xFFA88C00), const Color(0xFF858890)),
          ColorManager.colorDistance(const Color(0xFF858890), const Color(0xFFA88C00)));
    });

    test('matches the published CIE76 value for sRGB red against green (170.57)', () {
      expect(ColorManager.colorDistance(const Color(0xFFFF0000), const Color(0xFF00FF00)), closeTo(170.57, 0.05));
    });

    test('sees the hue the contrast ratio does not: a yellow and a grey of one lightness are 1.08:1 and far apart', () {
      const olive = Color(0xFFA88C00);
      const grey = Color(0xFF858890);
      expect(ColorManager.contrastRatio(olive, grey), lessThan(1.1));
      expect(ColorManager.colorDistance(olive, grey), greaterThan(60));
    });

    test('sees that a mid grey and its blue-tinted twin are the same thing to the eye (ΔE 5.6)', () {
      expect(ColorManager.colorDistance(const Color(0xFF909090), const Color(0xFF858890)), closeTo(5.6, 0.2));
    });
  });

  group('ringOver', () {
    final light = [white, white, page];
    final dark = [darkCard, darkCard, darkPage];
    const idleLight = Color(0xFF858890);
    const idleDark = Color(0xFF7B8393);

    bool reads(Color c, List<Color> over) => over.every((s) => ColorManager.contrastRatio(c, s) >= 3);

    test('a colour that shows and is apart from the idle edge is returned as it is', () {
      const green = Color(0xFF047857);
      expect(ColorManager.ringOver(green, over: light, apartFrom: idleLight), green);
      const lightGreen = Color(0xFF06A779);
      expect(ColorManager.ringOver(lightGreen, over: dark, apartFrom: idleDark), lightGreen);
    });

    test('a yellow on white is taken deeper, keeps its hue, and reads 3:1 on every surface', () {
      const yellow = Color(0xFFFFD400);
      final ring = ColorManager.ringOver(yellow, over: light, apartFrom: idleLight);
      expect(reads(ring, light), isTrue, reason: ring.toARGB32().toRadixString(16));
      expect(ring.computeLuminance(), lessThan(yellow.computeLuminance()));
      expect((HSLColor.fromColor(ring).hue - HSLColor.fromColor(yellow).hue).abs(), lessThan(3));
    });

    test('and a dark one over a dark card is taken lighter, not deeper', () {
      const murky = Color(0xFF3A3A55);
      expect(reads(murky, dark), isFalse, reason: 'the premise');
      final ring = ColorManager.ringOver(murky, over: dark, apartFrom: idleDark);
      expect(reads(ring, dark), isTrue);
      expect(ring.computeLuminance(), greaterThan(murky.computeLuminance()));
    });

    test('a ring that is the idle edge\'s twin is moved apart from it (a white brand colour in the light look is a grey of ΔE 6)', () {
      const twin = Color(0xFF909090);
      expect(reads(twin, light), isTrue, reason: 'the premise: it reads, it just looks like the idle edge');
      expect(ColorManager.colorDistance(twin, idleLight), lessThan(10));
      final ring = ColorManager.ringOver(twin, over: light, apartFrom: idleLight);
      expect(ColorManager.colorDistance(ring, idleLight), greaterThanOrEqualTo(20));
      expect(reads(ring, light), isTrue);
    });

    test('the ring of the idle edge itself is not a ring: it is moved', () {
      final ring = ColorManager.ringOver(idleLight, over: light, apartFrom: idleLight);
      expect(ring, isNot(idleLight));
      expect(ColorManager.colorDistance(ring, idleLight), greaterThanOrEqualTo(20));
    });

    test('white on white goes to a grey that reads, and stops at black where nothing does', () {
      final ring = ColorManager.ringOver(white, over: [white], apartFrom: idleLight);
      expect(ColorManager.contrastRatio(ring, white), greaterThanOrEqualTo(3));
      // More than any colour can give (the scale ends at 21:1): the walk ends at the end of the scale instead of looping.
      final stuck = ColorManager.ringOver(const Color(0xFFFFD400), over: [white], apartFrom: idleLight, minRatio: 30);
      expect(stuck, const Color(0xFF000000));
    });

    test('with no surface to read on, the colour stays', () {
      expect(ColorManager.ringOver(const Color(0xFFFFD400), over: const [], apartFrom: idleLight), const Color(0xFFFFD400));
    });
  });

  group('tintedInk', () {
    test('is the plain mix of ink and tint when that reads', () {
      const ink = Color(0xFF0B1020);
      const tint = Color(0xFF047857);
      expect(ColorManager.tintedInk(ink, tint, share: 0.45, over: [white, page]), Color.lerp(ink, tint, 0.45));
    });

    test('at a share of 1 it is the tint itself where that reads, and walks down from it where it does not', () {
      const ink = Color(0xFF0B1020);
      const green = Color(0xFF047857);
      const yellow = Color(0xFFFFD400);
      expect(ColorManager.tintedInk(ink, green, share: 1, over: [white, page]), green);
      final deeper = ColorManager.tintedInk(ink, yellow, share: 1, over: [white, page]);
      expect(ColorManager.contrastRatio(deeper, white), greaterThanOrEqualTo(4.5));
      expect(ColorManager.contrastRatio(deeper, page), greaterThanOrEqualTo(4.5));
      expect(deeper, isNot(yellow));
      expect((HSLColor.fromColor(deeper).hue - HSLColor.fromColor(yellow).hue).abs(), lessThan(6), reason: 'still a yellow');
    });

    test('takes less of the tint until it reads, 4.5:1 on every surface (a white brand colour: 4.18:1 at 45%)', () {
      const ink = Color(0xFF0B1020);
      final mix45 = Color.lerp(ink, white, 0.45)!;
      expect(ColorManager.contrastRatio(mix45, white), lessThan(4.5), reason: 'the premise');
      final text = ColorManager.tintedInk(ink, white, share: 0.45, over: [white, page]);
      expect(ColorManager.contrastRatio(text, white), greaterThanOrEqualTo(4.5));
      expect(ColorManager.contrastRatio(text, page), greaterThanOrEqualTo(4.5));
      expect(text, isNot(ink), reason: 'some of the tint stays');
    });

    test('is the ink itself when no tint reads', () {
      const ink = Color(0xFF0B1020);
      expect(ColorManager.tintedInk(ink, white, share: 0.45, over: const [Color(0xFF444444)]), ink, reason: 'on a mid-dark surface neither the ink nor any mix of it with white reaches 4.5:1');
    });
  });
}

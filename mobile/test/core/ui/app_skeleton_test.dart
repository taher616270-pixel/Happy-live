import 'dart:math' as math;
import 'dart:ui' as ui;

import 'package:flutter/rendering.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:shimmer/shimmer.dart';

import 'conversation_kit_helpers.dart';

/// The placeholder block of the kit, on a card and on the page, in the light, the dark and the branded look.
///
/// On the dark look it was nearly invisible (the account page while it loads): the block was the page colour with 6% of
/// the ink, 1.04:1 against the card, and the sweep of the shimmer went to the card colour itself, so the block vanished as it passed.
/// Now the block is the ink at 12% over whatever it sits on and the sweep is a lighter step of the same ink, never the surface.
///
/// And its edge was not the block's: the first block of the four loading screens had a hairline one pixel high along its top and a few dots
/// on the circle. The shimmer paints the child in a layer and then its gradient over the layer with `srcIn`, in a rectangle
/// without anti-aliasing: the pixels at a broken edge of the block (a block that does not start on a pixel line, which is every block a screen
/// lays out with `.w` and `.h`) that the rectangle does not reach keep the colour the child itself was painted in, at the share of the pixel
/// the child covers. The child was the text ink, so that was a dark line on a white card (133,135,143 where the block is 225,226,228 and the
/// card 255,255,255) and a light one on the dark card (123,130,147 where the block is 42,51,72 and the card 16,27,48). The child only gives the shape,
/// so it is a colour of the surface, and what it leaves at the edge is a shade of the card.
void main() {
  /// The colours the shimmer paints: the block at rest, and the lighter band that sweeps over it.
  ({Color base, Color highlight}) shimmerOf(WidgetTester tester) {
    final colors = (tester.widget<Shimmer>(find.byType(Shimmer).first).gradient as LinearGradient).colors;
    return (base: colors.first, highlight: colors[2]);
  }

  forEveryLook('the block reads against the card and the page, and the sweep is lighter and never the surface', (tester, look) async {
    await tester.pumpWidget(kitHost(const AppSkeleton(width: 200, height: 16)));
    final shimmer = shimmerOf(tester);
    for (final (name, under) in [('card', AppRole.surface), ('page', ColorManager.scaffoldBg)]) {
      final base = Color.alphaBlend(shimmer.base, under);
      final highlight = Color.alphaBlend(shimmer.highlight, under);
      expect(contrast(base, under), greaterThanOrEqualTo(1.25), reason: '$look: the block on the $name');
      expect(highlight.computeLuminance(), greaterThan(base.computeLuminance()), reason: '$look: the sweep is lighter than the block');
      expect(contrast(highlight, under), greaterThanOrEqualTo(1.05), reason: '$look: the sweep on the $name is still not the $name');
    }
  });

  testWidgets('the circle and the block paint the same colours', (tester) async {
    await tester.pumpWidget(kitHost(const Column(children: [AppSkeleton.circle(), AppSkeleton(height: 12)])));
    final colors = tester.widgetList<Shimmer>(find.byType(Shimmer)).map((s) => (s.gradient as LinearGradient).colors).toList();
    expect(colors, hasLength(2));
    expect(colors[0], colors[1]);
  });

  testWidgets('the colours come from the panel: the ink of the look moves the skeleton', (tester) async {
    addTearDown(() => AppThemeMode.setForTest(null));
    AppThemeMode.setForTest(ThemeChoice.light);
    PanelColors.install({'light': {'text': '#0000FF'}});
    await tester.pumpWidget(kitHost(const AppSkeleton(width: 200, height: 16)));
    final shimmer = shimmerOf(tester);
    expect(shimmer.base.toARGB32() & 0xFFFFFF, 0x0000FF, reason: 'the block is the text ink, as the panel gives it');
    expect(shimmer.highlight.toARGB32() & 0xFFFFFF, 0x0000FF);
  });

  // The pixels of what the skeletons paint. A block and a circle are laid at ten fractions of a pixel (the edge of a block that starts at .05 of
  // a pixel is not the edge of one that starts at .55), once on a screen of 1 pixel to a dp and once on one of 2.75, where `.w` and `.h` make the
  // sizes fractional too. Every pixel in and around each of them must be one the skeleton may paint: the surface, the block, the band that
  // sweeps it, or a mix of them; a pixel outside that range is an edge stronger than the block.
  const fractions = [0.05, 0.15, 0.25, 0.35, 0.45, 0.55, 0.65, 0.75, 0.85, 0.95];

  Widget skeletonsOn(GlobalKey boundary, Color under) => RepaintBoundary(
        key: boundary,
        child: ColoredBox(
          color: under,
          child: Stack(
            children: [
              for (var i = 0; i < fractions.length; i++) ...[
                Positioned(left: 12 + fractions[i], top: 12 + 36.0 * i + fractions[i], child: const AppSkeleton(width: 140, height: 16)),
                Positioned(left: 200 + fractions[i], top: 12 + 36.0 * i + fractions[i], child: const AppSkeleton.circle(size: 24)),
              ],
            ],
          ),
        ),
      );

  List<int> rgb(Color c) => [(c.r * 255).round(), (c.g * 255).round(), (c.b * 255).round()];
  String hex(List<int> c) => c.map((v) => v.toRadixString(16).padLeft(2, '0')).join();
  int gap(List<int> a, List<int> b) => [for (var c = 0; c < 3; c++) (a[c] - b[c]).abs()].reduce((x, y) => x + y);

  Future<(ByteData, int)> capture(WidgetTester tester, GlobalKey boundary, double dpr) async {
    late (ByteData, int) pixels;
    await tester.runAsync(() async {
      final image = await (boundary.currentContext!.findRenderObject()! as RenderRepaintBoundary).toImage(pixelRatio: dpr);
      pixels = ((await image.toByteData(format: ui.ImageByteFormat.rawRgba))!, image.width);
    });
    return pixels;
  }

  forEveryLook('the edge of a block and of a circle is never stronger than the block, on whatever pixel line they start', (tester, look) async {
    for (final dpr in [1.0, 2.75]) {
      for (final (surface, under) in [('card', AppRole.surface), ('page', ColorManager.scaffoldBg)]) {
        final where = '$look, on the $surface, $dpr px to a dp';
        tester.view.devicePixelRatio = dpr;
        tester.view.physicalSize = dpr == 1 ? const Size(375, 812) : const Size(400 * 2.75, 900 * 2.75);
        await tester.pumpWidget(const SizedBox.shrink());
        final boundary = GlobalKey();
        await tester.pumpWidget(kitHost(skeletonsOn(boundary, under)));
        final shimmer = shimmerOf(tester);
        final block = rgb(Color.alphaBlend(shimmer.base, under));
        final allowed = [rgb(under), block, rgb(Color.alphaBlend(shimmer.highlight, under))];
        final low = [for (var c = 0; c < 3; c++) allowed.map((a) => a[c]).reduce(math.min) - 4];
        final high = [for (var c = 0; c < 3; c++) allowed.map((a) => a[c]).reduce(math.max) + 4];

        final (bytes, width) = await capture(tester, boundary, dpr);
        List<int> at(int x, int y) => [for (var c = 0; c < 3; c++) bytes.getUint8((y * width + x) * 4 + c)];
        final origin = tester.getTopLeft(find.byKey(boundary));
        final stray = <String>[];
        final dull = <String>[];
        for (var i = 0; i < 2 * fractions.length; i++) {
          final rect = tester.getRect(find.byType(AppSkeleton).at(i)).shift(-origin);
          final box = Rect.fromLTRB(rect.left * dpr, rect.top * dpr, rect.right * dpr, rect.bottom * dpr);
          final name = '${i.isEven ? 'block' : 'circle'} at .${(fractions[i ~/ 2] * 100).round().toString().padLeft(2, '0')}';
          for (var y = box.top.floor() - 2; y <= box.bottom.ceil() + 1; y++) {
            for (var x = box.left.floor() - 2; x <= box.right.ceil() + 1; x++) {
              final c = at(x, y);
              if (List.generate(3, (k) => c[k] < low[k] || c[k] > high[k]).any((out) => out)) stray.add('$name $x,$y=#${hex(c)}');
            }
          }
          final centre = at(box.center.dx.floor(), box.center.dy.floor());
          if (gap(centre, rgb(under)) < gap(block, rgb(under)) / 2) dull.add('$name centre #${hex(centre)}');
        }
        expect(stray, isEmpty, reason: '$where: pixels outside the surface #${hex(rgb(under))} and the block #${hex(block)} (the first 6 of ${stray.length}): ${stray.take(6).join(', ')}');
        expect(dull, isEmpty, reason: '$where: the middle of a skeleton is the block #${hex(block)}, not the surface: ${dull.take(4).join(', ')}');
      }
    }
  });
}

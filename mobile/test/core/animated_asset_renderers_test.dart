import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/animated_asset_renderers.dart';
import 'package:general/src/core/base/cache_clearers.dart';

void main() {
  setUp(() {
    animatedAssetRenderers.clear();
    cacheClearers.clear();
  });
  tearDown(() {
    animatedAssetRenderers.clear();
    cacheClearers.clear();
  });

  group('AnimatedAsset', () {

    testWidgets('it hands the request to the renderer of its kind and no other',
        (tester) async {
      String? seen;
      animatedAssetRenderers
        ..register(AnimatedAssetRenderer(
          id: 'x.b',
          kind: 'kind.b',
          build: (c, r) => const Text('b', textDirection: TextDirection.ltr),
        ))
        ..register(AnimatedAssetRenderer(
          id: 'x.a',
          kind: 'kind.a',
          build: (c, r) {
            seen = r.url;
            return const Text('a', textDirection: TextDirection.ltr);
          },
        ));
      await tester.pumpWidget(const Directionality(
        textDirection: TextDirection.ltr,
        child: AnimatedAsset(
          kind: 'kind.a',
          request: AnimatedAssetRequest(url: 'a.file'),
        ),
      ));
      expect(find.text('a'), findsOneWidget);
      expect(find.text('b'), findsNothing);
      expect(seen, 'a.file');
    });
  });

}

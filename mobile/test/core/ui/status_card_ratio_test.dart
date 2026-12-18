import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

void main() {
  // The design is 375x812; on these screens width and height scale by different factors, which is where a card sized with `.w` by `.h`
  // came out 78x131 on a phone instead of 4:7.
  for (final size in const [Size(360, 900), Size(412, 732), Size(375, 812)]) {
    testWidgets('the status page card, its strip and its skeleton keep 4:7 on ${size.width.toInt()}x${size.height.toInt()}', (tester) async {
      tester.view.physicalSize = size;
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      const item = AppStatusItem(name: 'Sara');
      await tester.pumpWidget(ScreenUtilInit(
        designSize: const Size(375, 812),
        builder: (_, __) => MaterialApp(
          home: Scaffold(
            body: Column(children: [
              const AppStatusCard(key: ValueKey('card'), item: item, ownerRing: true),
              const AppStatusStrip(key: ValueKey('strip'), items: [item], ownerRing: true),
              AppSkeleton.statusStrip(key: const ValueKey('skel'), count: 1, ownerRing: true),
            ]),
          ),
        ),
      ));
      final card = tester.getSize(find.byKey(const ValueKey('card')));
      expect(card.height / card.width, closeTo(7 / 4, 0.01), reason: 'the card');
      expect(card.width, closeTo(80.w, 0.5));
      final block = tester.getSize(find.descendant(of: find.byKey(const ValueKey('skel')), matching: find.byType(AppSkeleton)));
      expect(block.height / block.width, closeTo(7 / 4, 0.01), reason: 'the skeleton block');
      expect(block, card);
      expect(tester.getSize(find.byKey(const ValueKey('skel'))).height, closeTo(card.height, 0.5), reason: 'the skeleton row');
      expect(tester.getSize(find.descendant(of: find.byKey(const ValueKey('strip')), matching: find.byType(ListView))).height, closeTo(card.height, 0.5), reason: 'the strip row');
      await tester.pump(const Duration(milliseconds: 100));
    });
  }
}

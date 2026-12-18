import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import 'conversation_kit_helpers.dart';

/// The sm and xs buttons kept a 48 dp tap area in height only. On a 320 dp phone the requests filters were
/// 46.3 ("New", Arabic) and 47.5 ("Past") wide. A short sm / xs button is 48 x 48 at least now; a wide one keeps its own width.
void main() {
  Future<Size> measure(WidgetTester tester, String label, AppButtonSize size) async {
    tester.view.physicalSize = const Size(320, 640);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(
      kitHost(
        Align(alignment: Alignment.topLeft, child: AppButton(key: const ValueKey('b'), label: label, size: size, expand: false, onPressed: () {})),
        size: const Size(320, 640),
      ),
    );
    return tester.getSize(find.byKey(const ValueKey('b')));
  }

  for (final size in [AppButtonSize.sm, AppButtonSize.xs]) {
    for (final label in ['New', 'جديد', 'OK', '1']) {
      testWidgets('a ${size.name} "$label" on a 320 phone is a 48 x 48 tap area at least', (tester) async {
        final s = await measure(tester, label, size);
        expect(s.width, greaterThanOrEqualTo(48), reason: 'width ${s.width}');
        expect(s.height, greaterThanOrEqualTo(48), reason: 'height ${s.height}');
      });
    }
  }

  testWidgets('a wide sm button keeps its own width', (tester) async {
    final s = await measure(tester, 'Add the agency now', AppButtonSize.sm);
    expect(s.width, greaterThan(100));
  });

  testWidgets('the tap anywhere in the 48 x 48 area presses the button', (tester) async {
    var taps = 0;
    tester.view.physicalSize = const Size(320, 640);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(
      kitHost(
        Align(alignment: Alignment.topLeft, child: AppButton(key: const ValueKey('b'), label: '1', size: AppButtonSize.xs, expand: false, onPressed: () => taps++)),
        size: const Size(320, 640),
      ),
    );
    final box = tester.getRect(find.byKey(const ValueKey('b')));
    await tester.tapAt(box.topLeft + const Offset(1, 1));
    await tester.tapAt(box.bottomRight - const Offset(1, 1));
    expect(taps, 2);
  });
}

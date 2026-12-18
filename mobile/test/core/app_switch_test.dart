import 'dart:math' as math;

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

double _lum(Color c) {
  double f(double v) =>
      v <= 0.03928 ? v / 12.92 : math.pow((v + 0.055) / 1.055, 2.4).toDouble();
  return 0.2126 * f(c.r) + 0.7152 * f(c.g) + 0.0722 * f(c.b);
}

double _contrast(Color a, Color b) {
  final x = _lum(a), y = _lum(b);
  return (math.max(x, y) + 0.05) / (math.min(x, y) + 0.05);
}

/// The kit switch: off, on and disabled are three readable states; the disabled
/// thumb is a light circle at 3:1 over its track, with an outline.
void main() {
  Future<Switch> pump(WidgetTester tester, bool value, bool enabled) async {
    await tester.pumpWidget(MaterialApp(
        home: Material(
            child: AppSwitch(
                value: value, onChanged: enabled ? (_) {} : null))));
    return tester.widget<Switch>(find.byType(Switch));
  }

  Color thumb(Switch s) => s.thumbColor!.resolve({})!;
  Color track(Switch s) => s.trackColor!.resolve({})!;

  testWidgets('disabled off: light thumb 3:1 over the track, outlined',
      (tester) async {
    final s = await pump(tester, false, false);
    expect(s.onChanged, isNull);
    expect(_contrast(thumb(s), track(s)), greaterThanOrEqualTo(3));
    expect(s.trackOutlineColor!.resolve({}), AppRole.borderStrong);
  });

  testWidgets('the off look is the same circle and track enabled or not',
      (tester) async {
    final off = await pump(tester, false, true);
    expect(_contrast(thumb(off), track(off)), greaterThanOrEqualTo(3));
    final offTrack = track(off);
    final dis = await pump(tester, false, false);
    expect(track(dis), offTrack);
  });

  testWidgets('on is the accent track with the on-accent thumb', (tester) async {
    final s = await pump(tester, true, true);
    expect(track(s), AppRole.accent);
    expect(thumb(s), AppRole.onAccent);
  });
}

// The marks of an identity row at the exact edge between "the line is enough" and "a new line / smaller": three plates of 54 x 18 with a gap of 6 are
// 3 * 54 + 2 * 6 = 174 wide. At 174 they stay on one line at 18; 1 dp less and they wrap (or, without wrap, shrink to fit and stay inside the width).
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

const _subject = IdentitySubject(publicId: '1');

Widget _plate(int i, double height) => IdentityMarkBox(key: ValueKey('p$i'), height: height, aspect: 3, child: const SizedBox(width: 54, height: 18, child: ColoredBox(color: Colors.teal)));

Future<void> _pump(WidgetTester tester, double width, {required bool wrap, double minHeight = 18}) async {
  identityMarks.clear();
  identityMarks.register(IdentityMarkEntry(id: 'levels', order: 0, builder: (c, s, st) => [for (var i = 0; i < 3; i++) _plate(i, st.height)]));
  tester.view.physicalSize = const Size(375, 812);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  await tester.pumpWidget(ScreenUtilInit(
    designSize: const Size(375, 812),
    builder: (_, __) => MaterialApp(
      home: Scaffold(
        body: Align(
          alignment: Alignment.topLeft,
          child: SizedBox(
            width: width,
            child: IdentityRow(
              subject: _subject,
              listens: false,
              chips: false,
              markHeight: 18,
              markMinHeight: minHeight,
              wrapMarks: wrap,
              alignment: WrapAlignment.start,
            ),
          ),
        ),
      ),
    ),
  ));
}

void main() {
  tearDown(identityMarks.clear);

  testWidgets('exactly 174: one line, not wrapped, 18 high', (tester) async {
    await _pump(tester, 174, wrap: true);
    expect(find.byKey(const ValueKey('identity_marks_wrap')), findsNothing);
    final tops = [for (var i = 0; i < 3; i++) tester.getTopLeft(find.byKey(ValueKey('p$i'))).dy];
    expect(tops.toSet().length, 1, reason: 'one line');
    expect(tester.getSize(find.byKey(const ValueKey('p0'))).height, closeTo(18, 0.01));
    expect(tester.getBottomRight(find.byKey(const ValueKey('p2'))).dx, closeTo(174, 0.01), reason: 'the three plates and two gaps fill 174');
  });

  testWidgets('1 dp less (173): the third plate goes to a new line, still 18 high', (tester) async {
    await _pump(tester, 173, wrap: true);
    expect(find.byKey(const ValueKey('identity_marks_wrap')), findsOneWidget);
    final first = tester.getRect(find.byKey(const ValueKey('p0')));
    final third = tester.getRect(find.byKey(const ValueKey('p2')));
    expect(third.top, greaterThan(first.bottom - 1), reason: 'a new line');
    expect(third.height, closeTo(18, 0.01), reason: 'same size');
  });

  testWidgets('without wrap, 150 wide: the plates shrink so that the three and the two gaps end exactly at 150', (tester) async {
    await _pump(tester, 150, wrap: false, minHeight: 12);
    expect(tester.takeException(), isNull);
    final p0 = tester.getRect(find.byKey(const ValueKey('p0')));
    final p2 = Rect.fromPoints(tester.getTopLeft(find.byKey(const ValueKey('p2'))), tester.getBottomRight(find.byKey(const ValueKey('p2'))));
    expect(p2.right, closeTo(150, 0.05), reason: '(150 - 12) / (174 - 12) of 54 each, plus the two gaps');
    expect(p0.height, closeTo(18 * (150 - 12) / (174 - 12), 0.05));
  });

  // the 0.5 in `shown > maxWidth + 0.5` is the float error of the shrink fit: between 120 and 174 (121.3, say) the sum of the shrunk plates comes out a
  // hair (1e-14) above the width, and that must not turn into a wrap or a scroll
  for (final wrap in [true, false]) {
    testWidgets('121.3 wide, wrap=$wrap, least height 12: shrunk to fit, no wrap and no scroll', (tester) async {
      await _pump(tester, 121.3, wrap: wrap, minHeight: 12);
      expect(tester.takeException(), isNull);
      expect(find.byKey(const ValueKey('identity_marks_wrap')), findsNothing);
      expect(find.byKey(const ValueKey('identity_marks_scroll')), findsNothing);
      final tops = [for (var i = 0; i < 3; i++) tester.getTopLeft(find.byKey(ValueKey('p$i'))).dy];
      expect(tops.toSet().length, 1, reason: 'one line');
      final p2 = Rect.fromPoints(tester.getTopLeft(find.byKey(const ValueKey('p2'))), tester.getBottomRight(find.byKey(const ValueKey('p2'))));
      expect(p2.right, closeTo(121.3, 0.05));
    });
  }

  testWidgets('173.5 wide, wrap, least height 18: still one line (inside the 0.5)', (tester) async {
    await _pump(tester, 173.5, wrap: true);
    expect(find.byKey(const ValueKey('identity_marks_wrap')), findsNothing);
    final tops = [for (var i = 0; i < 3; i++) tester.getTopLeft(find.byKey(ValueKey('p$i'))).dy];
    expect(tops.toSet().length, 1, reason: 'one line');
  });
}

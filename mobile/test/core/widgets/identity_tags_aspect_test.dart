// IdentityTags and a tag that says its shape: an IdentityMarkBox is as high as a tag and as wide as its shape (contained, never squeezed into
// the 28 x 28 square); any other tag stays a picture in the square. Wrap and scroll count the tags at their drawn widths. Both directions.
// Pictures in goldens/identity_tags/; renew with: flutter test test/core/widgets/identity_tags_aspect_test.dart --update-goldens
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import '../../support/golden_fonts.dart';

const _subject = IdentitySubject(userId: null, publicId: '1');

Widget _pic(String key, Color c, String label, double w, double h) => SizedBox(
      key: ValueKey(key),
      width: w,
      height: h,
      child: DecoratedBox(
        decoration: BoxDecoration(color: c, borderRadius: BorderRadius.circular(6)),
        child: Center(child: Text(label, style: const TextStyle(color: Colors.white, fontSize: 9, fontWeight: FontWeight.w700))),
      ),
    );

Widget _wide(String key, {double aspect = 3.35}) => IdentityMarkBox(height: 28, aspect: aspect, child: _pic(key, Colors.indigo, 'WIDE', 28 * aspect, 28));
Widget _square(String key) => _pic(key, Colors.teal, 'SQ', 28, 28);

Widget _host(Widget child, TextDirection dir, {double width = 300, GlobalKey? key}) => RepaintBoundary(
      key: key,
      child: ScreenUtilInit(
        designSize: const Size(375, 812),
        builder: (_, __) => MaterialApp(
          debugShowCheckedModeBanner: false,
          theme: goldenTheme(ThemeData(fontFamily: 'AppFont')),
          builder: (context, c) => Directionality(textDirection: dir, child: c!),
          home: Scaffold(backgroundColor: const Color(0xFF3A3A3A), body: Align(alignment: AlignmentDirectional.topStart, child: SizedBox(width: width, child: child))),
        ),
      ),
    );

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  setUpAll(loadGoldenFonts);
  setUp(identityTags.clear);
  tearDown(identityTags.clear);

  for (final dir in TextDirection.values) {
    final tag = dir == TextDirection.rtl ? 'ar' : 'en';
    const side = 28 * 300 / 375;

    Future<void> pump(WidgetTester tester, List<Widget> tags, {double width = 300, GlobalKey? key}) async {
      tester.view.physicalSize = Size(width, 200);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      identityTags.register(IdentityTagEntry(id: 't', order: 0, builder: (c, s) => tags));
      await tester.pumpWidget(_host(const IdentityTags(subject: _subject), dir, width: width, key: key));
      await tester.pump();
    }

    group(tag, () {
      testWidgets('a wide tag is a tag high and as wide as its shape; a square tag is the square', (tester) async {
        await pump(tester, [_square('sq'), _wide('wide'), _square('sq2')]);
        final sq = tester.getRect(find.byKey(const ValueKey('sq')));
        final wide = tester.getRect(find.byKey(const ValueKey('wide')));
        expect(sq.width, closeTo(side, 0.01), reason: 'the square tag is as before');
        expect(sq.height, closeTo(side, 0.01));
        expect(wide.height, closeTo(side, 0.1));
        expect(wide.width / wide.height, closeTo(3.35, 0.05), reason: 'its own shape, not squeezed');
        // in reading order: the wide one starts where the square one ends
        if (dir == TextDirection.ltr) {
          expect(wide.left, greaterThan(sq.right));
        } else {
          expect(wide.right, lessThan(sq.left));
        }
      });

      testWidgets('wide tags wrap and scroll by their drawn widths, not as squares', (tester) async {
        // 12 tags 3:1 = 84 wide each: 3 a line at 300, so 4 lines; counted as squares it would have been 2
        await pump(tester, [for (var i = 0; i < 12; i++) _wide('w$i', aspect: 3)]);
        expect(find.byKey(const ValueKey('identity_tags_scroll')), findsOneWidget);
        expect(tester.getSize(find.byType(IdentityTags)).height, closeTo(2 * side + 6 * 300 / 375, 0.5), reason: 'two lines, the rest scrolls');
        final scroll = find.byKey(const ValueKey('identity_tags_scroll'));
        await tester.dragUntilVisible(find.byKey(const ValueKey('w11')), scroll, const Offset(0, -40));
        expect(find.byKey(const ValueKey('w11')), findsOneWidget);
      });

      testWidgets('two wide tags that fit two lines do not scroll', (tester) async {
        await pump(tester, [for (var i = 0; i < 5; i++) _wide('w$i', aspect: 3)]);
        expect(find.byKey(const ValueKey('identity_tags_scroll')), findsNothing);
      });

      testWidgets('picture: wide and square tags', (tester) async {
        final key = GlobalKey();
        await pump(tester, [_square('a'), _wide('b'), _square('c'), _wide('d', aspect: 2), _square('e'), _wide('f'), _square('g')], key: key);
        await expectLater(find.byKey(key), matchesGoldenFile('goldens/identity_tags/wide_and_square_$tag.png'));
      });
    });
  }
}

// The identity row with its marks (a plate and three level pictures, placeholders) at 375 and 360, Arabic: one line, the marks scaled to fit.
// Kept as pictures in goldens/identity/ and compared pixel for pixel (fonts are the same on every machine, test/support/golden_fonts.dart).
// Make or renew them with: flutter test test/core/widgets/identity_row_marks_golden_test.dart --update-goldens
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';

import '../../support/golden_fonts.dart';

const _subject = IdentitySubject(publicId: '222', flagIso: 'EG', age: 31, gender: 1);

Widget _picture(Color a, Color b, String label) => DecoratedBox(
      decoration: BoxDecoration(gradient: LinearGradient(colors: [a, b]), borderRadius: BorderRadius.circular(6)),
      child: Center(child: Text(label, style: const TextStyle(color: Colors.white, fontSize: 9, fontWeight: FontWeight.w700))),
    );

void _fill() {
  Places.register(
    'user.flag',
    PlaceEntry(id: 'test_flag', data: {
      'builder': (BuildContext c, Map<String, Object?> a) =>
          Container(width: a['width'] as double, height: a['height'] as double, decoration: BoxDecoration(color: const Color(0xFFCE1126), borderRadius: BorderRadius.circular(2))),
    }),
  );
  identityMarks.register(IdentityMarkEntry(
    id: 'plate',
    order: 0,
    builder: (c, s, st) => [IdentityMarkBox(height: st.height, aspect: 3, child: SizedBox(width: 66, height: 22, child: _picture(const Color(0xFFB8860B), const Color(0xFFFFD700), 'PLATE')))],
  ));
  identityMarks.register(IdentityMarkEntry(
    id: 'ranks',
    order: 10,
    builder: (c, s, st) => [
      for (final (i, color) in [Colors.indigo, Colors.teal, Colors.deepOrange].indexed)
        IdentityMarkBox(height: st.height, aspect: 2.5, child: SizedBox(width: 55, height: 22, child: _picture(color, color.withValues(alpha: 0.6), 'Lv.${i + 4}'))),
    ],
  ));
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  setUpAll(() async {
    await loadGoldenFonts();
  });
  setUp(_fill);
  tearDown(() {
    Places.clear();
    identityMarks.clear();
    identityChips.clear();
  });

  for (final width in [375.0, 360.0]) {
    testWidgets('flag, age, ID, plate and three ranks: one line at ${width.toInt()}, Arabic', (tester) async {
      tester.view.physicalSize = Size(width, 90);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      final key = GlobalKey();
      await tester.pumpWidget(RepaintBoundary(
        key: key,
        child: ScreenUtilInit(
          designSize: const Size(375, 812),
          builder: (_, __) => MaterialApp(
            debugShowCheckedModeBanner: false,
            theme: goldenTheme(ThemeData(fontFamily: 'AppFont')),
            builder: (context, c) => Directionality(
              textDirection: TextDirection.rtl,
              child: DefaultTextStyle.merge(style: const TextStyle(fontFamily: 'AppFont', fontFamilyFallback: ['NotoSansArabic']), child: c!),
            ),
            home: const Scaffold(
              backgroundColor: Color(0xFF3A3A3A),
              body: Padding(padding: EdgeInsets.fromLTRB(16, 24, 16, 0), child: IdentityRow(subject: _subject, surface: IdentitySurface.photo, alignment: WrapAlignment.start)),
            ),
          ),
        ),
      ));
      await tester.pump(const Duration(milliseconds: 100));
      // one line: the row is as tall as one chip
      expect(tester.getSize(find.byType(IdentityRow)).height, lessThan(IdentityTokens.chipHeight.w + 6));
      await expectLater(find.byKey(key), matchesGoldenFile('goldens/identity/marks_${width.toInt()}_ar.png'));
    });
  }
}

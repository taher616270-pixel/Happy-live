// The small profile sheet's IdentityBlock: the lead mark (the VIP badge, a mark ordered below 10) is drawn large beside the rows on the side
// opposite the start edge, not inside the levels row; a user without one gets the rows over the whole width as before. Both directions.
// Picture in goldens/identity_block/; renew with: flutter test test/core/widgets/identity_block_lead_test.dart --update-goldens
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';

import '../../support/golden_fonts.dart';

const _subject = IdentitySubject(publicId: '222', flagIso: 'EG', age: 31, gender: 1);

Widget _plate(Color a, String label) => SizedBox(
      width: 55,
      height: 22,
      child: DecoratedBox(
        decoration: BoxDecoration(gradient: LinearGradient(colors: [a, a.withValues(alpha: 0.6)]), borderRadius: BorderRadius.circular(11)),
        child: Center(child: Text(label, style: const TextStyle(color: Colors.white, fontSize: 9, fontWeight: FontWeight.w700))),
      ),
    );

void _fill({bool lead = true}) {
  Places.register('user.flag', PlaceEntry(id: 'f', data: {'builder': (BuildContext c, Map<String, Object?> a) => const SizedBox(width: 18, height: 12, child: ColoredBox(color: Color(0xFFCE1126)))}));
  if (lead) {
    identityMarks.register(IdentityMarkEntry(id: 'lead', order: 0, builder: (c, s, st) => [IdentityMarkBox(key: const ValueKey('lead_pic'), height: st.height, aspect: 1, child: const SizedBox(width: 56, height: 56, child: DecoratedBox(decoration: BoxDecoration(color: Color(0xFFB8860B), shape: BoxShape.circle))))]));
  }
  identityMarks.register(IdentityMarkEntry(
    id: 'levels',
    order: 10,
    builder: (c, s, st) => [
      IdentityMarkBox(key: const ValueKey('lv_a'), height: st.height, aspect: 2.5, child: _plate(Colors.indigo, 'Lv.21')),
      IdentityMarkBox(key: const ValueKey('lv_b'), height: st.height, aspect: 2.5, child: _plate(Colors.deepPurple, 'Lv.26')),
    ],
  ));
}

void _clear() {
  identityChips.clear();
  identityMarks.clear();
  identityTags.clear();
  identityStrip.clear();
  identityDataSources.clear();
  IdentityDirectory.instance.reset();
  Places.clear();
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  setUpAll(loadGoldenFonts);
  setUp(_clear);
  tearDown(_clear);

  for (final dir in TextDirection.values) {
    final tag = dir == TextDirection.rtl ? 'ar' : 'en';

    Future<void> pump(WidgetTester tester, {GlobalKey? key}) async {
      tester.view.physicalSize = const Size(360, 150);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      await tester.pumpWidget(RepaintBoundary(
        key: key,
        child: ScreenUtilInit(
          designSize: const Size(375, 812),
          builder: (_, __) => MaterialApp(
            debugShowCheckedModeBanner: false,
            theme: goldenTheme(ThemeData(fontFamily: 'AppFont')),
            builder: (context, c) => Directionality(textDirection: dir, child: DefaultTextStyle.merge(style: const TextStyle(fontFamily: 'AppFont', fontFamilyFallback: ['NotoSansArabic']), child: c!)),
            home: const Scaffold(
              backgroundColor: Color(0xFF3A3A3A),
              body: Padding(padding: EdgeInsets.fromLTRB(16, 20, 16, 0), child: IdentityBlock(subject: _subject, centered: true, surface: IdentitySurface.photo)),
            ),
          ),
        ),
      ));
      await tester.pump(const Duration(milliseconds: 100));
    }

    group('sheet, $tag', () {
      testWidgets('the lead mark is large on the far side, not in the levels row', (tester) async {
        _fill();
        await pump(tester);
        final lead = tester.getRect(find.byKey(const ValueKey('lead_pic')));
        final lvA = tester.getRect(find.byKey(const ValueKey('lv_a')));
        expect(lead.height, closeTo(56 * 360 / 375, 0.1), reason: 'large, as the sheet allows');
        expect(lead.height, greaterThan(lvA.height * 1.8));
        expect(lead.overlaps(lvA), isFalse);
        if (dir == TextDirection.ltr) {
          expect(lead.left, greaterThan(lvA.right - 1), reason: 'on the end side');
          expect(lead.right, closeTo(344, 1));
        } else {
          expect(lead.right, lessThan(lvA.left + 1));
          expect(lead.left, closeTo(16, 1));
        }
        expect(find.descendant(of: find.byType(IdentityRow), matching: find.byKey(const ValueKey('lead_pic'))), findsNothing, reason: 'not in the row');
      });

      testWidgets('two rows: the flag, age and ID; then the levels at 20; the lead mark beside both', (tester) async {
        _fill();
        await pump(tester);
        final chips = tester.getRect(find.byKey(const ValueKey('identity_block_chips')));
        final marks = tester.getRect(find.byKey(const ValueKey('identity_block_marks')));
        final lead = tester.getRect(find.byKey(const ValueKey('lead_pic')));
        expect(chips.bottom, lessThanOrEqualTo(marks.top), reason: 'chips above the levels');
        expect(find.descendant(of: find.byKey(const ValueKey('identity_block_chips')), matching: find.byKey(const ValueKey('identity_id'))), findsOneWidget);
        expect(find.descendant(of: find.byKey(const ValueKey('identity_block_chips')), matching: find.byKey(const ValueKey('identity_age_gender'))), findsOneWidget);
        expect(tester.getSize(find.byKey(const ValueKey('lv_a'))).height, closeTo(20 * 360 / 375, 0.1));
        expect(lead.top, lessThanOrEqualTo(chips.center.dy), reason: 'it covers the first row');
        expect(lead.bottom, greaterThanOrEqualTo(marks.center.dy), reason: 'and the second');
        for (final r in [chips, marks]) {
          final gapPx = dir == TextDirection.ltr ? lead.left - r.right : r.left - lead.right;
          expect(gapPx, greaterThanOrEqualTo(8 * 360 / 375 - 0.5));
        }
      });

      testWidgets('the ID and age text is 12 on a standard chip at 360, the chip not taller than 24', (tester) async {
        _fill();
        await pump(tester);
        for (final k in ['identity_id', 'identity_age_gender']) {
          final chip = tester.getRect(find.byKey(ValueKey(k)));
          expect(chip.height, lessThanOrEqualTo(24.0), reason: k);
        }
        final text = tester.widget<Text>(find.descendant(of: find.byKey(const ValueKey('identity_age_gender')), matching: find.byType(Text)).first);
        final size = (text.style?.fontSize) ?? DefaultTextStyle.of(tester.element(find.byKey(const ValueKey('identity_age_gender')))).style.fontSize;
        expect(size, greaterThanOrEqualTo(12.0));
        final id = tester.widget<Text>(find.descendant(of: find.byKey(const ValueKey('identity_id')), matching: find.byType(Text)).first);
        expect(id.style?.fontSize ?? 0, greaterThanOrEqualTo(12.0), reason: 'the ID number');
      });

      testWidgets('without a lead mark the rows are centred over the whole width', (tester) async {
        _fill(lead: false);
        await pump(tester);
        expect(tester.getSize(find.byKey(const ValueKey('identity_block_lead'))), Size.zero);
        final row = tester.getRect(find.byKey(const ValueKey('identity_block_chips')));
        expect((row.center.dx - 180).abs(), lessThan(1.5), reason: 'centred on the sheet');
      });

      testWidgets('picture: the sheet with a lead mark', (tester) async {
        _fill();
        final key = GlobalKey();
        await pump(tester, key: key);
        await expectLater(find.byKey(key), matchesGoldenFile('goldens/identity_block/lead_$tag.png'));
      });
    });
  }
}

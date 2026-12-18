// The identity block of the big profile header: name with the tags beside it (wrap, then scroll), then flag/age/ID, then the marks (VIP,
// levels), then the medals strip; a part nobody fills takes no room. Checked at 360 in both directions, and kept as pictures in
// goldens/identity_header/ (fonts are the same on every machine, test/support/golden_fonts.dart).
// Make or renew the pictures with: flutter test test/core/widgets/identity_header_block_test.dart --update-goldens
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';

import '../../support/golden_fonts.dart';

const _subject = IdentitySubject(publicId: '222', flagIso: 'EG', age: 31, gender: 1);
const _bare = IdentitySubject();

Widget _picture(Color a, String label) => DecoratedBox(
      decoration: BoxDecoration(gradient: LinearGradient(colors: [a, a.withValues(alpha: 0.6)]), borderRadius: BorderRadius.circular(6)),
      child: Center(child: Text(label, style: const TextStyle(color: Colors.white, fontSize: 9, fontWeight: FontWeight.w700))),
    );

Widget _dot(String key) => SizedBox(key: ValueKey(key), width: 10, height: 10);

void _clear() {
  identityChips.clear();
  identityMarks.clear();
  identityTags.clear();
  identityStrip.clear();
  identityDataSources.clear();
  IdentityDirectory.instance.reset();
  Places.clear();
}

void _fill({int tags = 0, int strip = 0, bool marks = true}) {
  Places.register(
    'user.flag',
    PlaceEntry(id: 'test_flag', data: {
      'builder': (BuildContext c, Map<String, Object?> a) =>
          Container(width: a['width'] as double, height: a['height'] as double, decoration: BoxDecoration(color: const Color(0xFFCE1126), borderRadius: BorderRadius.circular(2))),
    }),
  );
  if (marks) {
    identityMarks.register(IdentityMarkEntry(
      id: 'vip',
      order: 0,
      builder: (c, s, st) => [IdentityMarkBox(key: const ValueKey('m_vip'), height: st.height, aspect: 1, child: SizedBox(width: 44, height: 44, child: _picture(Colors.amber.shade800, 'VIP')))],
    ));
    identityMarks.register(IdentityMarkEntry(
      id: 'levels',
      order: 10,
      builder: (c, s, st) => [
        for (final (i, color) in [Colors.indigo, Colors.teal, Colors.deepOrange].indexed)
          IdentityMarkBox(key: ValueKey('m_lv$i'), height: st.height, aspect: 2.5, child: SizedBox(width: 55, height: 22, child: _picture(color, 'Lv.${21 + i}'))),
      ],
    ));
  }
  if (tags > 0) {
    identityTags.register(IdentityTagEntry(
      id: 'badges',
      order: 0,
      builder: (c, s) => [
        for (var i = 0; i < tags; i++)
          DecoratedBox(key: ValueKey('tag$i'), decoration: BoxDecoration(color: Colors.primaries[i % Colors.primaries.length], shape: BoxShape.circle)),
      ],
    ));
  }
  if (strip > 0) {
    identityStrip.register(IdentityStripEntry(
      id: 'medals',
      order: 0,
      builder: (c, s) => [for (var i = 0; i < strip; i++) DecoratedBox(key: ValueKey('medal$i'), decoration: BoxDecoration(color: Colors.primaries[(i + 3) % Colors.primaries.length], shape: BoxShape.circle))],
    ));
  }
}

Widget _host(IdentitySubject subject, {required TextDirection dir, required String name, GlobalKey? key, double scale = 1}) => RepaintBoundary(
      key: key,
      child: ScreenUtilInit(
        designSize: const Size(375, 812),
        builder: (_, __) => MaterialApp(
          debugShowCheckedModeBanner: false,
          theme: goldenTheme(ThemeData(fontFamily: 'AppFont')),
          builder: (context, c) => MediaQuery(
            data: MediaQuery.of(context).copyWith(textScaler: TextScaler.linear(scale)),
            child: Directionality(
              textDirection: dir,
              child: DefaultTextStyle.merge(style: const TextStyle(fontFamily: 'AppFont', fontFamilyFallback: ['NotoSansArabic']), child: c!),
            ),
          ),
          home: Scaffold(
            backgroundColor: const Color(0xFF3A3A3A),
            body: Align(
              alignment: AlignmentDirectional.topStart,
              child: Padding(
                padding: const EdgeInsets.fromLTRB(16, 24, 16, 0),
                child: IdentityHeaderBlock(
                  subject: subject,
                  name: name,
                  nameStyle: TextStyle(color: AppRole.onDark, fontSize: 18.sp, fontWeight: FontWeight.w700),
                ),
              ),
            ),
          ),
        ),
      ),
    );

const _names = {TextDirection.rtl: 'احمد سمير', TextDirection.ltr: 'Ahmed Samir'};

Future<void> _pump(WidgetTester tester, IdentitySubject subject, TextDirection dir, {GlobalKey? key, double width = 360, double scale = 1, String? name}) async {
  tester.view.physicalSize = Size(width, 330);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  await tester.pumpWidget(_host(subject, dir: dir, name: name ?? _names[dir]!, key: key, scale: scale));
  await tester.pump(const Duration(milliseconds: 100));
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  setUpAll(() async {
    await loadGoldenFonts();
  });
  setUp(_clear);
  tearDown(_clear);

  for (final dir in TextDirection.values) {
    final tag = dir == TextDirection.rtl ? 'ar' : 'en';

    group('360, $tag', () {
      testWidgets('name and tags, then flag/age/ID, then the marks, then the strip, top to bottom', (tester) async {
        _fill(tags: 3, strip: 4);
        await _pump(tester, _subject, dir);
        double y(Finder f) => tester.getTopLeft(f).dy;
        final ys = [
          y(find.byKey(const ValueKey('identity_header_name'))),
          y(find.byKey(const ValueKey('identity_age_gender'))),
          y(find.byKey(const ValueKey('m_lv0'))),
          y(find.byKey(const ValueKey('medal0'))),
        ];
        expect(ys, orderedEquals([...ys]..sort()), reason: 'top to bottom: $ys');
        expect(ys.toSet().length, 4);
        // the tags are on the name's own line
        final nameBox = tester.getRect(find.byKey(const ValueKey('identity_header_name')));
        final tagBox = tester.getRect(find.byKey(const ValueKey('tag0')));
        expect(tagBox.center.dy, closeTo(nameBox.center.dy, 4));
        // flag, age and ID share one line; the marks do not share it
        final flagY = tester.getCenter(find.byKey(const ValueKey('identity_flag'))).dy;
        expect(flagY, closeTo(tester.getCenter(find.byKey(const ValueKey('identity_age_gender'))).dy, 1));
        expect(flagY, isNot(closeTo(tester.getCenter(find.byKey(const ValueKey('m_lv0'))).dy, 6)));
      });

      testWidgets('the tags sit beside the name on its starting side, in reading order', (tester) async {
        _fill(tags: 3);
        await _pump(tester, _subject, dir);
        final name = tester.getRect(find.byKey(const ValueKey('identity_header_name')));
        final first = tester.getRect(find.byKey(const ValueKey('tag0')));
        final second = tester.getRect(find.byKey(const ValueKey('tag1')));
        if (dir == TextDirection.ltr) {
          expect(first.left, greaterThan(name.right - 1));
          expect(second.left, greaterThan(first.right - 1));
        } else {
          expect(first.right, lessThan(name.left + 1));
          expect(second.right, lessThan(first.left + 1));
        }
      });

      testWidgets('more tags than a line wrap to a second line and do not scroll', (tester) async {
        _fill(tags: 12);
        await _pump(tester, _subject, dir);
        final top = tester.getTopLeft(find.byKey(const ValueKey('tag0'))).dy;
        final last = tester.getTopLeft(find.byKey(const ValueKey('tag11'))).dy;
        expect(last, greaterThan(top + 10), reason: 'the 12th tag is on a later line');
        final scroll = tester.state<ScrollableState>(find.descendant(of: find.byKey(const ValueKey('identity_header_name_scroll')), matching: find.byType(Scrollable)));
        expect(scroll.position.maxScrollExtent, 0);
      });

      testWidgets('past two lines the name part is two and a half lines high and scrolls, the same in both directions', (tester) async {
        _fill(tags: 40);
        await _pump(tester, _subject, dir);
        final box = tester.getRect(find.byKey(const ValueKey('identity_header_name_scroll')));
        const tag = 24 * 360 / 375;
        // two full lines and the upper half of the third: more is there, and the page is not pushed down
        expect(box.height, closeTo(tag * 2.5 + 6 * 360 / 375 * 2 + 0.6, 3.0), reason: 'height ${box.height}');
        final row3 = tester.getRect(find.byKey(const ValueKey('tag24')));
        expect(row3.top, lessThan(box.bottom - tag / 4), reason: 'the third line shows by about half');
        expect(row3.bottom, greaterThan(box.bottom + tag / 4), reason: 'and is cut there, not whole');
        final scroll = tester.state<ScrollableState>(find.descendant(of: find.byKey(const ValueKey('identity_header_name_scroll')), matching: find.byType(Scrollable)));
        expect(scroll.position.maxScrollExtent, greaterThan(0));
        await tester.drag(find.byKey(const ValueKey('identity_header_name_scroll')), const Offset(0, -400));
        await tester.pump();
        expect(scroll.position.pixels, closeTo(scroll.position.maxScrollExtent, 0.01));
      });

      testWidgets('flag, age and ID follow the reading direction; only the ID reads left to right inside its own chip', (tester) async {
        _fill();
        await _pump(tester, _subject, dir);
        final flag = tester.getRect(find.byKey(const ValueKey('identity_flag')));
        final age = tester.getRect(find.byKey(const ValueKey('identity_age_gender')));
        final id = tester.getRect(find.byKey(const ValueKey('identity_id')));
        if (dir == TextDirection.ltr) {
          expect([flag.left, age.left, id.left], orderedEquals([...[flag.left, age.left, id.left]]..sort()));
          expect(flag.right, lessThanOrEqualTo(age.left));
          expect(age.right, lessThanOrEqualTo(id.left));
          expect(flag.left, lessThan(60), reason: 'the first chip starts at the left edge');
        } else {
          expect(flag.left, greaterThanOrEqualTo(age.right));
          expect(age.left, greaterThanOrEqualTo(id.right));
          expect(flag.right, greaterThan(300), reason: 'the first chip starts at the right edge');
        }
        // the ID chip is LTR inside itself in both directions
        final inside = tester.widget<Directionality>(find.descendant(of: find.byKey(const ValueKey('identity_id')), matching: find.byType(Directionality)).first);
        expect(inside.textDirection, TextDirection.ltr);
        // the row itself is not forced LTR: the marks row below starts on the same edge as the chips row
        final vip = tester.getRect(find.byKey(const ValueKey('m_lv0')));
        if (dir == TextDirection.ltr) {
          expect(vip.left, closeTo(flag.left, 1));
        } else {
          expect(vip.right, closeTo(flag.right, 1));
        }
      });

      testWidgets('the level marks are 20 high, the lead mark 88, the chips 20, the medals 26', (tester) async {
        _fill(strip: 3);
        await _pump(tester, _subject, dir);
        const scale = 360 / 375;
        expect(tester.getSize(find.byKey(const ValueKey('m_vip'))).height, closeTo(88 * scale, 0.1), reason: 'the lead mark is large');
        expect(tester.getSize(find.byKey(const ValueKey('m_lv0'))).height, closeTo(20 * scale, 0.1));
        expect(tester.getSize(find.byKey(const ValueKey('identity_age_gender'))).height, closeTo(20 * scale, 0.1));
        expect(tester.getSize(find.byKey(const ValueKey('medal0'))).height, closeTo(26 * scale, 0.1));
      });

      testWidgets('a long name stays on one line with an ellipsis and the tags go to the next line', (tester) async {
        _fill(tags: 4);
        await _pump(tester, _subject, dir, name: List.filled(14, _names[dir]!).join(' '));
        final nameBox = tester.getRect(find.byKey(const ValueKey('identity_header_name')));
        const oneLine = 18 * 360 / 375 * 1.3;
        expect(nameBox.height, lessThan(oneLine * 1.5), reason: 'one line, not two: ${nameBox.height}');
        expect(nameBox.width, greaterThan(300), reason: 'the name takes the whole line');
        expect(tester.getTopLeft(find.byKey(const ValueKey('tag0'))).dy, greaterThanOrEqualTo(nameBox.bottom - 1), reason: 'the tags are under it');
        expect(tester.takeException(), isNull);
      });

      testWidgets('what the directory read for the user reaches the marks of the header', (tester) async {
        _fill(marks: false);
        identityDataSources.register(IdentityDataSource(
          id: 'src',
          order: 0,
          load: (ids) async => {for (final i in ids) i: <String, Object?>{'ok': true}},
        ));
        identityMarks.register(IdentityMarkEntry(id: 'v', order: 0, builder: (c, s, st) => s.loaded['src'] == null ? null : [_dot('mark_drawn')]));
        await _pump(tester, const IdentitySubject(userId: '7', publicId: '222', flagIso: 'EG', age: 31, gender: 1), dir);
        await tester.pump();
        expect(find.byKey(const ValueKey('mark_drawn')), findsOneWidget);
      });

      testWidgets('at a 1.3 system text scale the name line grows and the cap still shows two lines and half of the third', (tester) async {
        _fill(tags: 40);
        await _pump(tester, _subject, dir, scale: 1.3);
        final box = tester.getRect(find.byKey(const ValueKey('identity_header_name_scroll')));
        const tag = 24 * 360 / 375;
        final name = tester.getRect(find.byKey(const ValueKey('identity_header_name')));
        expect(name.bottom, lessThanOrEqualTo(box.bottom), reason: 'the first line is whole');
        final row3 = tester.getRect(find.byKey(const ValueKey('tag24')));
        expect(row3.top, lessThan(box.bottom - tag / 4), reason: 'the third line still shows by about half');
        expect(row3.bottom, greaterThan(box.bottom + tag / 4));
      });

      testWidgets('the lead mark (VIP) is large on the side opposite the avatar and is not in the levels row', (tester) async {
        _fill(tags: 2, strip: 3);
        await _pump(tester, _subject, dir);
        final lead = tester.getRect(find.byKey(const ValueKey('m_vip')));
        final chips = tester.getRect(find.byKey(const ValueKey('identity_header_chips')));
        final lv = tester.getRect(find.byKey(const ValueKey('m_lv0')));
        // the avatar and the name start on one side; the lead mark is on the other
        if (dir == TextDirection.ltr) {
          expect(lead.left, greaterThanOrEqualTo(chips.left + 150), reason: 'on the right');
          expect(lead.right, closeTo(344, 4));
        } else {
          expect(lead.right, lessThanOrEqualTo(chips.right - 150), reason: 'on the left');
          expect(lead.left, closeTo(16, 4));
        }
        expect(find.descendant(of: find.byKey(const ValueKey('identity_header_marks')), matching: find.byKey(const ValueKey('m_vip'))), findsNothing);
        expect(find.descendant(of: find.byKey(const ValueKey('identity_header_marks')), matching: find.byKey(const ValueKey('m_lv0'))), findsOneWidget);
        // it does not overlap any row, and it ends where the last row ends
        for (final k in ['identity_header_chips', 'identity_header_marks', 'identity_header_strip']) {
          final row = tester.getRect(find.byKey(ValueKey(k)));
          expect(row.overlaps(lead), isFalse, reason: k);
        }
        expect(lead.bottom, closeTo(tester.getRect(find.byKey(const ValueKey('identity_header_strip'))).bottom, 1));
        // at least 8 dp between it and the nearest chip, level plate or medal
        final near = [
          for (final k in ['identity_flag', 'identity_age_gender', 'identity_id', 'm_lv0', 'm_lv1', 'm_lv2', 'medal0', 'medal1', 'medal2']) if (find.byKey(ValueKey(k)).evaluate().isNotEmpty) tester.getRect(find.byKey(ValueKey(k))),
        ];
        for (final r in near) {
          final gapPx = dir == TextDirection.ltr ? lead.left - r.right : r.left - lead.right;
          if (r.top < lead.bottom && r.bottom > lead.top) expect(gapPx, greaterThanOrEqualTo(8 * 360 / 375 - 0.5), reason: 'gap to $r');
        }
        expect(lv.height, closeTo(20 * 360 / 375, 0.1));
      });

      testWidgets('a user with no VIP: no lead mark and the rows take the whole width', (tester) async {
        _fill(strip: 2);
        identityMarks.clear();
        identityMarks.register(IdentityMarkEntry(id: 'levels', order: 10, builder: (c, s, st) => [IdentityMarkBox(key: const ValueKey('m_lv0'), height: st.height, aspect: 2.5, child: const SizedBox(width: 55, height: 22))]));
        await _pump(tester, _subject, dir);
        expect(tester.getSize(find.byKey(const ValueKey('identity_header_lead'))), Size.zero);
        final chips = tester.getRect(find.byKey(const ValueKey('identity_header_chips')));
        final name = tester.getRect(find.byKey(const ValueKey('identity_header_name')));
        expect(chips.top, greaterThanOrEqualTo(name.bottom));
        expect(find.byKey(const ValueKey('m_lv0')), findsOneWidget);
      });

      testWidgets('a wide badge (VIP/level plate, 3.35:1) is shown whole at 20 high, contained and not cropped', (tester) async {
        _fill(marks: false);
        identityMarks.register(IdentityMarkEntry(
          id: 'wide',
          order: 11,
          builder: (c, s, st) => [IdentityMarkBox(key: const ValueKey('wide_mark'), height: st.height, aspect: 174 / 52, child: SizedBox(key: const ValueKey('wide_pic'), width: 174, height: 52, child: _picture(Colors.indigo, 'Lv.26')))],
        ));
        await _pump(tester, _subject, dir);
        final box = tester.getRect(find.byKey(const ValueKey('wide_mark')));
        final pic = tester.getRect(find.byKey(const ValueKey('wide_pic')));
        expect(box.height, closeTo(20 * 360 / 375, 0.1));
        expect(box.width / box.height, closeTo(174 / 52, 0.05), reason: 'its own shape, not a square');
        expect(pic.width / pic.height, closeTo(174 / 52, 0.05), reason: 'the picture is not stretched');
        expect(pic.left, greaterThanOrEqualTo(box.left - 0.5));
        expect(pic.right, lessThanOrEqualTo(box.right + 0.5));
        expect(pic.top, greaterThanOrEqualTo(box.top - 0.5));
        expect(pic.bottom, lessThanOrEqualTo(box.bottom + 0.5));
      });

      testWidgets('a wide tag beside the name is contained in its box: whole, in shape, not cropped', (tester) async {
        _fill();
        identityTags.register(IdentityTagEntry(
          id: 'wide_tag',
          order: 0,
          builder: (c, s) => [IdentityMarkBox(height: 28, aspect: 90 / 28, child: SizedBox(key: const ValueKey('wide_tag_pic'), width: 90, height: 28, child: _picture(Colors.teal, 'WIDE')))],
        ));
        await _pump(tester, _subject, dir);
        final pic = tester.getRect(find.byKey(const ValueKey('wide_tag_pic')));
        const scale = 24 * 360 / 375;
        expect(pic.width / pic.height, closeTo(90 / 28, 0.05), reason: 'its own shape');
        expect(pic.height, closeTo(scale, 0.1), reason: 'at the tag height');
        expect(pic.width, greaterThan(scale * 2), reason: 'wide, not squeezed into a square');
      });

      testWidgets('a mark row that does not fit scrolls sideways, on its own line', (tester) async {
        _fill();
        identityMarks.register(IdentityMarkEntry(
          id: 'more',
          order: 20,
          builder: (c, s, st) => [for (var i = 0; i < 6; i++) IdentityMarkBox(height: st.height, aspect: 3, child: const SizedBox(width: 66, height: 22))],
        ));
        await _pump(tester, _subject, dir);
        expect(find.byKey(const ValueKey('identity_marks_scroll')), findsOneWidget);
        expect(tester.takeException(), isNull);
      });

      testWidgets('a user with nothing: no row, no gap; only the name is drawn', (tester) async {
        await _pump(tester, _bare, dir);
        final size = tester.getSize(find.byType(IdentityHeaderBlock));
        final name = tester.getSize(find.byKey(const ValueKey('identity_header_name')));
        expect(size.height, name.height);
        expect(find.byKey(const ValueKey('identity_header_strip')), findsOneWidget);
        expect(tester.getSize(find.byKey(const ValueKey('identity_header_strip'))).height, 0);
        expect(tester.getSize(find.byKey(const ValueKey('identity_header_chips'))).height, 0);
        expect(tester.getSize(find.byKey(const ValueKey('identity_header_marks'))).height, 0);
      });

      testWidgets('no marks and no medals: the line under the chips is the last thing', (tester) async {
        _fill(tags: 2, marks: false);
        await _pump(tester, _subject, dir);
        final block = tester.getRect(find.byType(IdentityHeaderBlock));
        final chips = tester.getRect(find.byKey(const ValueKey('identity_header_chips')));
        expect(block.bottom, closeTo(chips.bottom, 0.5));
      });

      testWidgets('picture: many tags wrapped (12)', (tester) async {
        _fill(tags: 12, strip: 5);
        final key = GlobalKey();
        await _pump(tester, _subject, dir, key: key);
        await expectLater(find.byKey(key), matchesGoldenFile('goldens/identity_header/wrap12_$tag.png'));
      });

      testWidgets('picture: very many tags scroll (40)', (tester) async {
        _fill(tags: 40, strip: 12);
        final key = GlobalKey();
        await _pump(tester, _subject, dir, key: key);
        await expectLater(find.byKey(key), matchesGoldenFile('goldens/identity_header/scroll40_$tag.png'));
      });

      testWidgets('picture: a user with nothing', (tester) async {
        final key = GlobalKey();
        await _pump(tester, _bare, dir, key: key);
        await expectLater(find.byKey(key), matchesGoldenFile('goldens/identity_header/empty_$tag.png'));
      });
    });
  }
}

// The identity block: the order of the row (flag, age/gender, ID, VIP, levels), the badges wrap then scroll, a missing slot takes no room,
// and the visible rows ask each source once.
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';

const _subject = IdentitySubject(userId: '12', publicId: '222', flagIso: 'EG', age: 31, gender: 1);

Widget _host(Widget child, {double width = 300}) => ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(home: Scaffold(body: Align(alignment: Alignment.topLeft, child: SizedBox(width: width, child: child)))),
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

void _fillFlag() => Places.register(
      'user.flag',
      PlaceEntry(id: 'f', data: {'builder': (BuildContext c, Map<String, Object?> a) => const SizedBox(key: ValueKey('flag'), width: 18, height: 12)}),
    );

void main() {
  setUp(_clear);
  tearDown(_clear);

  testWidgets('flag, then age/gender, then ID, then VIP, then the three levels, then the tail', (tester) async {
    _fillFlag();
    identityMarks.register(IdentityMarkEntry(id: 'levels', order: 10, builder: (c, s, st) => [_dot('l_send'), _dot('l_recv'), _dot('l_charge')]));
    identityMarks.register(IdentityMarkEntry(id: 'vip', order: 0, builder: (c, s, st) => [_dot('vip')]));
    // a special ID asks for order 10 (before the flag) and the tail for 40: the order of the base wins for both
    identityChips.register(IdentityChipEntry(id: 'id', order: 10, builder: (c, s, st) => const IdentityChipContent(child: SizedBox(key: ValueKey('sid'), width: 30, height: 10))));
    identityChips.register(IdentityChipEntry(id: 'tail', order: 40, builder: (c, s, st) => const IdentityChipContent(child: SizedBox(key: ValueKey('tail'), width: 10, height: 10))));
    await tester.pumpWidget(_host(const IdentityRow(subject: _subject, alignment: WrapAlignment.start), width: 2000));
    double x(String k) => tester.getTopLeft(find.byKey(ValueKey(k))).dx;
    final age = tester.getTopLeft(find.byKey(const ValueKey('identity_age_gender'))).dx;
    final xs = [x('flag'), age, x('sid'), x('vip'), x('l_send'), x('l_recv'), x('l_charge'), x('tail')];
    expect(xs, orderedEquals([...xs]..sort()), reason: 'left to right: $xs');
    expect(xs.toSet().length, xs.length);
  });

  group('one line on 360 and 375, Arabic', () {
    Widget mark(String key, double aspect, double h) => IdentityMarkBox(key: ValueKey(key), height: h, aspect: aspect, child: const SizedBox(width: 10, height: 10));

    void fillMarks({double vipAspect = 3, double levelAspect = 2.5}) {
      identityMarks.register(IdentityMarkEntry(id: 'vip', order: 0, builder: (c, s, st) => [mark('vip', vipAspect, st.height)]));
      identityMarks.register(IdentityMarkEntry(id: 'levels', order: 10, builder: (c, s, st) => [for (final k in ['l1', 'l2', 'l3']) mark(k, levelAspect, st.height)]));
    }

    Future<void> pumpAt(WidgetTester tester, double width) async {
      tester.view.devicePixelRatio = 1;
      tester.view.physicalSize = Size(width, 800);
      addTearDown(tester.view.reset);
      await tester.pumpWidget(ScreenUtilInit(
        designSize: const Size(375, 812),
        builder: (_, __) => const MaterialApp(
          home: Directionality(
            textDirection: TextDirection.rtl,
            child: Scaffold(body: Padding(padding: EdgeInsets.symmetric(horizontal: 16), child: IdentityRow(subject: _subject, alignment: WrapAlignment.start, surface: IdentitySurface.photo))),
          ),
        ),
      ));
      await tester.pump();
    }

    for (final width in [360.0, 375.0]) {
      testWidgets('flag, age, ID, VIP and three levels are one line at $width, no overflow, marks not below the minimum', (tester) async {
        _fillFlag();
        fillMarks();
        await pumpAt(tester, width);
        expect(tester.takeException(), isNull);
        final ys = [for (final k in ['flag', 'identity_mark_vip_0', 'identity_mark_levels_0', 'identity_mark_levels_1', 'identity_mark_levels_2']) tester.getCenter(find.byKey(ValueKey(k))).dy];
        final age = tester.getCenter(find.byKey(const ValueKey('identity_age_gender'))).dy;
        for (final y in [...ys, age]) {
          expect((y - age).abs(), lessThan(2), reason: 'all on one line');
        }
        final vipHeight = tester.getSize(find.byKey(const ValueKey('identity_mark_vip_0'))).height;
        expect(vipHeight, greaterThanOrEqualTo(IdentityTokens.markMinHeight.w - 0.01));
        expect(vipHeight, lessThanOrEqualTo(IdentityTokens.markHeight.w + 0.01));
        // the marks stay inside the row: the last one ends before the padded edge of the screen
        // the marks sit between the chips and the left edge of the padded screen: the area never leaves the row
        final area = tester.getRect(find.byKey(const ValueKey('identity_mark_vip_0')));
        expect(area.left, greaterThanOrEqualTo(16 - 0.01));
      });
    }

    testWidgets('marks wider than the minimum allows scroll sideways, still one line', (tester) async {
      _fillFlag();
      fillMarks(vipAspect: 9, levelAspect: 7);
      await pumpAt(tester, 360);
      expect(tester.takeException(), isNull);
      expect(find.byKey(const ValueKey('identity_marks_scroll')), findsOneWidget);
      expect(tester.getSize(find.byKey(const ValueKey('identity_mark_vip_0'))).height, closeTo(IdentityTokens.markMinHeight.w, 0.01));
      final age = tester.getCenter(find.byKey(const ValueKey('identity_age_gender'))).dy;
      expect((tester.getCenter(find.byKey(const ValueKey('identity_mark_vip_0'))).dy - age).abs(), lessThan(2));
    });

    testWidgets('marks only (a comment: no ID, no flag, no age, no tail): the marks are drawn, from the start of the line', (tester) async {
      fillMarks();
      tester.view.devicePixelRatio = 1;
      tester.view.physicalSize = const Size(375, 800);
      addTearDown(tester.view.reset);
      await tester.pumpWidget(ScreenUtilInit(
        designSize: const Size(375, 812),
        builder: (_, __) => const MaterialApp(
          home: Directionality(
            textDirection: TextDirection.ltr,
            child: Scaffold(
              body: Padding(
                padding: EdgeInsets.only(left: 16),
                child: Align(
                  alignment: Alignment.topLeft,
                  child: IdentityRow(subject: IdentitySubject(userId: null, publicId: '', flagHidden: true), showId: false, showTail: false, alignment: WrapAlignment.start),
                ),
              ),
            ),
          ),
        ),
      ));
      expect(tester.takeException(), isNull);
      expect(find.byKey(const ValueKey('identity_mark_vip_0')), findsOneWidget);
      expect(find.byKey(const ValueKey('identity_mark_levels_2')), findsOneWidget);
      expect(tester.getTopLeft(find.byKey(const ValueKey('identity_mark_vip_0'))).dx, closeTo(16, 0.01), reason: 'no empty gap in front');
    });

    testWidgets('plenty of room: the marks keep their full height and nothing scrolls', (tester) async {
      _fillFlag();
      fillMarks(vipAspect: 1, levelAspect: 1);
      await pumpAt(tester, 375);
      expect(find.byKey(const ValueKey('identity_marks_scroll')), findsNothing);
      expect(tester.getSize(find.byKey(const ValueKey('identity_mark_vip_0'))).height, closeTo(IdentityTokens.markHeight.w, 0.01));
    });
  });

  testWidgets('showId false leaves the ID out (the small sheet draws it on its own line)', (tester) async {
    _fillFlag();
    await tester.pumpWidget(_host(const IdentityRow(subject: _subject, showId: false)));
    expect(find.byKey(const ValueKey('identity_id')), findsNothing);
    expect(find.byKey(const ValueKey('identity_age_gender')), findsOneWidget);
  });

  testWidgets('no mark, no badge, no medal: the block is only the row, no empty gap', (tester) async {
    _fillFlag();
    await tester.pumpWidget(_host(const IdentityBlock(subject: _subject)));
    final row = tester.getSize(find.byKey(const ValueKey('identity_block_chips')));
    expect(tester.getSize(find.byType(IdentityBlock)).height, row.height);
    expect(tester.getSize(find.byKey(const ValueKey('identity_block_marks'))).height, 0, reason: 'no levels, no empty second row');
  });

  testWidgets('a mark that throws is skipped, the rest of the row stays', (tester) async {
    _fillFlag();
    identityMarks.register(IdentityMarkEntry(id: 'bad', order: 0, builder: (c, s, st) => throw StateError('x')));
    identityMarks.register(IdentityMarkEntry(id: 'ok', order: 1, builder: (c, s, st) => [_dot('ok')]));
    await tester.pumpWidget(_host(const IdentityRow(subject: _subject)));
    expect(tester.takeException(), isNotNull);
    expect(find.byKey(const ValueKey('ok')), findsOneWidget);
  });

  testWidgets('IdentityMarkBox keeps the picture ratio (no stretch)', (tester) async {
    await tester.pumpWidget(_host(const Row(children: [IdentityMarkBox(height: 20, aspect: 2.5, child: SizedBox(width: 50, height: 20))])));
    final s = tester.getSize(find.byType(IdentityMarkBox));
    expect(s.width / s.height, closeTo(2.5, 0.001));
  });

  group('badges', () {
    List<Widget> many(int n) => [for (var i = 0; i < n; i++) _dot('b$i')];

    testWidgets('fits in two lines: a plain wrap, no scroll', (tester) async {
      identityTags.register(IdentityTagEntry(id: 'b', order: 0, builder: (c, s) => many(6)));
      await tester.pumpWidget(_host(const IdentityTags(subject: _subject)));
      expect(find.byKey(const ValueKey('identity_tags_scroll')), findsNothing);
      expect(find.byKey(const ValueKey('b5')), findsOneWidget);
    });

    testWidgets('more than two lines: height stays two lines and it scrolls to the last badge', (tester) async {
      identityTags.register(IdentityTagEntry(id: 'b', order: 0, builder: (c, s) => many(40)));
      await tester.pumpWidget(_host(const IdentityTags(subject: _subject)));
      final scroll = find.byKey(const ValueKey('identity_tags_scroll'));
      expect(scroll, findsOneWidget);
      expect(tester.getSize(find.byType(IdentityTags)).height, closeTo(2 * IdentityTokens.tagItem.w + IdentityTokens.tagGap.w, 0.01));
      await tester.dragUntilVisible(find.byKey(const ValueKey('b39')), scroll, const Offset(0, -40));
      expect(find.byKey(const ValueKey('b39')), findsOneWidget);
    });

    testWidgets('nobody fills it: no room', (tester) async {
      await tester.pumpWidget(_host(const IdentityTags(subject: _subject, topGap: 10)));
      expect(tester.getSize(find.byType(IdentityTags)).height, 0);
    });
  });

  group('directory', () {
    testWidgets('rows shown together ask each source once (one batch), and a row gets its own answer', (tester) async {
      final calls = <List<String>>[];
      identityDataSources.register(IdentityDataSource(
        id: 'badges',
        order: 0,
        load: (ids) async {
          calls.add(ids);
          return {for (final i in ids) i: <String, Object?>{'n': int.parse(i)}};
        },
      ));
      identityMarks.register(IdentityMarkEntry(
        id: 'm',
        order: 0,
        builder: (c, s, st) => s.loaded['badges'] == null ? null : [Text('n${s.loaded['badges']!['n']}', textDirection: TextDirection.ltr)],
      ));
      await tester.pumpWidget(_host(Column(children: [
        for (final id in ['1', '2', '3', '1']) IdentityRow(subject: IdentitySubject(userId: id, publicId: '9')),
      ])));
      await tester.pump(const Duration(milliseconds: 100));
      await tester.pump();
      expect(calls.length, 1);
      expect(calls.single.toSet(), {'1', '2', '3'});
      expect(find.text('n1'), findsNWidgets(2));
      expect(find.text('n3'), findsOneWidget);
    });

    testWidgets('IdentityBlock: the badges and the medals (not only the row) get what the batch brought', (tester) async {
      var calls = 0;
      identityDataSources.register(IdentityDataSource(
        id: 'src',
        order: 0,
        load: (ids) async {
          calls++;
          return {for (final i in ids) i: <String, Object?>{'ok': true}};
        },
      ));
      identityTags.register(IdentityTagEntry(id: 'b', order: 0, builder: (c, s) => s.loaded['src'] == null ? null : [_dot('badge_drawn')]));
      identityStrip.register(IdentityStripEntry(id: 'm', order: 0, builder: (c, s) => s.loaded['src'] == null ? null : [_dot('medal_drawn')]));
      identityMarks.register(IdentityMarkEntry(id: 'v', order: 0, builder: (c, s, st) => s.loaded['src'] == null ? null : [_dot('mark_drawn')]));
      await tester.pumpWidget(_host(const IdentityBlock(subject: IdentitySubject(userId: '7', publicId: '1'))));
      expect(find.byKey(const ValueKey('badge_drawn')), findsNothing);
      await tester.pump(const Duration(milliseconds: 100));
      await tester.pump();
      expect(find.byKey(const ValueKey('badge_drawn')), findsOneWidget);
      expect(find.byKey(const ValueKey('medal_drawn')), findsOneWidget);
      expect(find.byKey(const ValueKey('mark_drawn')), findsOneWidget);
      expect(calls, 1);
    });

    testWidgets('more than 50 users split into calls of 50', (tester) async {
      final sizes = <int>[];
      identityDataSources.register(IdentityDataSource(
        id: 's',
        order: 0,
        load: (ids) async {
          sizes.add(ids.length);
          return {};
        },
      ));
      await tester.pumpWidget(_host(SingleChildScrollView(child: Column(children: [for (var i = 0; i < 120; i++) IdentityRow(subject: IdentitySubject(userId: '$i', publicId: '1'))]))));
      await tester.pump(const Duration(milliseconds: 100));
      await tester.pump();
      expect(sizes.length, 3);
      expect(sizes.reduce((a, b) => a > b ? a : b), 50);
    });

    testWidgets('a source that throws does not take the row down', (tester) async {
      identityDataSources.register(IdentityDataSource(id: 'x', order: 0, load: (ids) async => throw StateError('boom')));
      await tester.pumpWidget(_host(const IdentityRow(subject: IdentitySubject(userId: '5', publicId: '7'))));
      await tester.pump(const Duration(milliseconds: 100));
      await tester.pump();
      expect(tester.takeException(), isA<StateError>());
      expect(find.byType(IdentityRow), findsOneWidget);
      // the retry timer ends with the row: nothing is left pending
      await tester.pumpWidget(_host(const SizedBox.shrink()));
      await tester.pump(const Duration(seconds: 16));
      IdentityDirectory.instance.reset();
    });
  });
}

// The directory: a failed read is tried again, an answer is kept 5 minutes (a clock the test moves), reset asks again for what is shown,
// the table is capped, a remount does not ask, the block has one listener, and the marks are built once per build.
import 'dart:async';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';

Widget _host(Widget child, {double width = 300}) => ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(home: Scaffold(body: Align(alignment: Alignment.topLeft, child: SizedBox(width: width, child: child)))),
    );

late DateTime _clock;

void _clear() {
  identityChips.clear();
  identityMarks.clear();
  identityTags.clear();
  identityStrip.clear();
  identityDataSources.clear();
  IdentityDirectory.instance.reset();
  IdentityDirectory.window = const Duration(milliseconds: 40);
  IdentityDirectory.ttl = const Duration(minutes: 5);
  IdentityDirectory.failureBackoff = const Duration(seconds: 15);
  IdentityDirectory.lateReadCap = const Duration(minutes: 1);
  IdentityDirectory.cap = 500;
  IdentityDirectory.now = DateTime.now;
  Places.clear();
}

Future<void> _settle(WidgetTester tester, [int ms = 100]) async {
  await tester.pump(Duration(milliseconds: ms));
  await tester.pump();
}

IdentityMarkEntry _markFromSource() => IdentityMarkEntry(
      id: 'm',
      order: 0,
      builder: (c, s, st) => s.loaded['src'] == null ? null : [Text('ok${s.loaded['src']!['n']}', textDirection: TextDirection.ltr)],
    );

void main() {
  setUp(() {
    _clear();
    _clock = DateTime(2026, 11, 16, 12);
    IdentityDirectory.now = () => _clock;
  });
  tearDown(_clear);

  testWidgets('a source that fails once is asked again after the backoff, and the row is drawn', (tester) async {
    IdentityDirectory.failureBackoff = const Duration(milliseconds: 200);
    var calls = 0;
    identityDataSources.register(IdentityDataSource(
      id: 'src',
      order: 0,
      load: (ids) async {
        calls++;
        if (calls == 1) throw StateError('network');
        return {for (final i in ids) i: <String, Object?>{'n': 1}};
      },
    ));
    identityMarks.register(_markFromSource());
    await tester.pumpWidget(_host(const IdentityRow(subject: IdentitySubject(userId: '5', publicId: '1'))));
    await _settle(tester);
    expect(tester.takeException(), isNotNull);
    expect(find.text('ok1'), findsNothing);
    // a rebuild during the backoff does not hammer the source
    await tester.pumpWidget(_host(const IdentityRow(subject: IdentitySubject(userId: '5', publicId: '1'))));
    await _settle(tester);
    expect(calls, 1);
    await tester.pump(const Duration(milliseconds: 250));
    await _settle(tester);
    expect(calls, 2);
    expect(find.text('ok1'), findsOneWidget);
  });

  testWidgets('one source that fails does not take the row down: the others are drawn, the failure is reported, and it is asked again', (tester) async {
    IdentityDirectory.failureBackoff = const Duration(milliseconds: 200);
    var badCalls = 0;
    identityDataSources.register(IdentityDataSource(
      id: 'src',
      order: 0,
      load: (ids) async => {for (final i in ids) i: <String, Object?>{'n': 1}},
    ));
    identityDataSources.register(IdentityDataSource(
      id: 'bad',
      order: 1,
      load: (ids) async {
        badCalls++;
        if (badCalls == 1) throw StateError('GetIt: Object/factory with type BadgesRemote is not registered inside GetIt.');
        return {for (final i in ids) i: <String, Object?>{'n': 7}};
      },
    ));
    identityMarks.register(_markFromSource());
    identityMarks.register(IdentityMarkEntry(
      id: 'b',
      order: 1,
      builder: (c, s, st) => s.loaded['bad'] == null ? null : [Text('bad${s.loaded['bad']!['n']}', textDirection: TextDirection.ltr)],
    ));
    await tester.pumpWidget(_host(const IdentityRow(subject: IdentitySubject(userId: '5', publicId: '1'))));
    await _settle(tester);
    expect(tester.takeException(), isNotNull, reason: 'a fault of the app is still reported');
    expect(find.text('ok1'), findsOneWidget, reason: 'the source that answered is drawn');
    expect(find.text('bad7'), findsNothing);
    await tester.pump(const Duration(milliseconds: 250));
    await _settle(tester);
    expect(badCalls, 2);
    expect(find.text('ok1'), findsOneWidget);
    expect(find.text('bad7'), findsOneWidget);
  });

  testWidgets('a source that fails on a later read keeps what it had, and the others take their new answer', (tester) async {
    IdentityDirectory.failureBackoff = const Duration(seconds: 30);
    var srcCalls = 0;
    var badCalls = 0;
    identityDataSources.register(IdentityDataSource(
      id: 'src',
      order: 0,
      load: (ids) async {
        srcCalls++;
        return {for (final i in ids) i: <String, Object?>{'n': srcCalls}};
      },
    ));
    identityDataSources.register(IdentityDataSource(
      id: 'bad',
      order: 1,
      load: (ids) async {
        badCalls++;
        if (badCalls == 2) throw StateError('server');
        return {for (final i in ids) i: <String, Object?>{'n': badCalls}};
      },
    ));
    identityMarks.register(_markFromSource());
    identityMarks.register(IdentityMarkEntry(
      id: 'b',
      order: 1,
      builder: (c, s, st) => s.loaded['bad'] == null ? null : [Text('bad${s.loaded['bad']!['n']}', textDirection: TextDirection.ltr)],
    ));
    const row = IdentityRow(subject: IdentitySubject(userId: '5', publicId: '1'));
    await tester.pumpWidget(_host(row));
    await _settle(tester);
    expect(find.text('ok1'), findsOneWidget);
    expect(find.text('bad1'), findsOneWidget);

    await tester.pumpWidget(_host(const SizedBox.shrink()));
    _clock = _clock.add(const Duration(minutes: 6));
    await tester.pumpWidget(_host(row));
    await _settle(tester);
    tester.takeException();
    expect(find.text('ok2'), findsOneWidget, reason: 'the source that answered gives its new answer');
    expect(find.text('bad1'), findsOneWidget, reason: 'the failed source keeps what was drawn');
    await tester.pumpWidget(_host(const SizedBox.shrink()));
    await tester.pump(const Duration(seconds: 31));
  });

  testWidgets('a read that failed on the network is not reported, and it is asked again', (tester) async {
    IdentityDirectory.failureBackoff = const Duration(milliseconds: 200);
    var calls = 0;
    identityDataSources.register(IdentityDataSource(
      id: 'src',
      order: 0,
      load: (ids) async {
        calls++;
        if (calls == 1) {
          throw DioException(requestOptions: RequestOptions(path: '/badges/shown'), type: DioExceptionType.connectionError);
        }
        return {for (final i in ids) i: <String, Object?>{'n': 1}};
      },
    ));
    identityMarks.register(_markFromSource());
    await tester.pumpWidget(_host(const IdentityRow(subject: IdentitySubject(userId: '5', publicId: '1'))));
    await _settle(tester);
    expect(tester.takeException(), isNull);
    await tester.pump(const Duration(milliseconds: 250));
    await _settle(tester);
    expect(calls, 2);
    expect(find.text('ok1'), findsOneWidget);
  });

  testWidgets('an answer is kept for the ttl: a remount within it does not ask, after it does (the old one stays drawn until the new lands)', (tester) async {
    var calls = 0;
    identityDataSources.register(IdentityDataSource(
      id: 'src',
      order: 0,
      load: (ids) async {
        calls++;
        return {for (final i in ids) i: <String, Object?>{'n': calls}};
      },
    ));
    identityMarks.register(_markFromSource());
    const row = IdentityRow(subject: IdentitySubject(userId: '5', publicId: '1'));
    await tester.pumpWidget(_host(row));
    await _settle(tester);
    expect(calls, 1);
    expect(find.text('ok1'), findsOneWidget);

    await tester.pumpWidget(_host(const SizedBox.shrink()));
    _clock = _clock.add(const Duration(minutes: 4));
    await tester.pumpWidget(_host(row));
    await _settle(tester);
    expect(calls, 1, reason: 'remount inside the ttl does not ask');
    expect(find.text('ok1'), findsOneWidget);

    await tester.pumpWidget(_host(const SizedBox.shrink()));
    _clock = _clock.add(const Duration(minutes: 2));
    await tester.pumpWidget(_host(row));
    expect(find.text('ok1'), findsOneWidget, reason: 'the old answer is drawn while the new one is read');
    await _settle(tester);
    expect(calls, 2);
    expect(find.text('ok2'), findsOneWidget);
  });

  testWidgets('reset (sign-out, account switch): the shown rows are emptied and asked again', (tester) async {
    var calls = 0;
    final answers = <int, String>{1: 'old-account', 2: 'new-account'};
    identityDataSources.register(IdentityDataSource(
      id: 'src',
      order: 0,
      load: (ids) async {
        final n = ++calls;
        return {for (final i in ids) i: <String, Object?>{'n': answers[n] ?? 'x'}};
      },
    ));
    identityMarks.register(_markFromSource());
    await tester.pumpWidget(_host(const IdentityRow(subject: IdentitySubject(userId: '5', publicId: '1'))));
    await _settle(tester);
    expect(find.text('okold-account'), findsOneWidget);

    IdentityDirectory.instance.reset();
    await tester.pump();
    expect(find.text('okold-account'), findsNothing, reason: 'nothing of the old account stays drawn');
    await _settle(tester);
    expect(calls, 2, reason: 'the visible row asks again');
    expect(find.text('oknew-account'), findsOneWidget);
  });

  testWidgets('an answer still in the air when reset runs is not used, and users no row shows are forgotten', (tester) async {
    var calls = 0;
    identityDataSources.register(IdentityDataSource(
      id: 'src',
      order: 0,
      load: (ids) async {
        final n = ++calls;
        if (n == 1) {
          await Future<void>.delayed(const Duration(milliseconds: 500));
          return {for (final i in ids) i: <String, Object?>{'n': 'stale'}};
        }
        return {for (final i in ids) i: <String, Object?>{'n': 'fresh'}};
      },
    ));
    identityMarks.register(_markFromSource());
    await tester.pumpWidget(_host(const IdentityRow(subject: IdentitySubject(userId: '5', publicId: '1'))));
    await tester.pump(const Duration(milliseconds: 100)); // the first read is in the air
    IdentityDirectory.instance.reset();
    await _settle(tester, 100);
    await tester.pump(const Duration(milliseconds: 600));
    await tester.pump();
    expect(find.text('okstale'), findsNothing);
    expect(find.text('okfresh'), findsOneWidget);

    await tester.pumpWidget(_host(const SizedBox.shrink()));
    IdentityDirectory.instance.reset();
    expect(IdentityDirectory.instance.size, 0);
  });

  test('the table is capped: the least recently asked go first, one a row listens to stays', () {
    IdentityDirectory.cap = 3;
    final keep = IdentityDirectory.instance.watch('keep');
    void listener() {}
    keep.addListener(listener);
    for (var i = 0; i < 8; i++) {
      IdentityDirectory.instance.watch('u$i');
    }
    // the cap, plus the one that cannot go
    expect(IdentityDirectory.instance.size, lessThanOrEqualTo(4));
    expect(identical(IdentityDirectory.instance.watch('keep'), keep), isTrue);
    keep.removeListener(listener);
  });

  testWidgets('a remount of the same user does not ask again', (tester) async {
    var calls = 0;
    identityDataSources.register(IdentityDataSource(
      id: 'src',
      order: 0,
      load: (ids) async {
        calls++;
        return {for (final i in ids) i: <String, Object?>{'n': 1}};
      },
    ));
    identityMarks.register(_markFromSource());
    const block = IdentityBlock(subject: IdentitySubject(userId: '9', publicId: '1'));
    await tester.pumpWidget(_host(block));
    await _settle(tester);
    await tester.pumpWidget(_host(const SizedBox.shrink()));
    await tester.pumpWidget(_host(block));
    await _settle(tester);
    expect(calls, 1);
    expect(find.text('ok1'), findsOneWidget);
  });

  testWidgets('one listener: the row builds once per change of the answer (not twice)', (tester) async {
    identityDataSources.register(IdentityDataSource(id: 'src', order: 0, load: (ids) async => {for (final i in ids) i: <String, Object?>{'n': 1}}));
    var builds = 0;
    identityChips.register(IdentityChipEntry(
      id: 'tail',
      order: 0,
      builder: (c, s, st) {
        builds++;
        return const IdentityChipContent(label: 'x');
      },
    ));
    await tester.pumpWidget(_host(const IdentityBlock(subject: IdentitySubject(userId: '9', publicId: '1'))));
    expect(builds, 1);
    await _settle(tester);
    expect(builds, 2, reason: 'one rebuild for the one answer');
  });

  testWidgets('one listener: the block listens once for the row, the tags and the strip', (tester) async {
    identityDataSources.register(IdentityDataSource(id: 'src', order: 0, load: (ids) async => {for (final i in ids) i: <String, Object?>{'n': 1}}));
    await tester.pumpWidget(_host(const IdentityBlock(subject: IdentitySubject(userId: '9', publicId: '1'))));
    expect(IdentityDirectory.instance.listenerCount('9'), 1);
    await _settle(tester);
    expect(IdentityDirectory.instance.listenerCount('9'), 1);
    await tester.pumpWidget(_host(const IdentityRow(subject: IdentitySubject(userId: '9', publicId: '1'))));
    expect(IdentityDirectory.instance.listenerCount('9'), 1, reason: 'a row on its own listens for itself');
  });

  testWidgets('IdentityTags and IdentityStrip placed alone (no block) are drawn after the batch, each listening once', (tester) async {
    var calls = 0;
    identityDataSources.register(IdentityDataSource(
      id: 'src',
      order: 0,
      load: (ids) async {
        calls++;
        return {for (final i in ids) i: <String, Object?>{'n': 1}};
      },
    ));
    identityTags.register(IdentityTagEntry(id: 't', order: 0, builder: (c, s) => s.loaded['src'] == null ? null : [const SizedBox(key: ValueKey('tag_drawn'), width: 10, height: 10)]));
    identityStrip.register(IdentityStripEntry(id: 's', order: 0, builder: (c, s) => s.loaded['src'] == null ? null : [const SizedBox(key: ValueKey('strip_drawn'), width: 10, height: 10)]));
    const subject = IdentitySubject(userId: '4', publicId: '1');
    await tester.pumpWidget(_host(const Column(children: [IdentityTags(subject: subject), IdentityStrip(subject: subject)])));
    expect(find.byKey(const ValueKey('tag_drawn')), findsNothing);
    await _settle(tester);
    expect(find.byKey(const ValueKey('tag_drawn')), findsOneWidget);
    expect(find.byKey(const ValueKey('strip_drawn')), findsOneWidget);
    expect(calls, 1, reason: 'two parts of one user are one read');
    expect(IdentityDirectory.instance.listenerCount('4'), 2, reason: 'each part on its own listens for itself');
  });

  testWidgets('the marks are built once per build, also when they have to shrink', (tester) async {
    var calls = 0;
    identityMarks.register(IdentityMarkEntry(
      id: 'wide',
      order: 0,
      builder: (c, s, st) {
        calls++;
        return [for (var i = 0; i < 4; i++) IdentityMarkBox(height: st.height, aspect: 3, child: const SizedBox(width: 10, height: 10))];
      },
    ));
    tester.view.devicePixelRatio = 1;
    tester.view.physicalSize = const Size(360, 800);
    addTearDown(tester.view.reset);
    await tester.pumpWidget(_host(const IdentityRow(subject: IdentitySubject(publicId: '123')), width: 328));
    await tester.pump();
    expect(calls, 1);
  });

  group('reserveWhileLoading: the block keeps one strip line until the first read is answered', () {
    const subject = IdentitySubject(userId: '8', publicId: '1');
    late Completer<Map<String, Map<String, Object?>>> gate;

    Widget block(bool reserve) => _host(IdentityBlock(subject: subject, reserveWhileLoading: reserve));

    void fill({Future<Map<String, Map<String, Object?>>> Function(List<String>)? load}) {
      identityChips.register(IdentityChipEntry(id: 'c', order: 0, builder: (c, s, st) => const IdentityChipContent(label: 'x')));
      identityDataSources.register(IdentityDataSource(id: 'src', order: 0, load: load ?? (ids) => gate.future));
    }

    // the design size itself, so a design pixel is a pixel and the numbers below are the tokens
    Future<void> view(WidgetTester tester) async {
      tester.view.devicePixelRatio = 1;
      tester.view.physicalSize = const Size(375, 812);
      addTearDown(tester.view.reset);
    }

    double heightOf(WidgetTester tester) => tester.getSize(find.byType(IdentityBlock)).height;
    const content = IdentityTokens.runGap + IdentityTokens.stripItem;

    Future<void> unmount(WidgetTester tester) async {
      await tester.pumpWidget(_host(const SizedBox()));
      await tester.pump(const Duration(seconds: 1));
    }

    testWidgets('while the first read is on its way the block is one strip taller, and not without the flag', (tester) async {
      await view(tester);
      gate = Completer();
      fill();
      await tester.pumpWidget(block(false));
      final plain = heightOf(tester);
      await tester.pumpWidget(block(true));
      expect(IdentityDirectory.instance.waiting('8'), isTrue);
      expect(heightOf(tester), closeTo(plain + content, 0.01));
      gate.complete({'8': <String, Object?>{'n': 1}});
      await _settle(tester);
    });

    testWidgets('the answer gives the reserve back: the block is as tall as what it got', (tester) async {
      await view(tester);
      gate = Completer();
      fill();
      await tester.pumpWidget(block(false));
      final plain = heightOf(tester);
      await tester.pumpWidget(block(true));
      gate.complete({'8': <String, Object?>{'n': 1}});
      await _settle(tester);
      expect(IdentityDirectory.instance.waiting('8'), isFalse);
      expect(heightOf(tester), closeTo(plain, 0.01), reason: 'nothing filled the strip, so no space stays');
    });

    testWidgets('the answer fills the strip inside the reserve: the block does not grow past it', (tester) async {
      await view(tester);
      gate = Completer();
      fill();
      identityStrip.register(IdentityStripEntry(
        id: 's',
        order: 0,
        builder: (c, s) => s.loaded['src'] == null ? null : [const SizedBox(width: 10, height: IdentityTokens.stripItem)],
      ));
      await tester.pumpWidget(block(false));
      final plain = heightOf(tester);
      await tester.pumpWidget(block(true));
      final waiting = heightOf(tester);
      gate.complete({'8': <String, Object?>{'n': 1}});
      await _settle(tester);
      expect(heightOf(tester), closeTo(plain + content, 0.01));
      expect(heightOf(tester), lessThanOrEqualTo(waiting), reason: 'the strip lands inside the room that was kept');
    });

    for (final dir in [TextDirection.ltr, TextDirection.rtl]) {
      testWidgets('on 360 wide (${dir.name}) the block is exactly as tall loading as after it loads with one line of strip marks', (tester) async {
        tester.view.devicePixelRatio = 1;
        tester.view.physicalSize = const Size(360, 800);
        addTearDown(tester.view.reset);
        gate = Completer();
        fill();
        identityStrip.register(IdentityStripEntry(id: 's', order: 0, builder: (c, s) => s.loaded['src'] == null ? null : [const SizedBox(width: 10, height: 10)]));
        await tester.pumpWidget(_host(Directionality(textDirection: dir, child: const IdentityBlock(subject: subject, reserveWhileLoading: true)), width: 360));
        expect(IdentityDirectory.instance.waiting('8'), isTrue);
        final waiting = heightOf(tester);
        gate.complete({'8': <String, Object?>{'n': 1}});
        await _settle(tester);
        expect(IdentityDirectory.instance.waiting('8'), isFalse);
        expect(heightOf(tester), closeTo(waiting, 0.01), reason: 'no jump when the strip appears');
      });
    }

    testWidgets('a failed read gives the reserve back at once (rows are told), and a wait that is over does not come back unasked', (tester) async {
      await view(tester);
      IdentityDirectory.failureBackoff = const Duration(milliseconds: 200);
      fill(load: (ids) async => throw StateError('network'));
      await tester.pumpWidget(block(false));
      final plain = heightOf(tester);
      await tester.pumpWidget(block(true));
      expect(heightOf(tester), closeTo(plain + content, 0.01));
      await _settle(tester);
      expect(tester.takeException(), isNotNull);
      expect(IdentityDirectory.instance.waiting('8'), isFalse);
      expect(heightOf(tester), closeTo(plain, 0.01), reason: 'the failure notifies, so the block rebuilds without the reserve');
      await unmount(tester);
    });

    testWidgets('after the failure the user is waiting again when the retry is on its way, and leaves the reserve when it answers', (tester) async {
      await view(tester);
      IdentityDirectory.failureBackoff = const Duration(milliseconds: 200);
      var calls = 0;
      fill(load: (ids) async {
        calls++;
        if (calls == 1) throw StateError('network');
        return {for (final i in ids) i: <String, Object?>{'n': 1}};
      });
      await tester.pumpWidget(block(true));
      await _settle(tester);
      tester.takeException();
      expect(IdentityDirectory.instance.waiting('8'), isFalse);
      await tester.pump(const Duration(milliseconds: 150));
      expect(IdentityDirectory.instance.waiting('8'), isTrue);
      await _settle(tester);
      expect(calls, 2);
      expect(IdentityDirectory.instance.waiting('8'), isFalse);
      await unmount(tester);
    });

    testWidgets('a source that never answers fails after the timeout: the reserve is given back, nothing is reported, and the retry waits for the read still in the air (at most lateReadCap)', (tester) async {
      await view(tester);
      IdentityDirectory.failureBackoff = const Duration(milliseconds: 200);
      IdentityDirectory.lateReadCap = const Duration(seconds: 2);
      var calls = 0;
      fill(load: (ids) {
        calls++;
        return Completer<Map<String, Map<String, Object?>>>().future;
      });
      await tester.pumpWidget(block(false));
      final plain = heightOf(tester);
      await tester.pumpWidget(block(true));
      await _settle(tester);
      await tester.pump(const Duration(seconds: 9));
      expect(IdentityDirectory.instance.waiting('8'), isTrue, reason: 'still inside the time it is given');
      expect(heightOf(tester), closeTo(plain + content, 0.01));
      await tester.pump(const Duration(milliseconds: 1020));
      expect(tester.takeException(), isNull, reason: 'a slow network is not a crash of the app');
      expect(IdentityDirectory.instance.waiting('8'), isFalse);
      expect(heightOf(tester), closeTo(plain, 0.01));
      await tester.pump(const Duration(milliseconds: 250));
      expect(calls, 1, reason: 'the first read is still in the air: no second one beside it');
      await tester.pump(const Duration(seconds: 2));
      await tester.pump();
      expect(calls, 2, reason: 'asked again once the wait for the late read is over');
      await unmount(tester);
      // the second read runs out of time too; its retry waits lateReadCap for it
      await tester.pump(const Duration(seconds: 13));
      expect(tester.takeException(), isNull);
      IdentityDirectory.instance.reset();
    });

    testWidgets('a read that ends after the timeout: the retry goes out after it ends, never while it is in the air', (tester) async {
      await view(tester);
      IdentityDirectory.failureBackoff = const Duration(milliseconds: 200);
      final late = Completer<Map<String, Map<String, Object?>>>();
      var calls = 0;
      fill(load: (ids) {
        calls++;
        if (calls == 1) return late.future;
        return Future.value({for (final i in ids) i: <String, Object?>{'n': 2}});
      });
      identityStrip.register(IdentityStripEntry(id: 's', order: 0, builder: (c, s) => s.loaded['src'] == null ? null : [Text('n${s.loaded['src']!['n']}', textDirection: TextDirection.ltr)]));
      await tester.pumpWidget(block(true));
      await _settle(tester);
      await tester.pump(const Duration(seconds: 10));
      await tester.pump(const Duration(seconds: 3));
      expect(calls, 1, reason: 'the backoff is over, but the first read has not ended');
      late.complete({'8': <String, Object?>{'n': 1}});
      await _settle(tester);
      expect(calls, 2);
      expect(find.text('n2'), findsOneWidget);
      expect(tester.takeException(), isNull);
      await unmount(tester);
    });

    testWidgets('a user nobody asked about is not waiting, and the block leaves no listener behind', (tester) async {
      expect(IdentityDirectory.instance.waiting('nobody'), isFalse);
      await view(tester);
      gate = Completer();
      fill();
      await tester.pumpWidget(block(true));
      expect(IdentityDirectory.instance.listenerCount('8'), 1);
      await tester.pumpWidget(_host(const SizedBox()));
      expect(IdentityDirectory.instance.listenerCount('8'), 0);
      gate.complete({});
      await _settle(tester);
    });
  });
}

// A tapped push names one notice by its id. A notice that repeats keeps its id (the server updates the person's row: dated now, unread
// again), so the copy the list drew before it repeated is not the notice the push is about. The detail asks the source for the line
// of that id: it must be the notice as the server has it now, and opening it must mark that copy read.

import 'dart:async';

import 'package:dartz/dartz.dart';
import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/base_repository.dart';
import 'package:general/src/core/base/base_response.dart';
import 'package:general/src/core/network/network_exceptions.dart';
import 'package:general/src/features/layout/notifications/bloc/system_chat_bloc.dart';
import 'package:general/src/features/layout/notifications/get_system_chat_uc.dart';
import 'package:general/src/features/layout/notifications/notification_detail_screen.dart';
import 'package:general/src/features/layout/notifications/notifications_data.dart';
import 'package:general/src/features/layout/notifications/system_chat_model.dart';
import 'package:general/src/features/layout/notifications/system_messages_source.dart';
import 'package:general/src/features/layout/notifications/system_messages_source_impl.dart';
import 'package:general/src/features/layout/notifications/system_official_param.dart';
import 'package:intl/date_symbol_data_local.dart';


class _Row {
  _Row(this.title, this.at, this.read);
  String title;
  String at;
  bool read;
}

/// `GET community/notifications`: the newest date first, then the newest id, a page at a time, and per row whether this person read it.
class _Server extends NotificationsRepository {
  final rows = <int, _Row>{};
  final opened = <int>[];
  int pageSize = 10;
  int fetches = 0;
  bool offline = false;

  /// The answer to the next request leaves only after [release] (a slow connection); the page itself is cut when the request arrives.
  Completer<void>? _next;
  Completer<void>? _held;
  void holdNext() => _held = _next = Completer<void>();
  void release() => _held!.complete();

  void put(int id, String title, String at, {bool read = false}) => rows[id] = _Row(title, at, read);

  /// The same notice said again now: its new text, dated now, unread again.
  void repeat(int id, String at, {String? title}) {
    final row = rows[id]!;
    row
      ..at = at
      ..read = false;
    if (title != null) row.title = title;
  }

  @override
  ResultFuture<BaseResponse<List<SystemAndOfficialMessagesModel>>> getSystemMessage(SystemOfficialParam params) async {
    fetches++;
    final gate = _next;
    _next = null;
    final newestFirst = rows.entries.toList()
      ..sort((a, b) {
        final byDate = b.value.at.compareTo(a.value.at);
        return byDate != 0 ? byDate : b.key.compareTo(a.key);
      });
    final data = [
      for (final e in newestFirst.skip((params.page - 1) * pageSize).take(pageSize))
        SystemAndOfficialMessagesModel.fromJson({
          'id': e.key,
          'title': e.value.title,
          'content': 'body of ${e.value.title}',
          'is_read': e.value.read,
          'created_at': e.value.at,
        })
    ];
    if (gate != null) await gate.future;
    if (offline) return const Left(NetworkExceptions());
    return Right(BaseResponse(success: true, message: '', data: data));
  }

  @override
  ResultFuture<void> open(int id) async {
    opened.add(id);
    rows[id]?.read = true;
    return const Right(null);
  }

  @override
  ResultFuture<void> markAllRead() async => const Right(null);
}

void main() {
  late _Server server;
  late InboxSystemMessages source;

  setUpAll(() async {
    await initializeDateFormatting('en');
  });

  InboxSystemMessages sourceWith({Duration gap = Duration.zero}) => InboxSystemMessages(
        () => GetSystemChatBloc(getSystemChatUC: GetSystemChatUC(server)),
        () => server,
        minGap: gap,
      );

  setUp(() {
    server = _Server();
    source = sourceWith();
    SystemMessagesSources.provide(source);
  });
  tearDown(SystemMessagesSources.clear);

  Future<void> load() async {
    source.load(showLoading: false);
    await pumpEventQueue();
  }

  List<int> ids() => [for (final l in source.snapshot.value.lines) l.id];
  SystemMessageLine row(int id) => source.snapshot.value.lines.singleWhere((l) => l.id == id);
  int unread() => source.snapshot.value.unread;

  void drawnBeforeTheRepeat() {
    server
      ..put(5, 'Sara visited you', '2026-11-04 09:00:00', read: true)
      ..put(6, 'Gift', '2026-11-04 09:30:00', read: true);
  }

  group('the line of a notice a push names', () {
    test('is the notice as the server has it now, not the copy the list drew before it repeated', () async {
      drawnBeforeTheRepeat();
      await load();
      final before = row(5);
      expect(before.title, 'Sara visited you');
      expect(before.isRead, isTrue);

      server.repeat(5, '2026-11-04 11:00:00', title: 'Sara visited you again');
      final line = await source.lineOf(5);

      expect(line, isNotNull);
      expect(line!.title, 'Sara visited you again');
      expect(line.content, 'body of Sara visited you again');
      expect(line.isRead, isFalse, reason: 'the server says it is unread again');
      expect(line.createdAt!.isAfter(before.createdAt!), isTrue, reason: 'the new date, not the old one');
      expect(line.created, isNot(before.created));
      expect(line, row(5), reason: 'the line and the list say the same thing');
      expect(ids().first, 5, reason: 'dated last, so on top');
    });

    test('is asked again even when the list was fetched a moment ago', () async {
      drawnBeforeTheRepeat();
      await load();
      expect(server.fetches, 1);

      server.repeat(5, '2026-11-04 11:00:00', title: 'Sara visited you again');
      await source.lineOf(5);

      expect(server.fetches, 2);
    });

    test('marks the copy that was read: an answer cut before the open does not draw it unread again', () async {
      drawnBeforeTheRepeat();
      await load();
      server.repeat(5, '2026-11-04 11:00:00', title: 'Sara visited you again');

      // The push asked for a fetch; its answer, cut now (5 is unread in it), is slow.
      server.holdNext();
      source.load(showLoading: false);
      await pumpEventQueue();
      expect(server.fetches, 2);

      // The person taps, the detail opens the notice (as NotificationDetailScreen does) and tells the server.
      final line = await source.lineOf(5);
      await source.markOpened(line!.id);
      expect(server.opened, [5]);
      expect(unread(), 0);

      // The slow answer arrives now: it still says 5 is unread, as it was when the server cut it.
      server.release();
      await pumpEventQueue();

      expect(row(5).isRead, isTrue);
      expect(unread(), 0, reason: 'the badge does not count a notice the person is looking at');
    });

    test('is fetched when the list never had it (the app was started by the tap)', () async {
      drawnBeforeTheRepeat();

      final line = await source.lineOf(6);

      expect(line!.title, 'Gift');
      expect(source.isLoaded, isTrue);
    });

    test('is null when the server does not have it either', () async {
      drawnBeforeTheRepeat();
      await load();

      expect(await source.lineOf(99), isNull);
    });

    test('is the copy the list has when the server cannot be reached', () async {
      drawnBeforeTheRepeat();
      await load();
      server.offline = true;

      final line = await source.lineOf(5);

      expect(line!.title, 'Sara visited you');
    });

    test('is the copy the list has when the notice is older than the first page (a notice that repeats is always on it)', () async {
      server.pageSize = 2;
      for (var i = 1; i <= 5; i++) {
        server.put(i, 'Notice $i', '2026-11-04 0$i:00:00', read: true);
      }
      await load();
      source.loadMore();
      await pumpEventQueue();
      expect(ids(), [5, 4, 3, 2]);

      final line = await source.lineOf(2);

      expect(line!.title, 'Notice 2');
    });
  });

  group('inside the gap between two fetches', () {
    testWidgets('does not wait for the gap, and the load that was waiting for it is not run again', (tester) async {
      source = sourceWith(gap: const Duration(seconds: 5));
      SystemMessagesSources.provide(source);
      drawnBeforeTheRepeat();
      source.load(showLoading: false);
      await tester.pump(const Duration(milliseconds: 50));
      expect(server.fetches, 1);

      // The push says the inbox changed; the gap is running, so its load waits.
      server.repeat(5, '2026-11-04 11:00:00', title: 'Sara visited you again');
      source.load(showLoading: false);
      await tester.pump(const Duration(milliseconds: 50));
      expect(server.fetches, 1);

      final tapped = source.lineOf(5);
      await tester.pump(const Duration(milliseconds: 50));
      final line = await tapped;

      expect(line!.title, 'Sara visited you again');
      expect(server.fetches, 2);

      await tester.pump(const Duration(seconds: 6));
      expect(server.fetches, 2, reason: 'that fetch is the one the waiting load asked for');
    });
  });

  group('when the server does not answer', () {
    testWidgets('gives the copy the list has after ten seconds', (tester) async {
      drawnBeforeTheRepeat();
      source.load(showLoading: false);
      await tester.pump(const Duration(milliseconds: 50));

      server.holdNext();
      final tapped = source.lineOf(5);
      await tester.pump(const Duration(seconds: 11));

      expect((await tapped)!.title, 'Sara visited you');
    });

    testWidgets('fails after ten seconds when the list has nothing to give', (tester) async {
      drawnBeforeTheRepeat();
      server.holdNext();
      Object? failure;
      final tapped = source.lineOf(5).catchError((Object e) {
        failure = e;
        return null;
      });
      await tester.pump(const Duration(seconds: 11));
      await tapped;

      expect(failure, isA<TimeoutException>());
    });
  });

  group('the detail of a tapped push', () {
    Future<void> pumpDetail(WidgetTester tester) async {
      await tester.pumpWidget(ScreenUtilInit(
        designSize: const Size(375, 812),
        builder: (_, __) => const MaterialApp(home: NotificationDetailScreen(id: 5)),
      ));
      await tester.pump(const Duration(milliseconds: 100));
    }

    testWidgets('shows the notice as it is now, and the badge does not count it once it is open', (tester) async {
      drawnBeforeTheRepeat();
      source.load(showLoading: false);
      await tester.pump(const Duration(milliseconds: 50));
      server.repeat(5, '2026-11-04 11:00:00', title: 'Sara visited you again');

      await pumpDetail(tester);

      expect(find.text('Sara visited you'), findsNothing);
      expect(find.text('Sara visited you again'), findsOneWidget);
      expect(find.text('body of Sara visited you again'), findsOneWidget);
      expect(server.opened, [5]);
      expect(unread(), 0);
    });
  });
}

// A notice that repeats (a profile visit: the same person comes back at 11 after coming at 9) is not a second row of the inbox: the
// server updates the person's earlier row, same id, dated now, unread again. The inbox orders by that date, believes the server's
// is_read for it, shows it once and counts it again.

import 'dart:async';

import 'package:dartz/dartz.dart';
import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/base_repository.dart';
import 'package:general/src/core/base/base_response.dart';
import 'package:general/src/core/base/push_kinds.dart';
import 'package:general/src/core/network/network_exceptions.dart';
import 'package:general/src/features/layout/layout_module.dart';
import 'package:general/src/features/layout/notifications/bloc/system_chat_bloc.dart';
import 'package:general/src/features/layout/notifications/get_system_chat_uc.dart';
import 'package:general/src/features/layout/notifications/notifications_data.dart';
import 'package:general/src/features/layout/notifications/system_chat_model.dart';
import 'package:general/src/features/layout/notifications/system_messages_source.dart';
import 'package:general/src/features/layout/notifications/system_messages_source_impl.dart';
import 'package:general/src/features/layout/notifications/system_official_param.dart';
import 'package:general/src/features/layout/presentation/menu/notifications_bell.dart';
import 'package:get_it/get_it.dart';
import 'package:intl/date_symbol_data_local.dart';


class _Row {
  _Row(this.title, this.at, this.read);
  String title;
  String at;
  bool read;
}

/// The part of the server that matters here. `GET community/notifications` lists the newest date first, then the newest id, a page at a
/// time, and says per row whether this person read it.
class _Server extends NotificationsRepository {
  final rows = <int, _Row>{};
  final opened = <int>[];
  int pageSize = 10;
  int readAllCalls = 0;
  bool failReadAll = false;

  /// The answer to this page leaves only after [release] (a slow connection); the page itself is cut when the request arrives.
  int? heldPage;
  Completer<void>? _gate;

  void put(int id, String title, String at, {bool read = false}) => rows[id] = _Row(title, at, read);

  /// Notifier `replace`: the same row said again now: its new text, dated now, unread again.
  void repeat(int id, String at, {String? title}) {
    final row = rows[id]!;
    row
      ..at = at
      ..read = false;
    if (title != null) row.title = title;
  }

  void hold(int page) {
    heldPage = page;
    _gate = Completer<void>();
  }

  void release() => _gate!.complete();

  @override
  ResultFuture<BaseResponse<List<SystemAndOfficialMessagesModel>>> getSystemMessage(SystemOfficialParam params) async {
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
          'content': 'body of ${e.key}',
          'is_read': e.value.read,
          'created_at': e.value.at,
        })
    ];
    if (params.page == heldPage) await _gate!.future;
    return Right(BaseResponse(success: true, message: '', data: data));
  }

  @override
  ResultFuture<void> open(int id) async {
    opened.add(id);
    rows[id]?.read = true;
    return const Right(null);
  }

  @override
  ResultFuture<void> markAllRead() async {
    readAllCalls++;
    if (failReadAll) return const Left(NetworkExceptions());
    for (final row in rows.values) {
      row.read = true;
    }
    return const Right(null);
  }
}

void main() {
  late _Server server;
  late InboxSystemMessages source;

  setUpAll(() async {
    await initializeDateFormatting('en');
  });

  setUp(() {
    server = _Server();
    source = InboxSystemMessages(
      () => GetSystemChatBloc(getSystemChatUC: GetSystemChatUC(server)),
      () => server,
      minGap: Duration.zero,
    );
    SystemMessagesSources.provide(source);
  });
  tearDown(() {
    PushKinds.foregroundListeners.clear();
    SystemMessagesSources.clear();
  });

  Future<void> load() async {
    source.load(showLoading: false);
    await pumpEventQueue();
  }

  List<int> ids() => [for (final l in source.snapshot.value.lines) l.id];
  SystemMessageLine line(int id) => source.snapshot.value.lines.singleWhere((l) => l.id == id);
  int unread() => source.snapshot.value.unread;

  group('the list', () {
    test('is ordered by date, newest first, then by id: a row the server dated later is above a higher id', () async {
      server
        ..put(5, 'Visit', '2026-11-04 09:00:00')
        ..put(6, 'Gift', '2026-11-04 09:30:00')
        ..put(7, 'Welcome', '2026-11-04 10:00:00');
      await load();
      expect(ids(), [7, 6, 5]);

      server.repeat(5, '2026-11-04 11:00:00');
      await load();
      expect(ids(), [5, 7, 6]);

      server
        ..put(8, 'Twin A', '2026-11-04 12:00:00')
        ..put(9, 'Twin B', '2026-11-04 12:00:00');
      await load();
      expect(ids(), [9, 8, 5, 7, 6], reason: 'the same second: the higher id first, as the server lists them');
    });

    test('puts a row whose date cannot be read last', () async {
      server
        ..put(9, 'No date', '')
        ..put(6, 'Gift', '2026-11-04 09:30:00')
        ..put(7, 'Welcome', '2026-11-04 10:00:00');
      await load();
      expect(ids(), [7, 6, 9]);
    });

    test('shows a notice that repeats once, with its new text, on top and unread again', () async {
      server
        ..put(5, 'Sara visited you', '2026-11-04 09:00:00', read: true)
        ..put(6, 'Gift', '2026-11-04 09:30:00', read: true);
      await load();
      expect(unread(), 0);

      server.repeat(5, '2026-11-04 11:00:00', title: 'Sara visited you again');
      await load();

      expect(ids(), unorderedEquals([5, 6]), reason: 'one row for the notice, not two');
      expect(line(5).title, 'Sara visited you again');
      expect(line(5).isRead, isFalse);
      expect(unread(), 1);
      expect(ids(), [5, 6], reason: 'the notice dated last is on top');
    });
  });

  group('the counter', () {
    test('counts a notice that repeats after "mark all read", for the server says it is unread again', () async {
      server
        ..put(5, 'Visit', '2026-11-04 09:00:00')
        ..put(6, 'Gift', '2026-11-04 09:30:00');
      await load();
      expect(unread(), 2);

      await source.markAllRead();
      await pumpEventQueue();
      expect(server.readAllCalls, 1);
      expect(unread(), 0);

      server.repeat(5, '2026-11-04 11:00:00');
      await load();

      expect(line(5).isRead, isFalse);
      expect(unread(), 1);
    });

    test('counts a notice that repeats after it was opened, and tells the server again when it is opened again', () async {
      server
        ..put(5, 'Visit', '2026-11-04 09:00:00')
        ..put(6, 'Gift', '2026-11-04 09:30:00');
      await load();

      await source.markOpened(5);
      expect(server.opened, [5]);
      expect(unread(), 1);

      server.repeat(5, '2026-11-04 11:00:00');
      await load();
      expect(line(5).isRead, isFalse);
      expect(unread(), 2);

      await source.markOpened(5);
      expect(server.opened, [5, 5], reason: 'it is a new notice: the server counts this open too');
      expect(unread(), 1);
    });

    test('does not count a notice twice when it repeats while it is still unread', () async {
      server
        ..put(5, 'Visit', '2026-11-04 09:00:00')
        ..put(6, 'Gift', '2026-11-04 09:30:00');
      await load();
      expect(unread(), 2);

      server.repeat(5, '2026-11-04 10:00:00');
      await load();
      server.repeat(5, '2026-11-04 11:00:00');
      await load();

      expect(ids(), unorderedEquals([5, 6]));
      expect(unread(), 2);
    });

    test('brings the badge back when the server refuses "mark all read"', () async {
      server
        ..put(5, 'Visit', '2026-11-04 09:00:00')
        ..put(6, 'Gift', '2026-11-04 09:30:00')
        ..failReadAll = true;
      await load();

      await source.markAllRead();
      await pumpEventQueue();

      expect(server.readAllCalls, 1);
      expect(unread(), 2);
    });

    test('does not let a row the server moved be read by an older mark of the same id', () async {
      server
        ..put(5, 'Visit', '2026-11-04 09:00:00')
        ..put(6, 'Gift', '2026-11-04 09:30:00');
      await load();
      await source.markAllRead();
      await pumpEventQueue();
      await source.markOpened(6);

      server
        ..repeat(5, '2026-11-04 11:00:00')
        ..repeat(6, '2026-11-04 11:30:00');
      await load();

      expect(ids(), [6, 5]);
      expect(unread(), 2);
    });
  });

  group('pages', () {
    test('a page that comes back late does not bring the old copy of a notice that repeated back', () async {
      server.pageSize = 2;
      for (var i = 1; i <= 5; i++) {
        server.put(i, 'Notice $i', '2026-11-04 0$i:00:00');
      }
      await load();
      expect(ids(), [5, 4]);

      // the person scrolls to the end: page 2 is asked for, cut as it is now ([3, 2]) and held on the way
      server.hold(2);
      source.loadMore();
      await pumpEventQueue();

      // meanwhile notice 2 repeats and the first page is fetched again
      server.repeat(2, '2026-11-04 06:00:00', title: 'Notice 2 again');
      await load();
      expect(ids(), unorderedEquals([2, 5]));

      // the held answer arrives: it still has the old notice 2 in it
      server.release();
      await pumpEventQueue();

      expect(line(2).title, 'Notice 2 again', reason: 'the copy the server dated later is the notice');
      expect(line(2).isRead, isFalse);
      expect(ids(), [2, 5, 3], reason: 'notice 2 once, at the top');
    });
  });

  group('the push that names the notice', () {
    testWidgets('brings it back on top, unread, once', (tester) async {
      PushKinds.foregroundListeners.clear();
      LayoutModule().registerDependencies(GetIt.asNewInstance());
      source = InboxSystemMessages(
        () => GetSystemChatBloc(getSystemChatUC: GetSystemChatUC(server)),
        () => server,
        minGap: const Duration(milliseconds: 1),
      );
      SystemMessagesSources.provide(source);
      server
        ..put(5, 'Sara visited you', '2026-11-04 09:00:00', read: true)
        ..put(6, 'Gift', '2026-11-04 09:30:00', read: true);
      source.load(showLoading: false);
      await tester.pump(const Duration(milliseconds: 50));
      expect(ids(), [6, 5]);
      expect(unread(), 0);

      server.repeat(5, '2026-11-04 11:00:00', title: 'Sara visited you again');
      PushKinds.notifyForeground({'inbox_type': '1', 'official_message_id': '5'});
      await tester.pump(const Duration(milliseconds: 50));

      expect(ids(), [5, 6]);
      expect(line(5).title, 'Sara visited you again');
      expect(unread(), 1);
    });
  });

  group('the bell', () {
    Future<void> pumpBell(WidgetTester tester) async {
      await tester.pumpWidget(ScreenUtilInit(
        designSize: const Size(375, 812),
        builder: (_, __) => const MaterialApp(home: Scaffold(body: NotificationsBell())),
      ));
      await tester.pump(const Duration(milliseconds: 50));
    }

    Finder count(String n) =>
        find.descendant(of: find.byKey(const ValueKey('me_notifications_count')), matching: find.text(n));

    testWidgets('counts a notice that repeats after the sheet cleared the badge', (tester) async {
      server
        ..put(5, 'Visit', '2026-11-04 09:00:00')
        ..put(6, 'Gift', '2026-11-04 09:30:00');
      await pumpBell(tester);
      expect(count('2'), findsOneWidget);

      await tester.tap(find.byKey(const ValueKey('me_notifications_bell')));
      await tester.pump(const Duration(milliseconds: 50));
      expect(SystemMessagesUnread.shared.value, 0);

      server.repeat(5, '2026-11-04 11:00:00');
      source.load(showLoading: false);
      await tester.pump(const Duration(seconds: 6));

      expect(SystemMessagesUnread.shared.value, 1);
      expect(count('1'), findsOneWidget);
    });
  });
}

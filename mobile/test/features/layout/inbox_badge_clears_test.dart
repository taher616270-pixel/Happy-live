// The badge on the bell and on the "me" tab: one number, from the rows the sheet draws. Opening the sheet clears it
// at once and at the server, and the next refresh does not bring it back.

import 'package:dartz/dartz.dart';
import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/base_repository.dart';
import 'package:general/src/core/base/base_response.dart';
import 'package:general/src/core/network/network_exceptions.dart';
import 'package:general/src/features/layout/notifications/bloc/system_chat_bloc.dart';
import 'package:general/src/features/layout/notifications/get_system_chat_uc.dart';
import 'package:general/src/features/layout/notifications/notifications_data.dart';
import 'package:general/src/features/layout/notifications/system_chat_model.dart';
import 'package:general/src/features/layout/notifications/system_messages_source.dart';
import 'package:general/src/features/layout/notifications/system_messages_source_impl.dart';
import 'package:general/src/features/layout/notifications/system_official_param.dart';
import 'package:general/src/features/layout/presentation/menu/notifications_bell.dart';
import 'package:intl/date_symbol_data_local.dart';


class _Repo extends NotificationsRepository {
  /// What the server holds: id -> [title, isRead].
  final rows = <int, List<Object>>{
    5: ['Newest', false],
    4: ['', false],
    3: ['', false],
    2: ['', false],
    1: ['', false],
  };
  int readAllCalls = 0;
  bool failReadAll = false;

  @override
  ResultFuture<BaseResponse<List<SystemAndOfficialMessagesModel>>> getSystemMessage(SystemOfficialParam params) async {
    final data = [
      for (final e in rows.entries)
        SystemAndOfficialMessagesModel.fromJson({
          'id': e.key,
          'title': e.value[0],
          'content': 'c${e.key}',
          'is_read': e.value[1],
          'created_at': '2026-11-03 10:00:00',
        })
    ];
    return Right(BaseResponse(success: true, message: '', data: data));
  }

  @override
  ResultFuture<void> open(int id) async => const Right(null);

  @override
  ResultFuture<void> markAllRead() async {
    readAllCalls++;
    if (failReadAll) return const Left(NetworkExceptions());
    for (final r in rows.values) {
      r[1] = true;
    }
    return const Right(null);
  }
}

void main() {
  late _Repo repo;
  late InboxSystemMessages source;

  setUpAll(() async {
    await initializeDateFormatting('en');
  });

  setUp(() {
    repo = _Repo();
    source = InboxSystemMessages(
      () => GetSystemChatBloc(getSystemChatUC: GetSystemChatUC(repo)),
      () => repo,
      minGap: const Duration(milliseconds: 1),
    );
    SystemMessagesSources.provide(source);
  });
  tearDown(SystemMessagesSources.clear);

  Future<void> pumpBell(WidgetTester tester) async {
    await tester.pumpWidget(ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => const MaterialApp(home: Scaffold(body: NotificationsBell())),
    ));
    await tester.pump(const Duration(milliseconds: 50));
  }

  Finder count(String n) =>
      find.descendant(of: find.byKey(const ValueKey('me_notifications_count')), matching: find.text(n));

  testWidgets('the badge counts the rows the sheet draws, not the rows it hides', (tester) async {
    await pumpBell(tester);
    expect(count('1'), findsOneWidget);
    expect(count('5'), findsNothing);
  });

  testWidgets('opening the sheet clears the badge now and at the server, and a refresh keeps it cleared',
      (tester) async {
    await pumpBell(tester);
    await tester.tap(find.byKey(const ValueKey('me_notifications_bell')));
    await tester.pump(const Duration(milliseconds: 50));
    expect(repo.readAllCalls, 1);
    expect(SystemMessagesUnread.shared.value, 0);
    await tester.pump(const Duration(seconds: 6));
    source.load(showLoading: false);
    await tester.pump(const Duration(seconds: 6));
    expect(SystemMessagesUnread.shared.value, 0);
    expect(repo.rows.values.every((r) => r[1] == true), isTrue);
  });

  testWidgets('a message that arrives after the sheet was opened counts again', (tester) async {
    await pumpBell(tester);
    await tester.tap(find.byKey(const ValueKey('me_notifications_bell')));
    await tester.pump(const Duration(seconds: 6));
    repo.rows[6] = ['Fresh', false];
    source.load(showLoading: false);
    await tester.pump(const Duration(seconds: 6));
    expect(SystemMessagesUnread.shared.value, 1);
  });

  testWidgets('when the server refuses, the badge comes back', (tester) async {
    repo.failReadAll = true;
    await pumpBell(tester);
    await tester.tap(find.byKey(const ValueKey('me_notifications_bell')));
    await tester.pump(const Duration(milliseconds: 50));
    expect(SystemMessagesUnread.shared.value, 1);
  });
}

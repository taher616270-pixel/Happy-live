// The next page of the inbox failed and the bloc dropped the failure on the floor (`(left) => null`): the list simply ended, as if that were the last
// page, and nothing said otherwise. Now the state says the page failed, the list ends with a row that asks again, and the next answer that brings a
// page clears it.

import 'package:dartz/dartz.dart';
import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/base_repository.dart';
import 'package:general/src/core/base/base_response.dart';
import 'package:general/src/core/base/push_kinds.dart';
import 'package:general/src/core/constants/string_manager.dart';
import 'package:general/src/core/network/network_exceptions.dart';
import 'package:general/src/features/layout/notifications/bloc/system_chat_bloc.dart';
import 'package:general/src/features/layout/notifications/get_system_chat_uc.dart';
import 'package:general/src/features/layout/notifications/notification_screen.dart';
import 'package:general/src/features/layout/notifications/notifications_data.dart';
import 'package:general/src/features/layout/notifications/system_chat_model.dart';
import 'package:general/src/features/layout/notifications/system_messages_source.dart';
import 'package:general/src/features/layout/notifications/system_messages_source_impl.dart';
import 'package:general/src/features/layout/notifications/system_official_param.dart';
import 'package:intl/date_symbol_data_local.dart';


/// Pages of 2 rows (ids 6..1 newest first); the pages listed in [failPages] answer a failure, once each time they are asked while listed.
class _Server extends NotificationsRepository {
  final failPages = <int>{};
  final asked = <int>[];

  @override
  ResultFuture<BaseResponse<List<SystemAndOfficialMessagesModel>>> getSystemMessage(SystemOfficialParam params) async {
    asked.add(params.page);
    if (failPages.contains(params.page)) return const Left(NetworkExceptions());
    final data = [
      for (final id in [6, 5, 4, 3, 2, 1].skip((params.page - 1) * 2).take(2))
        SystemAndOfficialMessagesModel.fromJson({
          'id': id,
          'title': 'Notice $id',
          'content': 'body of $id',
          'is_read': true,
          'created_at': '2026-11-04 0$id:00:00',
        })
    ];
    return Right(BaseResponse(success: true, message: '', data: data));
  }

  @override
  ResultFuture<void> open(int id) async => const Right(null);
  @override
  ResultFuture<void> markAllRead() async => const Right(null);
}

void main() {
  late _Server server;
  late GetSystemChatBloc bloc;

  setUpAll(() async {
    await initializeDateFormatting('en');
  });

  setUp(() {
    server = _Server();
    bloc = GetSystemChatBloc(getSystemChatUC: GetSystemChatUC(server));
  });
  tearDown(() async {
    PushKinds.foregroundListeners.clear();
    SystemMessagesSources.clear();
    await bloc.close();
  });

  Future<void> settle() => pumpEventQueue();

  group('the bloc', () {
    test('a failed next page is said, keeps what is drawn and the page, and the retry brings it', () async {
      bloc.add(const GetSystemChatEvent());
      await settle();
      expect(bloc.state.systemEntity.map((e) => e.id), [6, 5]);
      expect(bloc.state.loadMoreFailed, isFalse);

      server.failPages.add(2);
      bloc.add(LoadMoreSystemChatEvent());
      await settle();
      expect(bloc.state.loadMoreFailed, isTrue);
      expect(bloc.state.systemEntity.map((e) => e.id), [6, 5], reason: 'nothing is lost');
      expect(bloc.state.systemPage, 1, reason: 'the same page is asked for again');
      expect(bloc.state.hasReachedMaxSystem, isFalse, reason: 'a failure is not the end of the list');

      server.failPages.clear();
      bloc.add(LoadMoreSystemChatEvent());
      await settle();
      expect(bloc.state.loadMoreFailed, isFalse, reason: 'the first page that comes back clears it');
      expect(bloc.state.systemEntity.map((e) => e.id), [6, 5, 4, 3]);
      expect(server.asked, [1, 2, 2]);
    });

    test('a refresh that brings the first page clears the failure too', () async {
      bloc.add(const GetSystemChatEvent());
      await settle();
      server.failPages.add(2);
      bloc.add(LoadMoreSystemChatEvent());
      await settle();
      expect(bloc.state.loadMoreFailed, isTrue);

      bloc.add(const GetSystemChatEvent());
      await settle();
      expect(bloc.state.loadMoreFailed, isFalse);
    });
  });

  group('the page', () {
    late InboxSystemMessages source;

    setUp(() {
      source = InboxSystemMessages(() => bloc, () => server, minGap: Duration.zero);
      SystemMessagesSources.provide(source);
    });

    Future<void> pumpPage(WidgetTester tester) async {
      tester.view.physicalSize = const Size(375, 812);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      await tester.pumpWidget(ScreenUtilInit(
        designSize: const Size(375, 812),
        builder: (_, __) => const MaterialApp(home: NotificationScreen()),
      ));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 100));
    }

    final retryRow = find.byKey(const ValueKey('notifications_load_more_failed'));

    testWidgets('the list ends with a retry row when the next page failed, and Try again asks for it', (tester) async {
      await pumpPage(tester);
      expect(retryRow, findsNothing);

      server.failPages.add(2);
      source.loadMore();
      await tester.runAsync(settle);
      await tester.pump();
      expect(source.snapshot.value.loadMoreFailed, isTrue);
      await tester.dragUntilVisible(retryRow, find.byType(ListView), const Offset(0, -200));
      expect(retryRow, findsOneWidget);
      expect(find.text(StringManager.tryAgain), findsOneWidget);

      server.failPages.clear();
      await tester.tap(find.text(StringManager.tryAgain));
      await tester.runAsync(settle);
      await tester.pump();
      expect(retryRow, findsNothing);
      expect(source.snapshot.value.lines.map((l) => l.id), [6, 5, 4, 3]);
    });
  });
}

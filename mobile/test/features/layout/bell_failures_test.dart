// The bell's inbox: "mark all read" used to swallow a failure (the badge came back and nothing said why). Now the person is told
// (translated message), and the list stays exactly as it was. A failed "load more" has its own retry row (inbox_load_more_failure_test).

import 'package:dartz/dartz.dart';
import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/base_repository.dart';
import 'package:general/src/core/base/base_response.dart';
import 'package:general/src/core/network/network_exceptions.dart';
import 'package:general/src/core/network/server_error.dart';
import 'package:general/src/features/layout/notifications/bloc/system_chat_bloc.dart';
import 'package:general/src/features/layout/notifications/get_system_chat_uc.dart';
import 'package:general/src/features/layout/notifications/notification_screen.dart';
import 'package:general/src/features/layout/notifications/notifications_data.dart';
import 'package:general/src/features/layout/notifications/system_messages_source.dart';
import 'package:general/src/features/layout/notifications/system_chat_model.dart';
import 'package:general/src/features/layout/notifications/system_messages_source_impl.dart';
import 'package:general/src/features/layout/notifications/system_official_param.dart';
import 'package:intl/date_symbol_data_local.dart';


SystemAndOfficialMessagesModel _msg(int id) => SystemAndOfficialMessagesModel(
      title: 'm$id',
      img: '',
      content: '',
      url: '',
      created: '',
      updated: '',
      id: id,
      userId: 1,
      type: 1,
      fromUserId: 9,
      isRead: false,
    );

class _Repo implements NotificationsRepository {
  _Repo({this.markAllReadAnswer = const Right(null)});
  final Either<NetworkExceptions, void> markAllReadAnswer;

  @override
  ResultFuture<void> markAllRead() async => markAllReadAnswer;

  @override
  dynamic noSuchMethod(Invocation i) => super.noSuchMethod(i);
}

/// Page 1 answers, every later page fails.
class _Uc extends GetSystemChatUC {
  _Uc(this.failure) : super(_Repo());
  final NetworkExceptions failure;

  @override
  ResultFuture<BaseResponse<List<SystemAndOfficialMessagesModel>>> call(SystemOfficialParam params) async {
    if (params.page > 1) return Left(failure);
    return Right(BaseResponse(success: true, message: '', data: [_msg(1), _msg(2)]));
  }
}

void main() {
  test('a failed "mark all read" tells the person and leaves the lines unread', () async {
    final bloc = GetSystemChatBloc(getSystemChatUC: _Uc(const NoInternetConnection()));
    final source = InboxSystemMessages(() => bloc, () => _Repo(markAllReadAnswer: const Left(NoInternetConnection())));
    source.load(showLoading: false);
    await Future<void>.delayed(const Duration(milliseconds: 30));
    expect(source.snapshot.value.failure, isNull);

    await source.markAllRead();
    final failure = source.snapshot.value.failure;
    expect(failure, isNotNull);
    expect(failure!.message, isNotEmpty);
    expect(source.snapshot.value.unread, 2, reason: 'nothing was marked read');

    await source.markAllRead();
    expect(source.snapshot.value.failure!.seq, greaterThan(failure.seq), reason: 'the same failure again is a new one');
    await bloc.close();
  });

  test('a mark-all-read that works says nothing and reads the lines', () async {
    final bloc = GetSystemChatBloc(getSystemChatUC: _Uc(const NoInternetConnection()));
    final source = InboxSystemMessages(() => bloc, () => _Repo());
    source.load(showLoading: false);
    await Future<void>.delayed(const Duration(milliseconds: 30));
    await source.markAllRead();
    expect(source.snapshot.value.failure, isNull);
    expect(source.snapshot.value.unread, 0);
    await bloc.close();
  });

  testWidgets('the page toasts a failed "mark all read" with the own words of the server', (tester) async {
    await initializeDateFormatting('en');
    final bloc = GetSystemChatBloc(getSystemChatUC: _Uc(const NoInternetConnection()));
    const answer = NetworkExceptions(server: ServerError(code: 'nope', message: 'Refused by the test server'));
    Either<NetworkExceptions, void> reply = const Left(answer);
    final source = InboxSystemMessages(() => bloc, () => _Repo(markAllReadAnswer: reply));
    SystemMessagesSources.provide(source);
    addTearDown(() async {
      SystemMessagesSources.clear();
      await bloc.close();
    });
    tester.view.physicalSize = const Size(375, 812);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => const MaterialApp(home: NotificationScreen()),
    ));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 100));
    expect(find.text('Refused by the test server'), findsNothing);

    await tester.tap(find.byIcon(Icons.done_all));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 300));
    expect(find.text('Refused by the test server'), findsOneWidget);
    await tester.pump(const Duration(seconds: 20));
  });
}

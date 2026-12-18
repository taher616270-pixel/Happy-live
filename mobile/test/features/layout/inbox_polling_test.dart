import 'package:dartz/dartz.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/base_response.dart';
import 'package:general/src/core/base/push_kinds.dart';
import 'package:general/src/core/base/base_repository.dart';
import 'package:general/src/features/layout/layout_module.dart';
import 'package:general/src/features/layout/notifications/bloc/system_chat_bloc.dart';
import 'package:general/src/features/layout/notifications/get_system_chat_uc.dart';
import 'package:general/src/features/layout/notifications/notifications_data.dart';
import 'package:general/src/features/layout/notifications/system_chat_model.dart';
import 'package:general/src/features/layout/notifications/system_messages_source.dart';
import 'package:general/src/features/layout/notifications/system_messages_source_impl.dart';
import 'package:general/src/features/layout/notifications/system_official_param.dart';
import 'package:get_it/get_it.dart';

class _CountingRepo extends NotificationsRepository {
  int fetches = 0;
  @override
  ResultFuture<BaseResponse<List<SystemAndOfficialMessagesModel>>> getSystemMessage(SystemOfficialParam params) async {
    fetches++;
    return const Right(BaseResponse(success: true, message: '', data: <SystemAndOfficialMessagesModel>[]));
  }

  @override
  ResultFuture<void> open(int id) async => const Right(null);
  @override
  ResultFuture<void> markAllRead() async => const Right(null);
}

/// The server was asked for the inbox 33 times a minute from one phone: every foreground push, chat messages included,
/// refreshed it. Now only a push about the inbox does, and never more than once per gap.
void main() {
  late _CountingRepo repo;

  setUp(() {
    PushKinds.foregroundListeners.clear();
    LayoutModule().registerDependencies(GetIt.asNewInstance());
    repo = _CountingRepo();
    SystemMessagesSources.provide(InboxSystemMessages(
      () => GetSystemChatBloc(getSystemChatUC: GetSystemChatUC(repo)),
      () => repo,
    ));
  });

  tearDown(() {
    PushKinds.foregroundListeners.clear();
    SystemMessagesSources.clear();
  });

  testWidgets('chat pushes at 100 a minute never ask the server for the inbox', (tester) async {
    for (var i = 0; i < 100; i++) {
      PushKinds.notifyForeground({'message-type': 'chat', 'chat_room_id': '$i'});
      await tester.pump(const Duration(milliseconds: 600));
    }
    expect(repo.fetches, 0);
  });

  testWidgets('inbox pushes at 100 a minute ask the server well under 60 times a minute', (tester) async {
    for (var i = 0; i < 100; i++) {
      PushKinds.notifyForeground({'inbox_type': 'system', 'official_message_id': '$i'});
      await tester.pump(const Duration(milliseconds: 600));
    }
    await tester.pump(const Duration(seconds: 6));
    expect(repo.fetches, greaterThan(0));
    expect(repo.fetches, lessThan(60));
  });

  testWidgets('a burst of loads becomes one fetch now and one when the gap ends', (tester) async {
    final source = SystemMessagesSources.current;
    for (var i = 0; i < 50; i++) {
      source.load(showLoading: false);
    }
    await tester.pump();
    expect(repo.fetches, 1);
    await tester.pump(const Duration(seconds: 6));
    expect(repo.fetches, 2);
    await tester.pump(const Duration(seconds: 30));
    expect(repo.fetches, 2);
  });
}

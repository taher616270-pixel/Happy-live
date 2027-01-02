// An invitation code is redeemed through ONE path: the invitation screen and the `invitation_code_` deep link
// both send AddInviteEvent. (The link used to take a second, parallel chain - SendCodeEvent / SendInvitationCodeUseCase /
// sendInvitationCode - to the very same URL, and nothing ever read its answer.)

import 'dart:convert';

import 'package:dartz/dartz.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/deep_link_handler.dart';
import 'package:general/src/core/index.dart' show BaseResponse, NetworkExceptions, RequestState;
import 'package:general/src/features/invitation/domain/base_repo/invitation_base_repository.dart';
import 'package:general/src/features/invitation/invitation_deep_link_handler.dart';
import 'package:general/src/features/invitation/invitation_module.dart';
import 'package:general/src/features/invitation/presentation/bloc/invite_bloc.dart';
import 'package:get_it/get_it.dart';

class _Repo implements InvitationBaseRepository {
  final codes = <String>[];

  @override
  Future<Either<NetworkExceptions, BaseResponse<String>>> addInvitationCode({required String code}) async {
    codes.add(code);
    return const Right(BaseResponse<String>(success: true, message: 'Invitation code accepted.', data: null));
  }

  @override
  dynamic noSuchMethod(Invocation i) => throw UnimplementedError('${i.memberName} is not part of the redeem path');
}

DeepLink _link(String code, {bool repeat = false}) {
  final payload = 'invitation_code_${base64Url.encode(utf8.encode(jsonEncode(code)))}';
  return DeepLink(uri: Uri.parse('https://x.test/deeplink?data=$payload'), payload: payload, isRepeatOfLastProcessedUri: repeat);
}

void main() {
  late _Repo repo;

  setUp(() {
    repo = _Repo();
    InvitationModule().registerDependencies(GetIt.instance);
    GetIt.instance.unregister<InvitationBaseRepository>();
    GetIt.instance.registerSingleton<InvitationBaseRepository>(repo);
  });

  tearDown(() async => GetIt.instance.reset());

  testWidgets('the deep link redeems through AddInviteEvent: the code reaches the one add-code call and its answer lands in the state', (tester) async {
    await tester.pumpWidget(const SizedBox());
    final ctx = tester.element(find.byType(SizedBox));

    await const InvitationDeepLinkHandler().handle(ctx, _link('abc-123'));
    await tester.pump(const Duration(milliseconds: 10));
    await tester.pump(const Duration(milliseconds: 10));
    final bloc = GetIt.instance<SendInviteBloc>();

    expect(repo.codes, ['abc-123']);
    expect(bloc.state.addInviteRequest, RequestState.loaded);
    expect(bloc.state.addInviteMessage, 'Invitation code accepted.', reason: 'the screen toast shows the server sentence');
  });

  testWidgets('a re-delivered link redeems nothing a second time', (tester) async {
    await tester.pumpWidget(const SizedBox());
    final ctx = tester.element(find.byType(SizedBox));

    await const InvitationDeepLinkHandler().handle(ctx, _link('abc-123', repeat: true));
    await tester.pump(const Duration(milliseconds: 50));

    expect(repo.codes, isEmpty);
  });
}

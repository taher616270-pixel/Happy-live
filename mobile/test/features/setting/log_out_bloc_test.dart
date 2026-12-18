import 'dart:async';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/setting/domain/use_case/log_out_uc.dart';
import 'package:general/src/features/setting/presentation/switch_account_view/bloc/log_out_bloc/log_out_bloc.dart';

class _Uc implements LogOutUseCase {
  _Uc(this.answer, {this.succeedAfter});
  final Either<NetworkExceptions, BaseResponse<String>> answer;

  /// From this call on the server answers.
  final int? succeedAfter;
  int calls = 0;
  final tokens = <String?>[];

  @override
  ResultFuture<BaseResponse<String>> call({String? token}) async {
    calls++;
    tokens.add(token);
    if (succeedAfter != null && calls >= succeedAfter!) {
      return const Right(BaseResponse(success: true, message: 'logged out', data: null));
    }
    return answer;
  }

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

/// A server that never answers.
class _HangingUc implements LogOutUseCase {
  int calls = 0;

  @override
  ResultFuture<BaseResponse<String>> call({String? token}) {
    calls++;
    return Completer<Either<NetworkExceptions, BaseResponse<String>>>().future;
  }

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

const _quick = [Duration(milliseconds: 1), Duration(milliseconds: 1)];

LogOutBloc _bloc(
  LogOutUseCase uc, {
  required void Function() onEnd,
  Future<void> Function()? revoke,
  List<Duration> delays = _quick,
  Duration budget = const Duration(seconds: 10),
}) =>
    LogOutBloc(
      logOutUseCase: uc,
      endLocalSession: () async => onEnd(),
      revokePushToken: revoke ?? () async {},
      sessionToken: () => 'token-1',
      retryDelays: delays,
      serverBudget: budget,
    );

void main() {
  test('the server refuses the sign-out: the session ends here, no retry, no push revoke', () async {
    final uc = _Uc(const Left(UnprocessableEntity('')));
    var ended = 0, revoked = 0;
    final bloc = _bloc(uc, onEnd: () => ended++, revoke: () async => revoked++);
    bloc.add(const LogOutEvent());
    expect(await bloc.stream.firstWhere((s) => s is! LogOutInitial), isA<LogOutSuccess>());
    await bloc.serverWork;
    expect(ended, 1);
    expect(uc.calls, 1);
    expect(revoked, 0);
    await bloc.close();
  });

  test('the server call carries the token the session had, because the session is cleared first', () async {
    final uc = _Uc(const Right(BaseResponse(success: true, message: 'logged out', data: null)));
    final bloc = _bloc(uc, onEnd: () {});
    bloc.add(const LogOutEvent());
    await bloc.stream.firstWhere((s) => s is LogOutSuccess);
    await bloc.serverWork;
    expect(uc.tokens, ['token-1']);
    await bloc.close();
  });

  test('a server that hangs does not delay the sign-out at all', () async {
    final uc = _HangingUc();
    var ended = 0;
    final bloc = _bloc(uc, onEnd: () => ended++, budget: const Duration(seconds: 30));
    bloc.add(const LogOutEvent());
    await bloc.stream.firstWhere((s) => s is LogOutSuccess).timeout(const Duration(seconds: 2));
    expect(ended, 1);
    expect(uc.calls, 1, reason: 'the server call was started, and nothing waits for it');
    await bloc.close();
  });

  test('no network: tried three times in the background, the push token revoked, the session already ended', () async {
    final uc = _Uc(const Left(NoInternetConnection()));
    var ended = 0, revoked = 0;
    final bloc = _bloc(uc, onEnd: () => ended++, revoke: () async => revoked++);
    bloc.add(const LogOutEvent());
    await bloc.stream.firstWhere((s) => s is LogOutSuccess);
    expect(ended, 1);
    await bloc.serverWork;
    expect(uc.calls, 3);
    expect(revoked, 1);
    await bloc.close();
  });

  test('a retry that gets through ends it on the server: the push token is left to the server', () async {
    final uc = _Uc(const Left(RequestTimeout()), succeedAfter: 2);
    var revoked = 0;
    final bloc = _bloc(uc, onEnd: () {}, revoke: () async => revoked++);
    bloc.add(const LogOutEvent());
    await bloc.stream.firstWhere((s) => s is LogOutSuccess);
    await bloc.serverWork;
    expect(uc.calls, 2);
    expect(revoked, 0);
    await bloc.close();
  });

  test('a push revoke that hangs neither delays the sign-out nor outlives the one time limit', () async {
    final uc = _Uc(const Left(NoInternetConnection()));
    var ended = 0;
    final bloc = _bloc(
      uc,
      onEnd: () => ended++,
      revoke: () => Completer<void>().future,
      budget: const Duration(milliseconds: 80),
    );
    bloc.add(const LogOutEvent());
    await bloc.stream.firstWhere((s) => s is LogOutSuccess).timeout(const Duration(seconds: 2));
    expect(ended, 1);
    await bloc.serverWork!.timeout(const Duration(seconds: 2));
    await bloc.close();
  });

  test('the server work keeps going after the bloc is closed', () async {
    final uc = _Uc(const Left(NoInternetConnection()));
    var revoked = 0;
    final bloc = _bloc(uc,
        onEnd: () {},
        revoke: () async => revoked++,
        delays: const [Duration(milliseconds: 20), Duration(milliseconds: 20)]);
    bloc.add(const LogOutEvent());
    await bloc.stream.firstWhere((s) => s is LogOutSuccess);
    final work = bloc.serverWork!;
    await bloc.close();
    await work;
    expect(uc.calls, 3);
    expect(revoked, 1);
  });

  test('pressing twice signs out once', () async {
    final uc = _Uc(const Right(BaseResponse(success: true, message: 'logged out', data: null)));
    var ended = 0;
    final gate = Completer<void>();
    final bloc = LogOutBloc(
      logOutUseCase: uc,
      endLocalSession: () async {
        ended++;
        await gate.future;
      },
      revokePushToken: () async {},
      sessionToken: () => 't',
      retryDelays: _quick,
    );
    bloc.add(const LogOutEvent());
    bloc.add(const LogOutEvent());
    await Future<void>.delayed(const Duration(milliseconds: 30));
    gate.complete();
    await bloc.stream.firstWhere((s) => s is LogOutSuccess);
    await Future<void>.delayed(const Duration(milliseconds: 30));
    await bloc.serverWork;
    expect(ended, 1);
    expect(uc.calls, 1);
    await bloc.close();
  });
}

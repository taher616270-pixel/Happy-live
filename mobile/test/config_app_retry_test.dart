// The splash retries the config call quietly, but only for failures a second
// try can fix, and never past a time budget.

import 'dart:async';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/data/model/config_model.dart';
import 'package:general/src/features/auth/domain/repository/base_auth_repository.dart';
import 'package:general/src/features/auth/domain/use_cases/config_app_uc.dart';
import 'package:general/src/features/auth/presentation/splash/colors_bloc/colors_bloc.dart';
import 'package:general/src/features/auth/presentation/splash/config_app/config_app_bloc.dart';

class _NoRepo implements BaseAuthenticationRepository {
  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

class _Colors implements ColorsBloc {
  /// A server that never answers the colors call.
  Completer<void>? hang;

  @override
  Future<bool> fetchAndApplyColors({bool forceRefresh = false}) =>
      hang?.future.then((_) => true) ?? Future.value(true);

  @override
  dynamic noSuchMethod(Invocation invocation) => null;
}

/// Fails with [failure] for the first [failures] calls, then answers [config].
class _Uc extends GetConfigAppUseCase {
  _Uc(this.failure, this.failures, [ConfigModel? answer])
      : answer = answer ?? const ConfigModel(),
        super(repo: _NoRepo());
  final ConfigModel answer;
  final NetworkExceptions failure;
  final int failures;
  int calls = 0;

  @override
  ResultFuture<ConfigModel> call(ConfigModelBody params) async {
    calls++;
    return calls <= failures ? Left(failure) : Right(answer);
  }
}

void main() {
  setUpAll(() async {
    Hive.init('${(await Directory.systemTemp.createTemp('appgo_cfg_retry')).path}/hive');
    await Hive.openBox(KeysManager.USER_BOX);
  });

  setUp(() => di.registerSingleton<ColorsBloc>(_Colors()));
  tearDown(() async => di.reset());

  Future<RequestState> run(_Uc uc,
      {Duration budget = const Duration(seconds: 25)}) async {
    final bloc = ConfigAppBloc(
      configAppUseCase: uc,
      retryDelay: const Duration(milliseconds: 1),
      retryBudget: budget,
    );
    bloc.add(const ConfigAppEvent(versionApp: '1', devicePLATFORM: 'android'));
    final done = await bloc.stream
        .firstWhere((s) => s.requestState != RequestState.loading)
        .timeout(const Duration(seconds: 10));
    await bloc.close();
    return done.requestState;
  }

  test('a use case that fails twice on the network then succeeds loads', () async {
    final uc = _Uc(const NoInternetConnection(), 2);
    expect(await run(uc), isNot(RequestState.error));
    expect(uc.calls, 3);
  });

  test('a colors fetch that hangs does not hold the splash past colorsWait', () async {
    final colors = di<ColorsBloc>() as _Colors;
    colors.hang = Completer<void>();
    try {
      await SecureTokenStore.savePrimaryToken('t');
    } catch (_) {}
    addTearDown(() async {
      try {
        await SecureTokenStore.savePrimaryToken('');
      } catch (_) {}
    });
    final uc = _Uc(const NoInternetConnection(), 0, const ConfigModel(isColorUpdated: true));
    final bloc = ConfigAppBloc(
      configAppUseCase: uc,
      retryDelay: const Duration(milliseconds: 1),
      colorsWait: const Duration(milliseconds: 50),
    );
    bloc.add(const ConfigAppEvent(versionApp: '1', devicePLATFORM: 'android'));
    final done = await bloc.stream
        .firstWhere((s) => s.requestState != RequestState.loading)
        .timeout(const Duration(seconds: 5));
    await bloc.close();
    expect(done.requestState, RequestState.loaded);
  });
}

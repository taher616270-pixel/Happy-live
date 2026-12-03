import 'dart:async';

import 'package:general/src/features/wallet/balance/balance_store.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/wallet/data/model/my_store_model.dart';

import 'package:general/src/features/wallet/domain/entities/my_store_entity.dart';
import 'package:general/src/features/wallet/domain/use_case/my_store_use_case.dart';

part 'my_store_event.dart';

part 'my_store_state.dart';

/// The viewer's balances for the screens that still read them as a bloc state.
/// The reading, the coalescing of refreshes, the stale-reply rules and the
/// local adjustments are [BalanceStore]'s (the `wallet.balance` place is what the
/// rest of the app reads); this bloc mirrors that store into [MyStoreState].
class MyStoreBloc extends Bloc<BaseMyStoreEvent, MyStoreState> {
  final MyStoreUseCase getMyStoreUseCase;

  late final BalanceStore store;

  /// What the last successful fetch carried beyond the four amounts the store
  /// keeps (coupons, coins_new, id).
  MyStoreModel? _lastModel;
  String _lastError = '';
  NetworkExceptions? _lastFailure;

  MyStoreBloc({
    required this.getMyStoreUseCase,
  }) : super(const MyStoreState()) {
    store = BalanceStore(fetch: _fetch);
    store.snapshot.addListener(_onSnapshot);

    on<GetMyStoreEvent>((event, emit) async {
      if (event.isLoading) {
        emit(state.copyWith(reqState: RequestState.loading));
      }
      try {
        final snapshot = await store.refresh(showLoading: event.isLoading);
        emit(_stateOf(snapshot));
      } finally {
        final done = event.done;
        if (done != null && !done.isCompleted) done.complete();
      }
    });
    on<_SnapshotChanged>((event, emit) => emit(_stateOf(store.snapshot.value)));
    on<EditMyUserUsdLocally>(
        (event, emit) => store.adjustLocally(userUsd: -event.userUsd.toDouble()));
    on<EditMyAgentUsdLocally>(
        (event, emit) => store.adjustLocally(agentUsd: -event.agentUsd.toDouble()));
    on<EditMyCoinsAndDiamondsLocally>((event, emit) =>
        store.adjustLocally(coins: event.coins, diamonds: -event.diamonds));
  }

  Future<BalanceReading> _fetch() async {
    final result = await getMyStoreUseCase();
    return result.fold(
      (left) {
        _lastFailure = left;
        _lastError = NetworkExceptions.getErrorMessage(left);
        throw StateError(_lastError);
      },
      (right) {
        final BalanceReading reading;
        try {
          reading = BalanceReading(
            coins: _whole('coins', right.coins),
            diamonds: _whole('diamonds', right.diamonds),
            userUsd: _money('user_usd', right.userUsd),
            agentUsd: _money('host_usd', right.agentUsd),
            walletBalance: _money('wallet_user_balance', right.walletBalance),
          );
        } catch (e) {
          _lastFailure = null;
          _lastError = '$e';
          rethrow;
        }
        _lastModel = right;
        _lastError = '';
        _lastFailure = null;
        return reading;
      },
    );
  }

  /// Absent reads as zero; a value that is there and is not a number fails the
  /// whole reading (the last amounts stay) instead of becoming a confirmed zero.
  static int _whole(String key, Object? raw) {
    if (raw == null) return 0;
    return BalanceAmount.whole(raw) ?? (throw StateError('my-store: $key is not a number'));
  }

  static double _money(String key, Object? raw) {
    if (raw == null) return 0;
    return BalanceAmount.money(raw) ?? (throw StateError('my-store: $key is not a number'));
  }

  void _onSnapshot() => add(const _SnapshotChanged());

  MyStoreState _stateOf(BalanceSnapshot s) {
    if (!s.loaded && !s.error) {
      // Nothing known (a reset on logout or switch, or not loaded yet): none of
      // the previous account's amounts may stay on screen.
      _lastModel = null;
      return const MyStoreState();
    }
    if (!s.loaded) {
      return state.copyWith(
        reqState: s.error
            ? (_lastFailure != null
                ? handleErrorResponse(_lastFailure!)
                : RequestState.error)
            : state.reqState,
        message: s.error ? _lastError : state.message,
      );
    }
    final model = _lastModel;
    final entity = MyStoreEntity(
      id: model?.id,
      coupons: model?.coupons,
      coinsNew: model?.coinsNew,
      coins: s.coins,
      diamonds: s.diamonds,
      agentUsd: s.agentUsd,
      userUsd: s.userUsd,
      walletBalance: s.walletBalance,
    );
    return state.copyWith(
      myStore: entity,
      reqState: s.error ? RequestState.error : RequestState.loaded,
      message: s.error ? _lastError : '',
    );
  }

  @override
  Future<void> close() {
    store.snapshot.removeListener(_onSnapshot);
    store.reset();
    return super.close();
  }
}

class _SnapshotChanged extends BaseMyStoreEvent {
  const _SnapshotChanged();
}

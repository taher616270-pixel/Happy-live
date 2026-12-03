import 'package:flutter/foundation.dart';
import 'package:general/src/core/base/place_value.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/wallet/balance/balance_store.dart';
import 'package:general/src/core/utils/app_num.dart';

const walletBalancePlace = 'wallet.balance';

/// What the rest of the app reads of the viewer's balance, as plain values:
/// `coins`, `diamonds`, `userUsd`, `agentUsd`, `walletBalance`, `loaded`, `error`.
/// `loaded` false is "unknown", not zero.
Map<String, Object?> balanceMap(BalanceSnapshot s) => {
      'coins': s.coins,
      'diamonds': s.diamonds,
      'userUsd': s.userUsd,
      'agentUsd': s.agentUsd,
      'walletBalance': s.walletBalance,
      'loaded': s.loaded,
      'error': s.error,
    };

/// The wallet's current balance store, looked up at each use so an account
/// switch (a new container, a new bloc) is followed without registering again.
/// It relays the store's changes, so whoever listens keeps listening across it.
class WalletBalanceView extends ChangeNotifier
    implements ValueListenable<Map<String, Object?>> {
  WalletBalanceView(this._store, this._onChanged);

  /// Null while the container holds no wallet (between a logout and the next sign-in): nothing is known then.
  final BalanceStore? Function() _store;
  final VoidCallback _onChanged;
  BalanceStore? _bound;

  BalanceStore? get store {
    final s = _store();
    if (!identical(s, _bound)) {
      _bound?.snapshot.removeListener(notifyListeners);
      _bound = s;
      s?.snapshot.addListener(notifyListeners);
    }
    return s;
  }

  @override
  Map<String, Object?> get value => balanceMap(store?.snapshot.value ?? BalanceSnapshot.unknown);

  /// `coins` as the text the screens that only show the figure read.
  late final ValueListenable<String> coins = _Coins(this);

  /// The actions the place offers, by `op`: `refresh` (`showLoading`), `adjust`
  /// (`coins`, `diamonds`, `userUsd`, `agentUsd`: deltas), `accept` (`coins`: the
  /// server's own figure), `changed` (someone moved the coins: ask the server again, even before anything is loaded), `reset`. Every answer carries the snapshot map.
  Future<Map<String, Object?>> call(Map<String, Object?> args) async {
    if (args['op'] == 'changed') {
      _onChanged();
      return value;
    }
    final store = this.store;
    if (store == null) return value;
    switch (args['op']) {
      case 'refresh':
        final s = await store.refresh(showLoading: args['showLoading'] != false);
        return balanceMap(s);
      case 'adjust':
        store.adjustLocally(
          coins: AppNum.toInt64(args['coins']),
          diamonds: AppNum.toInt64(args['diamonds']),
          userUsd: (args['userUsd'] as num?)?.toDouble() ?? 0,
          agentUsd: (args['agentUsd'] as num?)?.toDouble() ?? 0,
        );
      case 'accept':
        store.acceptServerCoins(args['coins']);
      case 'reset':
        store.reset();
    }
    return value;
  }
}

class _Coins extends ChangeNotifier implements ValueListenable<String> {
  _Coins(this._view) {
    _view.addListener(notifyListeners);
  }

  final WalletBalanceView _view;

  @override
  String get value => '${_view.store?.snapshot.value.coins ?? 0}';
}

/// What the menu page asks of whoever keeps figures on it (`menu.refresh`): on entering (`onlyIfUnknown`) and on pull-to-refresh.
PlaceEntry walletMenuRefreshEntry() => PlaceEntry(
      id: 'wallet',
      feature: 'wallet',
      data: {
        'call': (Map<String, Object?> args) async {
          final known = PlaceValue.listenable<Map<String, Object?>>(walletBalancePlace, 'snapshot').value?['loaded'] == true;
          if (args['onlyIfUnknown'] == true && known) return <String, Object?>{};
          return await Places.call(walletBalancePlace, {'op': 'refresh'}) ?? <String, Object?>{};
        },
      },
    );

PlaceEntry walletBalanceEntry(BalanceStore? Function() store, {required VoidCallback onChanged}) {
  final view = WalletBalanceView(store, onChanged);
  return PlaceEntry(
    id: 'wallet',
    feature: 'wallet',
    data: {'snapshot': view, 'coins': view.coins, 'call': view.call},
  );
}

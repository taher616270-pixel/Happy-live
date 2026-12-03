import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:general/src/core/utils/app_num.dart';

/// What the signed-in user holds, as the server last confirmed it, plus the
/// local adjustments waiting for the server to confirm them.
///
/// [loaded] is false until the first confirmed reading arrives: that is
/// "unknown", not zero. Any purchase or send check (and any button that spends)
/// reads [loaded] first.
@immutable
class BalanceSnapshot {
  const BalanceSnapshot({
    this.coins = 0,
    this.diamonds = 0,
    this.userUsd = 0,
    this.agentUsd = 0,
    this.walletBalance = 0,
    this.loaded = false,
    this.error = false,
  });

  final int coins;
  final int diamonds;
  final double userUsd;
  final double agentUsd;
  final double walletBalance;
  final bool loaded;

  /// The last refresh failed; the amounts are the last known ones.
  final bool error;

  /// Nothing known yet.
  static const BalanceSnapshot unknown = BalanceSnapshot();

  BalanceSnapshot copyWith({
    int? coins,
    int? diamonds,
    double? userUsd,
    double? agentUsd,
    double? walletBalance,
    bool? loaded,
    bool? error,
  }) =>
      BalanceSnapshot(
        coins: coins ?? this.coins,
        diamonds: diamonds ?? this.diamonds,
        userUsd: userUsd ?? this.userUsd,
        agentUsd: agentUsd ?? this.agentUsd,
        walletBalance: walletBalance ?? this.walletBalance,
        loaded: loaded ?? this.loaded,
        error: error ?? this.error,
      );

  @override
  bool operator ==(Object other) =>
      other is BalanceSnapshot &&
      other.coins == coins &&
      other.diamonds == diamonds &&
      other.userUsd == userUsd &&
      other.agentUsd == agentUsd &&
      other.walletBalance == walletBalance &&
      other.loaded == loaded &&
      other.error == error;

  @override
  int get hashCode => Object.hash(
      coins, diamonds, userUsd, agentUsd, walletBalance, loaded, error);

  @override
  String toString() =>
      'BalanceSnapshot(coins: $coins, diamonds: $diamonds, userUsd: $userUsd, '
      'agentUsd: $agentUsd, walletBalance: $walletBalance, loaded: $loaded, error: $error)';
}

/// One confirmed reading from the server.
@immutable
class BalanceReading {
  const BalanceReading({
    this.coins = 0,
    this.diamonds = 0,
    this.userUsd = 0,
    this.agentUsd = 0,
    this.walletBalance = 0,
  });

  final int coins;
  final int diamonds;
  final double userUsd;
  final double agentUsd;
  final double walletBalance;
}

/// How an amount the server sent as text or a number becomes a number here:
/// `tryParse`, never `parse`; '42.00' reads as 42; a value that does not
/// convert reads as null so the caller writes nothing; the floor is zero.
abstract final class BalanceAmount {
  const BalanceAmount._();

  /// Nothing sent, or an empty text (the server says none that way for a dollar amount): no value, not a bad one.
  static bool absent(Object? raw) => raw == null || (raw is String && raw.trim().isEmpty);

  static int? whole(Object? raw) {
    final v = AppNum.toInt64OrNull(raw);
    if (v == null) return null;
    return v < 0 ? 0 : v;
  }

  static double? money(Object? raw) {
    final n = raw is num ? raw.toDouble() : double.tryParse('$raw'.trim());
    if (n == null || n.isNaN || n.isInfinite) return null;
    return n < 0 ? 0 : n;
  }
}

typedef BalanceFetcher = Future<BalanceReading> Function();

/// The engine behind the `wallet.balance` place: the wallet hands it the one call that
/// reads the server and gets the whole contract.
///
///  * one fetch in flight; calls made meanwhile share a single follow-up fetch;
///    each caller gets the reading of a fetch that started after its call;
///  * an adjustment or a server-confirmed amount makes every fetch that started
///    before it stale: its reply is dropped and another fetch runs, so an old
///    reply never overwrites a newer value;
///  * an account reset drops everything in flight.
class BalanceStore {
  BalanceStore({
    required BalanceFetcher fetch,
    this.timeout = const Duration(seconds: 20),
  }) : _fetch = fetch;

  final BalanceFetcher _fetch;

  /// A fetch that never answers must not hold every caller forever.
  final Duration timeout;

  final ValueNotifier<BalanceSnapshot> _value =
      ValueNotifier<BalanceSnapshot>(BalanceSnapshot.unknown);

  /// Raised by an adjustment or an accepted server amount.
  int _generation = 0;

  /// Raised by [reset].
  int _epoch = 0;

  bool _running = false;
  bool _again = false;
  final List<Completer<BalanceSnapshot>> _waiters = [];

  ValueListenable<BalanceSnapshot> get snapshot => _value;

  Future<BalanceSnapshot> refresh({bool showLoading = true}) {
    final waiter = Completer<BalanceSnapshot>();
    _waiters.add(waiter);
    if (_running) {
      _again = true;
    } else {
      unawaited(_run());
    }
    return waiter.future;
  }

  Future<void> _run() async {
    _running = true;
    try {
      do {
        _again = false;
        final batch = List<Completer<BalanceSnapshot>>.of(_waiters);
        _waiters.clear();
        final startedGeneration = _generation;
        final startedEpoch = _epoch;
        BalanceReading? reading;
        var failed = false;
        try {
          reading = await _fetch().timeout(timeout);
        } catch (_) {
          failed = true;
        }
        if (startedEpoch != _epoch) {
          // The account changed while this was on its way.
          for (final w in batch) {
            if (!w.isCompleted) w.complete(_value.value);
          }
          continue;
        }
        if (failed) {
          _value.value = _value.value.copyWith(error: true);
          for (final w in batch) {
            if (!w.isCompleted) w.complete(_value.value);
          }
          continue;
        }
        if (startedGeneration != _generation) {
          // Something newer was said while this was on its way: this reply is
          // stale. The callers wait for a fetch that started after it.
          _waiters.addAll(batch);
          _again = true;
          continue;
        }
        _value.value = BalanceSnapshot(
          coins: reading!.coins,
          diamonds: reading.diamonds,
          userUsd: reading.userUsd,
          agentUsd: reading.agentUsd,
          walletBalance: reading.walletBalance,
          loaded: true,
        );
        for (final w in batch) {
          if (!w.isCompleted) w.complete(_value.value);
        }
      } while (_again || _waiters.isNotEmpty);
    } finally {
      _running = false;
    }
  }

  void adjustLocally({
    int coins = 0,
    int diamonds = 0,
    double userUsd = 0,
    double agentUsd = 0,
  }) {
    final held = _value.value;
    if (!held.loaded) {
      // Nothing to adjust yet, but whoever moved money wants the real figure.
      unawaited(refresh(showLoading: false));
      return;
    }
    _generation++;
    _value.value = held.copyWith(
      coins: _floor(held.coins + coins),
      diamonds: _floor(held.diamonds + diamonds),
      userUsd: _floorMoney(held.userUsd + userUsd),
      agentUsd: _floorMoney(held.agentUsd + agentUsd),
    );
    unawaited(refresh(showLoading: false));
  }

  void acceptServerCoins(Object? confirmed) {
    final coins = BalanceAmount.whole(confirmed);
    if (coins == null) return;
    _generation++;
    _value.value = _value.value.copyWith(coins: coins);
  }

  void reset() {
    _epoch++;
    _generation++;
    _again = false;
    _value.value = BalanceSnapshot.unknown;
  }

  static int _floor(int v) => v < 0 ? 0 : v;
  static double _floorMoney(double v) => v < 0 ? 0 : v;
}

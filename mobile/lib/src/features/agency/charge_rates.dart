import 'package:flutter/foundation.dart';

/// What the panel says about sending coins or dollars right now, per target
/// (`self`, `user`, `agency`; any other target reads as `user`). A null rate
/// or minimum means the panel has not set one: show a fallback, never guess.
abstract interface class ChargeRatesSnapshot {
  num? rateFor(String target);

  num? minimumFor(String target);

  bool enabledFor(String target);

  bool get withdrawWindowOpen;

  /// The sender's current USD balance, when the server sent it.
  double? get balanceUsd;
}

/// Who reads the rates from the server. The agency feature provides it; the
/// screens that send (payment's charge agency, the agency's own wallet) only
/// read it and never know who provides it.
abstract interface class ChargeRatesSource {
  /// The last snapshot read, null until one arrives. Listen to redraw.
  ValueListenable<ChargeRatesSnapshot?> get latest;

  /// Reads the rates again (the panel may have changed them since the screen
  /// opened). Completes with [latest] after the read, which is the previous
  /// snapshot (possibly null) when the read failed.
  Future<ChargeRatesSnapshot?> refresh();
}

class _NoRates implements ChargeRatesSource {
  _NoRates();

  final ValueNotifier<ChargeRatesSnapshot?> _latest =
      ValueNotifier<ChargeRatesSnapshot?>(null);

  @override
  ValueListenable<ChargeRatesSnapshot?> get latest => _latest;

  @override
  Future<ChargeRatesSnapshot?> refresh() async => null;
}

/// With no agency feature nobody provides a source: [current] has no rates,
/// [ChargeRatesSource.refresh] completes with null and the callers show
/// their fallback.
abstract final class ChargeRates {
  const ChargeRates._();

  static final ChargeRatesSource none = _NoRates();

  static ChargeRatesSource _current = none;

  static bool get available => !identical(_current, none);

  static ChargeRatesSource get current => _current;

  /// Registering again (a container rebuild runs the modules again) replaces it.
  static void provide(ChargeRatesSource source) => _current = source;

  static void clear() => _current = none;
}

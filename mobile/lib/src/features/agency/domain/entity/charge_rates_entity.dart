import 'package:equatable/equatable.dart';
import 'package:general/src/features/agency/charge_rates.dart';

/// Per-target (self / user / agency) numeric values shared by both `rates`
/// and `minimums` in [ChargeRatesEntity]. A `null` rate means the admin panel
/// has not configured a price for that target yet — callers must show a
/// fallback, never a guessed number.
class ChargeRateAmounts extends Equatable {
  final num? self;
  final num? user;
  final num? agency;

  const ChargeRateAmounts({this.self, this.user, this.agency});

  num? forType(String type) {
    switch (type) {
      case 'self':
        return self;
      case 'agency':
        return agency;
      default:
        return user;
    }
  }

  @override
  List<Object?> get props => [self, user, agency];
}

/// Per-target availability flags from `enabled`.
class ChargeEnabledFlags extends Equatable {
  final bool self;
  final bool user;
  final bool agency;

  const ChargeEnabledFlags({
    this.self = true,
    this.user = true,
    this.agency = true,
  });

  bool forType(String type) {
    switch (type) {
      case 'self':
        return self;
      case 'agency':
        return agency;
      default:
        return user;
    }
  }

  @override
  List<Object?> get props => [self, user, agency];
}

/// `GET agencies/charge-rates`: everything the unified send flow needs in one
/// call — rates, which targets are enabled, minimum amounts, the withdraw
/// window flag and the sender's current USD balance.
class ChargeRatesEntity extends Equatable implements ChargeRatesSnapshot {
  final ChargeRateAmounts rates;
  final ChargeEnabledFlags enabled;
  final ChargeRateAmounts minimums;
  @override
  final bool withdrawWindowOpen;
  @override
  final double? balanceUsd;

  @override
  num? rateFor(String target) => rates.forType(target);

  @override
  num? minimumFor(String target) => minimums.forType(target);

  @override
  bool enabledFor(String target) => enabled.forType(target);

  const ChargeRatesEntity({
    this.rates = const ChargeRateAmounts(),
    this.enabled = const ChargeEnabledFlags(),
    this.minimums = const ChargeRateAmounts(),
    this.withdrawWindowOpen = true,
    this.balanceUsd,
  });

  @override
  List<Object?> get props =>
      [rates, enabled, minimums, withdrawWindowOpen, balanceUsd];
}

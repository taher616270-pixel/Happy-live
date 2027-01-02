import 'package:equatable/equatable.dart';

/// The host-center card under the unit target system (`unit_target` in the
/// host-reports response): what one unit is worth, and what the host earned
/// today, this week and this month. Statistics only — every dollar here was
/// credited to the host's wallet the moment its unit completed.
class UnitTargetStatsEntity extends Equatable {
  /// Diamonds that make one unit.
  final int unitDiamonds;

  /// What one unit pays the host, as the server's decimal string (never
  /// assumed to be $1).
  final String hostAmountPerUnit;

  final UnitTargetWindowEntity today;
  final UnitTargetWindowEntity week;
  final UnitTargetWindowEntity month;

  const UnitTargetStatsEntity({
    required this.unitDiamonds,
    required this.hostAmountPerUnit,
    required this.today,
    required this.week,
    required this.month,
  });

  @override
  List<Object?> get props => [
    unitDiamonds,
    hostAmountPerUnit,
    today,
    week,
    month,
  ];
}

/// One window's figures: the diamonds counted toward units inside it, and the
/// units completed inside it with the dollars they paid.
class UnitTargetWindowEntity extends Equatable {
  final int diamonds;
  final int units;
  final String dollars;

  const UnitTargetWindowEntity({
    this.diamonds = 0,
    this.units = 0,
    this.dollars = '0',
  });

  @override
  List<Object?> get props => [diamonds, units, dollars];
}

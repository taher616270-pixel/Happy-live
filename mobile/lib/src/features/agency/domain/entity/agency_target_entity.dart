import 'package:equatable/equatable.dart';

/// A single agency target level. Used both as the host-reports `current_target`
/// (the highest level the host has reached this month, [achieved] unset) and as
/// each row of the `agencies/all-targets` roster (every level, [achieved]
/// telling whether the host has met it). Carries only the public requirement
/// figures — never the admin-only conversion rate or host share.
class AgencyTargetEntity extends Equatable {
  final int? level;
  final String? diamonds;
  final num? dollarValue;
  final int? hours;
  final int? days;
  final int? moment;
  final int? reel;
  final bool achieved;

  /// Only populated for `next_target`: diamonds still needed to reach this tier.
  final num? remainingDiamonds;

  const AgencyTargetEntity({
    this.level,
    this.diamonds,
    this.dollarValue,
    this.hours,
    this.days,
    this.moment,
    this.reel,
    this.achieved = false,
    this.remainingDiamonds,
  });

  @override
  List<Object?> get props => [
        level,
        diamonds,
        dollarValue,
        hours,
        days,
        moment,
        reel,
        achieved,
        remainingDiamonds,
      ];
}

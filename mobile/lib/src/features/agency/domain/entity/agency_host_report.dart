import 'package:equatable/equatable.dart';
import 'package:general/src/features/agency/domain/entity/agency_target_entity.dart';

class AgencyHostReportEntity extends Equatable {
  final UserSalaryEntity? userSalary;
  final dynamic requestLeaveAgency;
  final String? diamonds;
  final String? liveMinutes;
  final String? activeDays;
  final List<DalyReportsEntity>? dalyReports;

  /// Whether the host is eligible to submit a leave-agency request at all
  /// (backend gate: e.g. owners can't leave their own agency).
  final bool? hostCanLeaveAgency;

  /// Monthly day-range window during which leaving the agency is allowed.
  final AgencyWindowEntity? leaveWindow;

  /// Monthly day-range window during which salary withdrawal is allowed.
  final AgencyWindowEntity? withdrawWindow;

  /// Minimum amount (USD) required to withdraw to a shipping agent.
  final int? minWithdrawShipping;

  /// The highest target level the host has reached this month, with its public
  /// requirement figures (diamonds / dollars / hours / days / moments / reels).
  /// Replaces the old admin-only conversion-rate + host-share pair.
  final AgencyTargetEntity? currentTarget;

  /// The next tier the host hasn't locked yet (carries [remainingDiamonds]),
  /// plus whether the current tier is already achieved — drives the "keep
  /// going" prompt on the host-center card.
  final AgencyTargetEntity? nextTarget;
  final bool? isCurrentAchieved;
  final int? achievedDiamonds;

  /// The host's achievement rate this month (100 = 100%).
  final double? percentageAchieved;

  /// Which window the target above is scored over, raw from the server:
  /// daily / weekly / fifteen_days / monthly. The server never sends
  /// translated text - the label is looked up here so it follows the
  /// language the user picked, not the one the request happened to carry.
  final String? targetPeriod;

  /// Exact start / end instants of the CURRENT target window, as sent by the
  /// server (ISO-8601). [periodEnd] is what the host-center countdown ticks
  /// down to; both are null on an older server, and every widget that reads
  /// them must degrade instead of guessing a window client-side (the device
  /// clock's timezone is not the agency's).
  final DateTime? periodStart;
  final DateTime? periodEnd;

  /// The figures scored INSIDE the current window (as opposed to [diamonds] /
  /// [liveMinutes] / [userSalary], which stay month-to-date for the daily
  /// breakdown table). Null on an older server -> callers fall back to the
  /// monthly values.
  final String? windowDiamonds;
  final String? windowLiveMinutes;
  final dynamic windowSalary;

  /// Which target system the app runs on, raw from the server: `tiered` or
  /// `unit`. Null on a server that predates the unit card.
  final String? targetSystem;

  /// The unit card's figures as the server sent them, drawn by the targets add-on's card (the agency feature does not read them);
  /// present only when [targetSystem] is `unit`.
  final Map<String, dynamic>? unitTarget;

  /// The unit card replaces the tier card only when the server says so AND
  /// sent its figures - anything else (an older server, `tiered`, a missing
  /// block) keeps the screen exactly as it has always been.
  bool get isUnitSystem => targetSystem == 'unit' && unitTarget != null;

  const AgencyHostReportEntity({
    required this.userSalary,
    required this.requestLeaveAgency,
    required this.diamonds,
    required this.liveMinutes,
    required this.activeDays,
    required this.dalyReports,
    this.hostCanLeaveAgency,
    this.leaveWindow,
    this.withdrawWindow,
    this.minWithdrawShipping,
    this.currentTarget,
    this.nextTarget,
    this.isCurrentAchieved,
    this.achievedDiamonds,
    this.percentageAchieved,
    this.targetPeriod,
    this.periodStart,
    this.periodEnd,
    this.windowDiamonds,
    this.windowLiveMinutes,
    this.windowSalary,
    this.targetSystem,
    this.unitTarget,
  });

  AgencyHostReportEntity copyWith({
    UserSalaryEntity? userSalary,
    dynamic requestLeaveAgency,
    String? diamonds,
    String? liveMinutes,
    String? activeDays,
    List<DalyReportsEntity>? dalyReports,
    bool? hostCanLeaveAgency,
    AgencyWindowEntity? leaveWindow,
    AgencyWindowEntity? withdrawWindow,
    int? minWithdrawShipping,
    AgencyTargetEntity? currentTarget,
    AgencyTargetEntity? nextTarget,
    bool? isCurrentAchieved,
    int? achievedDiamonds,
    double? percentageAchieved,
    String? targetPeriod,
    DateTime? periodStart,
    DateTime? periodEnd,
    String? windowDiamonds,
    String? windowLiveMinutes,
    dynamic windowSalary,
    String? targetSystem,
    Map<String, dynamic>? unitTarget,
  }) {
    return AgencyHostReportEntity(
      userSalary: userSalary ?? this.userSalary,
      requestLeaveAgency: requestLeaveAgency ?? this.requestLeaveAgency,
      diamonds: diamonds ?? this.diamonds,
      liveMinutes: liveMinutes ?? this.liveMinutes,
      activeDays: activeDays ?? this.activeDays,
      dalyReports: dalyReports ?? this.dalyReports,
      hostCanLeaveAgency: hostCanLeaveAgency ?? this.hostCanLeaveAgency,
      leaveWindow: leaveWindow ?? this.leaveWindow,
      withdrawWindow: withdrawWindow ?? this.withdrawWindow,
      minWithdrawShipping: minWithdrawShipping ?? this.minWithdrawShipping,
      currentTarget: currentTarget ?? this.currentTarget,
      nextTarget: nextTarget ?? this.nextTarget,
      isCurrentAchieved: isCurrentAchieved ?? this.isCurrentAchieved,
      achievedDiamonds: achievedDiamonds ?? this.achievedDiamonds,
      percentageAchieved: percentageAchieved ?? this.percentageAchieved,
      targetPeriod: targetPeriod ?? this.targetPeriod,
      periodStart: periodStart ?? this.periodStart,
      periodEnd: periodEnd ?? this.periodEnd,
      windowDiamonds: windowDiamonds ?? this.windowDiamonds,
      windowLiveMinutes: windowLiveMinutes ?? this.windowLiveMinutes,
      windowSalary: windowSalary ?? this.windowSalary,
      targetSystem: targetSystem ?? this.targetSystem,
      unitTarget: unitTarget ?? this.unitTarget,
    );
  }

  @override
  List<Object?> get props => [
        userSalary,
        requestLeaveAgency,
        diamonds,
        liveMinutes,
        activeDays,
        dalyReports,
        hostCanLeaveAgency,
        leaveWindow,
        withdrawWindow,
        minWithdrawShipping,
        currentTarget,
        nextTarget,
        isCurrentAchieved,
        achievedDiamonds,
        percentageAchieved,
        targetPeriod,
        periodStart,
        periodEnd,
        windowDiamonds,
        windowLiveMinutes,
        windowSalary,
        targetSystem,
        unitTarget,
      ];
}

/// A monthly day-range gate returned by the backend for time-limited actions
/// (leaving the agency, withdrawing salary). [open] tells whether the action is
/// currently allowed; [from]/[to] are the days of the month it opens/closes.
/// Defaults to [open] = true so a missing window never blocks the user.
class AgencyWindowEntity extends Equatable {
  final bool open;
  final int? from;
  final int? to;

  const AgencyWindowEntity({
    this.open = true,
    this.from,
    this.to,
  });

  @override
  List<Object?> get props => [open, from, to];
}


class DalyReportsEntity extends Equatable {
  final String? day;
  final int? liveMinutes;
  final String? liveMinutesFormatted;
  final String? diamonds;
  final bool? isActiveDay;

  const DalyReportsEntity({
    required this.day,
    required this.liveMinutes,
    required this.liveMinutesFormatted,
    required this.diamonds,
    required this.isActiveDay,
  });

  @override
  List<Object?> get props => [day, liveMinutes, diamonds, isActiveDay];
}

class UserSalaryEntity extends Equatable {
  final dynamic cutAmount;
  final dynamic salary;

  const UserSalaryEntity({
    required this.cutAmount,
    required this.salary,
  });

  UserSalaryEntity copyWith({
    int? cutAmount,
    int? salary,
  }) {
    return UserSalaryEntity(
      cutAmount: cutAmount ?? this.cutAmount,
      salary: salary ?? this.salary,
    );
  }

  @override
  List<Object?> get props => [cutAmount, salary];
}

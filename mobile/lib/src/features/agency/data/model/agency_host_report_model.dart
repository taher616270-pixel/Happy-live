import 'package:general/src/features/agency/agency.dart';
import 'package:general/src/features/agency/data/model/agency_target_model.dart';

import 'package:general/src/core/index.dart';

class AgencyHostReportModel extends AgencyHostReportEntity {
  const AgencyHostReportModel({
     super.userSalary,
     super.requestLeaveAgency,
     super.diamonds,
     super.liveMinutes,
     super.activeDays,
     super.dalyReports,
     super.hostCanLeaveAgency,
     super.leaveWindow,
     super.withdrawWindow,
     super.minWithdrawShipping,
     super.currentTarget,
     super.nextTarget,
     super.isCurrentAchieved,
     super.achievedDiamonds,
     super.percentageAchieved,
     super.targetPeriod,
     super.periodStart,
     super.periodEnd,
     super.windowDiamonds,
     super.windowLiveMinutes,
     super.windowSalary,
     super.targetSystem,
     super.unitTarget,
  });

  factory AgencyHostReportModel.fromJson(dynamic json) {
    return AgencyHostReportModel(
      userSalary: json['user_salary'] is Map<String, dynamic> ? UserSalaryModel.fromJson(json['user_salary']) : null,
      requestLeaveAgency: parseValue<dynamic>(json['request_leave_agency'],''),
      diamonds: diamondsFigure(json, 'diamonds') ?? '',
      liveMinutes:parseValue<String>(json['live_minutes'],'') ,
      activeDays:parseValue<String>(json['active_days'],'') ,
      dalyReports: json['daly_reports'] is List
          ? List<DalyReportsModel>.from((json['daly_reports'] as List).whereType<Map<String, dynamic>>().map((v) => DalyReportsModel.fromJson(v)))
          : null,
      hostCanLeaveAgency: parseValue<bool>(json['host_can_leave_agency'], false),
      leaveWindow: json['leave_window'] is Map
          ? AgencyWindowModel.fromJson(json['leave_window'])
          : null,
      withdrawWindow: json['withdraw_window'] is Map
          ? AgencyWindowModel.fromJson(json['withdraw_window'])
          : null,
      minWithdrawShipping: json['min_withdraw_shipping'] == null
          ? null
          : parseValue<int>(json['min_withdraw_shipping'], 0),
      currentTarget: json['current_target'] is Map
          ? AgencyTargetModel.fromJson(json['current_target'])
          : null,
      nextTarget: json['next_target'] is Map
          ? AgencyTargetModel.fromJson(json['next_target'])
          : null,
      isCurrentAchieved: parseValue<bool>(json['is_current_achieved'], false),
      achievedDiamonds: json['achieved_diamonds'] == null
          ? null
          : parseValue<int>(json['achieved_diamonds'], 0),
      percentageAchieved: json['percentage_achieved'] == null
          ? null
          : parseValue<double>(json['percentage_achieved'], 0),
      // Raw key, not a translated string: an older server simply omits it
      // and the label falls away rather than showing a stray English word.
      targetPeriod: json['target_period'] == null
          ? null
          : parseValue<String>(json['target_period'], ''),
      periodStart: _parseInstant(json['period_start']),
      periodEnd: _parseInstant(json['period_end']),
      windowDiamonds: diamondsFigure(json, 'window_diamonds'),
      windowLiveMinutes: json['window_live_minutes'] == null
          ? null
          : parseValue<String>(json['window_live_minutes'], ''),
      windowSalary: json['window_salary'],
      // Both absent on an older server -> null -> the tier card, unchanged.
      targetSystem: json['target_system'] == null
          ? null
          : parseValue<String>(json['target_system'], ''),
      unitTarget: json['unit_target'] is Map
          ? Map<String, dynamic>.from(json['unit_target'] as Map)
          : null,
    );
  }

  /// ISO-8601 instant -> local [DateTime]. Anything unparsable (older server,
  /// empty string, a date-only value the backend changed its mind about)
  /// yields null so the UI hides the countdown instead of showing a wrong
  /// number. Values without an offset are read as local time, which is what
  /// the server sends for the agency's own timezone.
  static DateTime? _parseInstant(dynamic value) {
    if (value is! String || value.trim().isEmpty) return null;
    return DateTime.tryParse(value.trim())?.toLocal();
  }

}

/// A diamond figure of the host report: the whole number the server ships next to its shortened text (`<key>_raw`, agencies
/// 1.8.14), or, from an older server without it, the text itself ("400.1K"). Both are written by agencyFigure: the number
/// through AppNum (cut), the text as it came.
String? diamondsFigure(dynamic json, String key) {
  final whole = AppNum.toInt64OrNull(json['${key}_raw']);
  if (whole != null) return whole.toString();
  return json[key] == null ? null : parseValue<String>(json[key], '');
}

class AgencyWindowModel extends AgencyWindowEntity {
  const AgencyWindowModel({
    super.open,
    super.from,
    super.to,
  });

  factory AgencyWindowModel.fromJson(dynamic json) {
    if (json is! Map) return const AgencyWindowModel();
    return AgencyWindowModel(
      open: parseValue<bool>(json['open'], true),
      from: json['from'] == null ? null : parseValue<int>(json['from'], 0),
      to: json['to'] == null ? null : parseValue<int>(json['to'], 0),
    );
  }
}

class DalyReportsModel extends DalyReportsEntity {
  const DalyReportsModel({
    required super.day,
    required super.liveMinutes,
    required super.liveMinutesFormatted,
    required super.diamonds,
    required super.isActiveDay,
  });

  factory DalyReportsModel.fromJson(dynamic json) {
    return DalyReportsModel(
      day:parseValue<String>(json['day'],'') ,
      liveMinutes:parseValue<int>( json['live_minutes'],0),
      liveMinutesFormatted: parseValue<String>(json['live_minutes_formatted'],''),
      diamonds: diamondsFigure(json, 'diamonds') ?? '',
      isActiveDay: parseValue<bool>(json['is_active_day'], false),
    );
  }

}

class UserSalaryModel extends UserSalaryEntity {
  const UserSalaryModel({
    required super.cutAmount,
    required super.salary,
  });

  factory UserSalaryModel.fromJson(dynamic json) {
    return UserSalaryModel(
      cutAmount: parseValue<dynamic>(json['cut_amount'],0),
      salary:parseValue<dynamic>( json['salary'],0),
    );
  }


}
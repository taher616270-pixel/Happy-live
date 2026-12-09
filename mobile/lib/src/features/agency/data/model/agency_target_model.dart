import 'package:general/src/features/agency/domain/entity/agency_target_entity.dart';

import 'package:general/src/core/index.dart';

class AgencyTargetModel extends AgencyTargetEntity {
  const AgencyTargetModel({
    super.level,
    super.diamonds,
    super.dollarValue,
    super.hours,
    super.days,
    super.moment,
    super.reel,
    super.achieved,
    super.remainingDiamonds,
  });

  factory AgencyTargetModel.fromJson(dynamic json) {
    if (json is! Map) return const AgencyTargetModel();
    return AgencyTargetModel(
      level: parseValue<int>(json['level'], 0),
      diamonds: parseValue<String>(json['diamonds'], ''),
      dollarValue: parseValue<double>(json['dollar_value'], 0),
      hours: parseValue<int>(json['hours'], 0),
      days: parseValue<int>(json['days'], 0),
      moment: parseValue<int>(json['moment'], 0),
      reel: parseValue<int>(json['reel'], 0),
      achieved: parseValue<bool>(json['achieved'], false),
      remainingDiamonds: parseValue<int>(json['remaining_diamonds'], 0),
    );
  }
}

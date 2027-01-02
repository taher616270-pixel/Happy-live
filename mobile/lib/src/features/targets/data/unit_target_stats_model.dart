import 'package:general/src/core/index.dart';
import 'package:general/src/features/targets/domain/unit_target_stats_entity.dart';

class UnitTargetStatsModel extends UnitTargetStatsEntity {
  const UnitTargetStatsModel({
    required super.unitDiamonds,
    required super.hostAmountPerUnit,
    required super.today,
    required super.week,
    required super.month,
  });

  /// Null for anything but an object - the tiered system sends `null`, and an
  /// older server sends nothing at all.
  static UnitTargetStatsModel? fromJson(dynamic json) {
    if (json is! Map) return null;
    final stats = json['stats'] is Map ? json['stats'] as Map : const {};
    return UnitTargetStatsModel(
      unitDiamonds: parseValue<int>(json['unit_diamonds'], 0),
      hostAmountPerUnit: parseValue<String>(json['host_amount_per_unit'], '0'),
      today: UnitTargetWindowModel.fromJson(stats['today']),
      week: UnitTargetWindowModel.fromJson(stats['week']),
      month: UnitTargetWindowModel.fromJson(stats['month']),
    );
  }
}

class UnitTargetWindowModel extends UnitTargetWindowEntity {
  const UnitTargetWindowModel({super.diamonds, super.units, super.dollars});

  factory UnitTargetWindowModel.fromJson(dynamic json) {
    if (json is! Map) return const UnitTargetWindowModel();
    return UnitTargetWindowModel(
      diamonds: parseValue<int>(json['diamonds'], 0),
      units: parseValue<int>(json['units'], 0),
      dollars: parseValue<String>(json['dollars'], '0'),
    );
  }
}

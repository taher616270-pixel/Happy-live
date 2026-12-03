import 'package:general/src/core/index.dart';
import 'package:general/src/features/levels/domain/charge_level_entity.dart';

class ChargeLevelModel extends ChargeLevelEntity {
  const ChargeLevelModel({
    super.currentLevel,
    super.currentExp,
    super.nextLevel,
    super.remaining,
    super.progress,
    super.expCharge,
  });

  factory ChargeLevelModel.fromJson(Map<String, dynamic> map) {
    return ChargeLevelModel(
      currentLevel: parseValue<int>(map['current_level'], 0),
      currentExp: parseValue<int>(map['current_exp'], 0),
      nextLevel: parseValue<int>(map['next_level'], 0),
      remaining: parseValue<dynamic>(map['remaining'], null),
      progress: parseValue<num>(map['progress'], 0),
      expCharge: parseValue<num?>(num.tryParse('${map['exp_charge'] ?? ''}'), null),
    );
  }
}

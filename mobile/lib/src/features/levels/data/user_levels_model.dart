import 'package:general/src/features/levels/data/level_model.dart';
import 'package:general/src/features/levels/data/charge_level_model.dart';
import 'package:general/src/features/levels/domain/user_levels_entity.dart';


class UserLevelsModel extends UserLevelsEntity {
  const UserLevelsModel({
    super.level,
    super.chargeLevel,
  });

  factory UserLevelsModel.fromJson(Map<String, dynamic> json) =>
      UserLevelsModel(
        chargeLevel: json["charge_level"] is Map<String, dynamic>
            ? ChargeLevelModel.fromJson(json["charge_level"])
            : null,
        level: json["gift_level"] is Map<String, dynamic>
            ? LevelModel.fromJson(json["gift_level"])
            : null,
      );
}

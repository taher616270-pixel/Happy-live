import 'package:general/src/features/levels/domain/level_entity.dart';
import 'package:equatable/equatable.dart';
import 'package:general/src/features/levels/domain/charge_level_entity.dart';


class UserLevelsEntity extends Equatable {
  final LevelEntity? level;
  final ChargeLevelEntity? chargeLevel;

  const UserLevelsEntity({
    this.chargeLevel,
    this.level,
  });

  @override
  List<Object?> get props => [level, chargeLevel];
}


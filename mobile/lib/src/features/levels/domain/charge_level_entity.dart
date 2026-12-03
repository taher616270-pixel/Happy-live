import 'package:equatable/equatable.dart';

import 'package:general/src/core/index.dart';

class ChargeLevelEntity extends Equatable {
  final int? currentLevel;
  final int? currentExp;
  final int? nextLevel;
  final num? remaining;
  final num? progress;
  final num? expCharge;

  const ChargeLevelEntity({
    this.currentLevel,
    this.currentExp,
    this.nextLevel,
    this.remaining,
    this.progress,
    this.expCharge,
  });

  @override
  List<Object?> get props => [
        currentLevel,
        currentExp,
        nextLevel,
        remaining,
        progress,
        expCharge,
      ];
}


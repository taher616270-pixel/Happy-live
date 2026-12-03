import 'package:equatable/equatable.dart';

class LevelBadgesEntity extends Equatable {
  final int? minlevel;
  final int? maxlevel;
  final String? badge;

  const LevelBadgesEntity(
      { this.minlevel,
       this.maxlevel,
       this.badge,
       });

  @override
  // 
  List<Object?> get props => [minlevel,maxlevel,badge];
}

class BadgesEntity extends Equatable {
  final List <LevelBadgesEntity> sender;
  final List <LevelBadgesEntity> reciver;
  final List <LevelBadgesEntity> charge;

  const BadgesEntity(
      {
        this.sender= const [],
        this.reciver=const [],
        this.charge=const [],

      });

  @override
  List<Object?> get props => [sender,reciver,charge];
}
import 'package:equatable/equatable.dart';

abstract class LevelsEvent extends Equatable {
  const LevelsEvent();

  @override
  List<Object> get props => [];
}

class GetLevelsBadges extends LevelsEvent {
  const GetLevelsBadges();
}

class GetUserLevels extends LevelsEvent {}


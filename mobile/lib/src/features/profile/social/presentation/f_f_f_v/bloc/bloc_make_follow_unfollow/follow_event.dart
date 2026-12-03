import 'package:equatable/equatable.dart';
import 'package:general/src/core/entities/user_entity.dart';


abstract class BaseFollowEvent extends Equatable {
  const BaseFollowEvent();

  @override
  List<Object> get props => [];
}

class FollowEvent extends BaseFollowEvent {
  final UserEntity userEntity;

  const FollowEvent({required this.userEntity});
}

class UnFollowEvent extends BaseFollowEvent {
  final String userId;

  const UnFollowEvent({required this.userId});
}

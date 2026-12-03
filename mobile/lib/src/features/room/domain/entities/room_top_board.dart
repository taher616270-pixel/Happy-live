import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/domain/entities/room_top_user.dart';

class RoomTopBoard extends Equatable {
  final RoomTopUser userEntity;
  final List<RoomTopUser> usersEntity;
  final List<RoomTopUser> otherUsersEntity;

  const RoomTopBoard({
    required this.userEntity,
    required this.usersEntity,
    required this.otherUsersEntity,
  });

  @override
  List<Object?> get props => [userEntity, otherUsersEntity, usersEntity];
}

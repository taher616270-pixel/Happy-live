import 'package:flutter/widgets.dart';
import 'package:general/src/features/room/engine/models/enter_room_model.dart';
import 'package:general/src/features/room/engine/room_user_profile.dart';
import 'package:general/src/features/room/presentation/component/profile/component/utd_role_helper.dart';
import 'package:general/src/features/room/presentation/component/profile/user_room_profile.dart';

/// The room's person panel and role change, handed to the other features
/// (the live broadcast shows the same panel) through [RoomUserProfilePort].
typedef RoleChanger = Future<void> Function({
  required String id,
  required String name,
  required String role,
});

class RoomUserProfilesImpl implements RoomUserProfiles {
  const RoomUserProfilesImpl({this.roleChanger = changeUserRole});

  final RoleChanger roleChanger;

  @override
  Widget profile({required String userId, required EnterRoomModel roomData}) =>
      UserRoomProfile(userId: userId, roomData: roomData);

  @override
  Future<void> changeRole({
    required String id,
    required String name,
    required String role,
  }) =>
      roleChanger(id: id, name: name, role: role);
}

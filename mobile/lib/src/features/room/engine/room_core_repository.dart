import 'package:general/src/features/room/engine/models/background_model.dart';
import 'package:general/src/features/room/engine/models/enter_room_model.dart';
import 'package:general/src/core/entities/user_entity.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/room_params.dart';

/// The calls of the room that the audio room and the live broadcast both
/// make: entering, the background list, the password and the comment lock. The audio room's repository implements it; the use
/// cases and blocs of room_core ask only this.
abstract interface class RoomCoreRepository {
  ResultFuture<BaseResponse<EnterRoomModel>> enterRoom(
    EnterRoomParameter parameter,
  );

  ResultFuture<BaseResponse<List<UserEntity>>> fetchUsersData({
    required List<String> userIds,
  });

  ResultFuture<String> lockComments(LockCommentsParameter parameter);

  ResultFuture<String> unLockComments(LockCommentsParameter parameter);

  ResultFuture<String> removePassRoom(String roomId);
}

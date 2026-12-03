import 'package:flutter/widgets.dart';
import 'package:general/src/components/utd_stream/user_in_room_model.dart';
import 'package:general/src/features/room/room_scene.dart';
import 'package:general/src/features/room/room_user_row.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/presentation/component/room_header/room_information/user_row_widget.dart';

/// One person as a row of the audio room's lists: the user is in the scene's
/// extras ([roomUserRowUserExtra]).
Widget roomUserRow(BuildContext context, RoomSceneContext scene) {
  final user = scene.extras[roomUserRowUserExtra] as UserInRoomModel? ??
      const UserInRoomModel();
  return UserRowWidget(
    isAdmin: false,
    canClick: false,
    ownerId: scene.roomId,
    frame: user.frame ?? '',
    frameType: user.frameType ?? '',
    vip: user.vipImage ?? '',
    image: user.image ?? '',
    name: user.name ?? '',
    id: user.id.toString(),
    gender: user.gender ?? 1,
    senderImage: user.senderLevelImage ?? '',
    receiverImage: user.receiverLevelImage ?? '',
    age: user.age ?? 0,
    uid: user.uid ?? '',
    // int.parse on a bad colour from the panel threw and broke the whole
    // mention sheet; safeHexColor returns null instead.
    coloredName: Methods.safeHexColor(user.vipColorName) ?? ColorManager.black,
    imageColorEntity: user.imageColorEntity,
    specialId: user.specialId,
    idImage: user.idImage ?? '',
  );
}

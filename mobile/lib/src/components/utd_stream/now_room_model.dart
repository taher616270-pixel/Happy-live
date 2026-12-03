import 'package:general/src/core/index.dart';
import 'package:general/src/components/utd_stream/now_room_entity.dart';

class NowRoomModel extends NowRoomEntity {
  const NowRoomModel({
    super.isnInRoom,
    super.uid,
    super.roomStatus,
    super.id,
    super.roomName,
    super.roomCover,
    super.roomBackground,
    super.mode,
    super.giftPrice,
  });

  factory NowRoomModel.fromJson(Map<String, dynamic> json) {
    return NowRoomModel(
      isnInRoom: parseValue<bool>(json['is_in_room'], false),
      uid: parseValue<int>(json['uid'], 0),
      roomStatus: parseValue<bool>(json['password_status'], false),
      id: parseValue<int>(json['id'], 0),
      roomName: parseValue<String>(json['room_name'], ''),
      roomCover: parseValue<String>(json['room_cover'], ''),
      roomBackground: parseValue<String>(json['room_background'], ''),
      mode: parseValue<String>(json['mode'], '').toString(),
      giftPrice: parseValue<String>(json['giftPrice'], ''),
    );
  }
}

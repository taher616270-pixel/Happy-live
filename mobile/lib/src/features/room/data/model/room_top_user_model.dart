import 'package:general/src/components/utd_stream/my_room_model.dart';
import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/features/room/room_top_standing.dart';
import 'package:general/src/features/room/domain/entities/room_top_user.dart';

import 'package:general/src/core/utils/methods.dart';
import 'package:general/src/core/model/my_data_model.dart';

class RoomTopUserModel extends RoomTopUser {
  const RoomTopUserModel(
      {super.standing = const RoomTopStanding(),
      super.userId,
      super.colorName,
      super.flag,
      super.avatar,
      super.dataAchievement,
      super.senderLevel,
      super.receiverLevel,
      super.name,
      super.extras,
      super.userType,
      super.senderImage,
      super.gender,
      super.receiverImage,
      super.roomEntity});

  /// [isSelfCard] marks the board's `user` object. That payload carries the
  /// reader's own rank/score/gap but not an `is_me` flag - it does not need
  /// one on the wire, since the server built it for the requester. The flag is
  /// what lets the UI say "not ranked yet" instead of rendering nothing.
  factory RoomTopUserModel.fromJson(
    Map<String, dynamic> jsonData, {
    bool isSelfCard = false,
  }) {
    return RoomTopUserModel(
      standing: RoomTopStanding.fromJson(jsonData)
          .copyWith(isMe: isSelfCard ? true : null),
      userId: parseValue<int>(jsonData['user_id'], 0),
      avatar: (jsonData['avatar'] == null || jsonData['avatar'] == "")
          ? "tic_logo.jpg"
          : parseValue<String>(jsonData['avatar'], "tic_logo.jpg"),
      name: parseValue<String>(jsonData['name'], ""),
      extras: UserExtras.none.merge(jsonData, const <String>{}),
      senderImage: parseValue<String>(jsonData['sender_level_img'], ""),
      flag: jsonData['country'] != null
          ? parseValue<String>(jsonData['country']['flag'], '')
          : '',
      gender: parseValue<String>(jsonData['gender'], ''),
      receiverImage: parseValue<String>(jsonData['receiver_level_img'], ''),
      receiverLevel: parseValue<int>(jsonData['receiver_level'], 0),
      senderLevel: parseValue<int>(jsonData['sender_level'], 0),
      userType: parseValue<int>(jsonData['type_user'], 0),
      colorName: parseValue<String>(jsonData['color_name'], ''),
      dataAchievement: jsonData['achievement_images'] != null
          ? List<RoomTopAchievementModel>.from(jsonData['achievement_images']
              .map((x) => RoomTopAchievementModel.fromJason(x)))
          : null,
      roomEntity: jsonData["room"] != null
          ? MyRoomModel.fromJson(jsonData["room"])
          : null,
    );
  }
}

class RoomTopAchievementModel extends RoomTopAchievement {
  const RoomTopAchievementModel({super.image});

  factory RoomTopAchievementModel.fromJason(Map<String, dynamic> jason) {
    return RoomTopAchievementModel(image: parseValue<String>(jason['image'], ''));
  }
}

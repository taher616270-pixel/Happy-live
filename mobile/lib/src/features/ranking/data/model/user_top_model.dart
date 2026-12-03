import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/features/ranking/domain/rank_standing.dart';
import 'package:general/src/features/ranking/domain/entities/user_top_entity.dart';

import 'package:general/src/core/utils/methods.dart';

class UserTopModel extends UserTopEntity {
  const UserTopModel({
    super.standing = const RankStanding(),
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
  });

  /// [isSelfCard] marks the board's `user` object. That payload carries the
  /// reader's own rank/score/gap but not an `is_me` flag - it does not need
  /// one on the wire, since the server built it for the requester. The flag is
  /// what lets the UI say "not ranked yet" instead of rendering nothing.
  factory UserTopModel.fromJson(
    Map<String, dynamic> jsonData, {
    bool isSelfCard = false,
  }) {
    return UserTopModel(
      standing: RankStanding.fromJson(
        jsonData,
      ).copyWith(isMe: isSelfCard ? true : null),
      userId: parseValue<int>(jsonData['user_id'], 0),
      avatar:
          (jsonData['avatar'] == null || jsonData['avatar'] == "")
              ? "tic_logo.jpg"
              : parseValue<String>(jsonData['avatar'], "tic_logo.jpg"),
      name: parseValue<String>(jsonData['name'], ""),
      extras: UserExtras.none.merge(jsonData, const <String>{}),
      senderImage: parseValue<String>(jsonData['sender_level_img'], ""),
      flag:
          jsonData['country'] != null
              ? parseValue<String>(jsonData['country']['flag'], '')
              : '',
      gender: parseValue<String>(jsonData['gender'], ''),
      receiverImage: parseValue<String>(jsonData['receiver_level_img'], ''),
      receiverLevel: parseValue<int>(jsonData['receiver_level'], 0),
      senderLevel: parseValue<int>(jsonData['sender_level'], 0),
      userType: parseValue<int>(jsonData['type_user'], 0),
      colorName: parseValue<String>(jsonData['color_name'], ''),
      dataAchievement:
          jsonData['achievement_images'] != null
              ? List<DataAchievement>.from(
                jsonData['achievement_images'].map(
                  (x) => DataAchievement.fromJason(x),
                ),
              )
              : null,
    );
  }
}

class DataAchievement extends AchievementDataEntity {
  const DataAchievement({super.image});

  factory DataAchievement.fromJason(Map<String, dynamic> jason) {
    return DataAchievement(image: parseValue<String>(jason['image'], ''));
  }
}

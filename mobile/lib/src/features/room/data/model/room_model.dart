import 'package:general/src/components/id_look/id_look_model.dart';
import 'package:general/src/features/room/room_slots.dart';
import 'package:general/src/features/room/domain/entities/room_entity.dart';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/data/model/room_parts_model.dart';

class RoomModel extends RoomEntity {
  const RoomModel({
    super.id,
    super.roomId,
    super.type,
    super.name,
    super.visitorsCount,
    super.cover,
    super.isBoxLucky,
    super.isHot,
    super.isPK,
    super.isPopular,
    super.roomDescription,
    super.isRecommended,
    super.ownerId,
    super.country,
    super.agency,
    super.lang,
    super.passwordStatus,
    super.game,
    super.mode,
    super.roomBackground,
    super.visitorsImages,
    super.giftPrice,
    super.uidOwnerRoom,
    super.achievementImages,
    super.ownerImageColor,
    super.ownerSpecialId,
    super.badges,
    super.isCountryHidden,
    super.streamType,
    super.isLive,
    super.ownerName,
    super.ownerImage,
    super.roomType,
    super.roomRule,
    super.roomLevelImage,
  });
  factory RoomModel.fromJson(Map<String, dynamic> map) {
    return RoomModel(
      badges: roomCardBadgeIds(map),
      roomBackground: parseValue<String>(map['room_background'], ''),
      id: parseValue<int>(map['id'], 0),
      roomId: parseValue<String>(map['room_id'], ''),
      name: (parseValue<String>(map['name'], '').isNotEmpty)
          ? parseValue<String>(map['name'], '')
          : parseValue<String>(map['room_name'], ''),
      type: map['type'] == null || (map['type'] as Map).isEmpty
          ? ''
          : map['type']['name'] ?? '',
      visitorsCount: parseValue<int>(map['visitors_count'], 0),
      cover: parseValue<String>(map['cover'], ''),
      isHot: parseValue<int>(map['is_hot'], 0),
      isPopular: parseValue<int>(map['is_popular'], 0),
      uidOwnerRoom: map['owner_uid'] == 0 || map['owner_uid'] == null
          ? ""
          : map['owner_uid'],
      passwordStatus: parseValue<bool>(map['password_status'], false),
      roomDescription: parseValue<String>(map['room_description'], ''),
      isRecommended: parseValue<int>(map['is_recommended'], 0),
      lang: parseValue<String>(map['lang'], ''),
      country: map['country'] is Map<String, dynamic>
          ? CountryRoomModel.fromJson(map['country'])
          : null,
      agency: map['agency'] is Map<String, dynamic>
          ? AgencyModel.fromJson(map['agency'])
          : null,
      game: map['game'] is Map<String, dynamic>
          ? GameModel.fromJson(map['game'])
          : null,
      ownerId: parseValue<int>(map['owner_id'], 0),
      mode: parseValue<String>(map['mode'].toString(), ''),
      isPK: parseValue<bool>(map['is_pk'], false),
      isBoxLucky: parseValue<bool>(map['have_luck_box'], false),
      isCountryHidden: parseValue<bool>(map['country_hidden'], false),
      achievementImages: parseValue<List<String>>(
          map['achievement_images']?.cast<String>(), []),
      visitorsImages: map['visitors_images'] != null
          ? (map['visitors_images'] as List<dynamic>?)
              ?.where((element) => element != null)
              .map((element) => element as String)
              .toList()
          : [],
      giftPrice: parseValue<String>(map["giftPrice"], ''),
      ownerSpecialId: parseValue<String>(map["owner_id_image"], ''),
      ownerImageColor: ImageColorModel.fromPayload(map, styleKey: 'owner_id_style', legacyKey: 'owner_image_color'),
      isLive: parseValue<bool>(map['is_live'], false),
      ownerName: parseValue<String>(map['owner_name'], ''),
      ownerImage: parseValue<String>(map['owner_image'], ''),
      streamType: parseValue<String>(map['stream_type'], ''),
      roomType: parseValue<String>(map['room_type'], ''),
      roomRule: parseValue<String>(map['room_rule'], ''),
      roomLevelImage: parseValue<String>(map['room_level_image'], ''),
    );
  }
}

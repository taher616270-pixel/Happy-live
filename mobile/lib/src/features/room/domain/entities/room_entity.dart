import 'package:general/src/components/id_look/id_look_entity.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/domain/entities/room_parts_entity.dart';
import 'package:general/src/core/entities/my_data_entity.dart';

class RoomEntity extends Equatable {
  final int? id;
  final String? roomId;
  final String? name;
  final int? visitorsCount;
  final String? cover;
  final String? roomBackground;
  final String? type;
  final int? isHot;
  final int? isPopular;
  final String? roomDescription;
  final int? isRecommended;
  final int? ownerId;
  final String? mode;
  final String? lang;
  final CountryRoomEntity? country;
  final AgencyEntity? agency;
  final GameEntity? game;
  final bool? passwordStatus;
  final bool? isPK;
  final bool? isBoxLucky;
  final List<String>? visitorsImages;
  final String? giftPrice;
  final String? uidOwnerRoom;
  final List<String>? achievementImages;
  final String? ownerSpecialId;
  final ImageColorEntity? ownerImageColor;
  final Set<String> badges;
  final bool? isCountryHidden;
  final String? streamType;
  final bool? isLive;
  final String? ownerName;
  final String? ownerImage;
  final String? roomType;
  final String? roomRule;
  final String? roomLevelImage;
  final String? luckyGiftCoins;

  const RoomEntity({
    this.id,
    this.roomId,
    this.type,
    this.name,
    this.visitorsCount,
    this.cover,
    this.isBoxLucky,
    this.isHot,
    this.isPK,
    this.isPopular,
    this.roomDescription,
    this.isRecommended,
    this.ownerId,
    this.country,
    this.lang,
    this.mode,
    this.roomBackground,
    this.passwordStatus,
    this.game,
    this.visitorsImages,
    this.giftPrice,
    this.uidOwnerRoom,
    this.achievementImages,
    this.ownerSpecialId,
    this.ownerImageColor,
    this.badges = const <String>{},
    this.isCountryHidden,
    this.streamType,
    this.isLive,
    this.ownerName,
    this.ownerImage,
    this.agency,
    this.roomType,
    this.roomRule,
    this.roomLevelImage,
    this.luckyGiftCoins,
  });

  /// A list item a home card is given: a room, or a map of its fields (a broadcast the live feature lists).
  static RoomEntity ofItem(Object item) =>
      item is RoomEntity ? item : RoomEntity.fromPlaceMap(Map<String, Object?>.from(item as Map));

  /// A room as another feature hands it over to enter it: plain values under the field names, no type of this feature (the
  /// `room.enter` place takes this map). Keys that are absent stay null.
  factory RoomEntity.fromPlaceMap(Map<String, Object?> m) => RoomEntity(
        id: m['id'] as int?,
        roomId: m['roomId'] as String?,
        type: m['type'] as String?,
        name: m['name'] as String?,
        visitorsCount: m['visitorsCount'] as int?,
        cover: m['cover'] as String?,
        isBoxLucky: m['isBoxLucky'] as bool?,
        isHot: m['isHot'] as int?,
        isPK: m['isPK'] as bool?,
        isPopular: m['isPopular'] as int?,
        roomDescription: m['roomDescription'] as String?,
        isRecommended: m['isRecommended'] as int?,
        ownerId: m['ownerId'] as int?,
        country: m['country'] as CountryRoomEntity?,
        lang: m['lang'] as String?,
        mode: m['mode'] as String?,
        roomBackground: m['roomBackground'] as String?,
        passwordStatus: m['passwordStatus'] as bool?,
        game: m['game'] as GameEntity?,
        visitorsImages: (m['visitorsImages'] as List?)?.cast<String>(),
        giftPrice: m['giftPrice'] as String?,
        uidOwnerRoom: m['uidOwnerRoom'] as String?,
        achievementImages: (m['achievementImages'] as List?)?.cast<String>(),
        ownerSpecialId: m['ownerSpecialId'] as String?,
        ownerImageColor: m['ownerImageColor'] as ImageColorEntity?,
        badges: (m['badges'] as Set?)?.cast<String>() ?? const <String>{},
        isCountryHidden: m['isCountryHidden'] as bool?,
        streamType: m['streamType'] as String?,
        isLive: m['isLive'] as bool?,
        ownerName: m['ownerName'] as String?,
        ownerImage: m['ownerImage'] as String?,
        agency: m['agency'] as AgencyEntity?,
        roomType: m['roomType'] as String?,
        roomRule: m['roomRule'] as String?,
        roomLevelImage: m['roomLevelImage'] as String?,
        luckyGiftCoins: m['luckyGiftCoins'] as String?,
      );

  /// What the country flag place of the user-country add-on needs, as plain values (the owner's country).
  Map<String, Object?> get countryFlagArgs => {
        'ownerId': ownerId,
        'countryId': country?.id,
        'name': country?.name,
        'iso': country?.iso,
        'photo': country?.flag,
        'hidden': isCountryHidden == true,
      };

  @override
  List<Object?> get props => [
        id,
        roomId,
        name,
        visitorsCount,
        cover,
        type,
        isHot,
        isPopular,
        roomDescription,
        isRecommended,
        ownerId,
        lang,
        mode,
        country,
        passwordStatus,
        isPK,
        isBoxLucky,
        game,
        roomBackground,
        visitorsImages,
        giftPrice,
        uidOwnerRoom,
        achievementImages,
        ownerSpecialId,
        ownerImageColor,
        badges,
        isCountryHidden,
        streamType,
        isLive,
        ownerImage,
        agency,
        ownerName,
        roomType,
        roomRule,
        roomLevelImage,
        luckyGiftCoins,
      ];
}

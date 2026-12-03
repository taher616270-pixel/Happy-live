import 'package:equatable/equatable.dart';
import 'package:general/src/core/utils/methods.dart';

class MyRoomsModel extends Equatable {
  final MyRoom? audio;
  final MyRoom? live;

  const MyRoomsModel({this.audio, this.live});

  factory MyRoomsModel.fromJson(Map<String, dynamic> json) {
    return MyRoomsModel(
      audio: _roomOrNull(json['audio']),
      live: _roomOrNull(json['live']),
    );
  }

  /// The backend returns `{}` (not null) for a room type the user doesn't own.
  /// Parsing `{}` produced a phantom room with id=0, which the start-show hub
  /// then "entered" — enter_room 422s on room_id 0 and the live session runs
  /// detached from the backend (no gifts model, never listed in live-rooms).
  static MyRoom? _roomOrNull(dynamic json) {
    if (json is! Map<String, dynamic>) return null;
    if (json['id'] == null) return null;
    return MyRoom.fromJson(json);
  }

  @override
  List<Object?> get props => [audio, live];
}

class MyRoom extends Equatable {
  final int id;
  final int ownerId;
  final String ownerUid;
  final String ownerName;
  final String ownerImage;
  final String roomId;
  final String ownerSpecialId;
  final OwnerImageColorModel? ownerImageColor;
  final String name;
  final int mode;
  final int visitorsCount;
  final String cover;
  final int isHot;
  final String session;
  final String giftPrice;
  final int isPopular;
  final String roomStatus;
  final bool passwordStatus;
  final String roomDescription;
  final String? maxAdmin;
  final int isRecommended;
  final String lang;
  final bool isPk;
  final bool isParty;
  final String roomBackground;
  final String streamType;
  final bool isLive;
  final List<String> visitorsImages;
  final String roomLevelImage;

  const MyRoom({
    required this.id,
    required this.ownerId,
    required this.ownerUid,
    required this.ownerName,
    required this.ownerImage,
    required this.roomId,
    required this.ownerSpecialId,
    required this.ownerImageColor,
    required this.name,
    required this.mode,
    required this.visitorsCount,
    required this.cover,
    required this.isHot,
    required this.session,
    required this.giftPrice,
    required this.isPopular,
    required this.roomStatus,
    required this.passwordStatus,
    required this.roomDescription,
    required this.maxAdmin,
    required this.isRecommended,
    required this.lang,
    required this.isPk,
    required this.isParty,
    required this.roomBackground,
    required this.streamType,
    required this.isLive,
    required this.visitorsImages,
    required this.roomLevelImage,
  });

  factory MyRoom.fromJson(Map<String, dynamic> json) {
    return MyRoom(
      id: parseValue<int>(json['id'], 0),
      ownerId: parseValue<int>(json['owner_id'], 0),
      ownerUid: parseValue<String>(json['owner_uid'], ""),
      ownerName: parseValue<String>(json['owner_name'], ""),
      ownerImage: parseValue<String>(json['owner_image'], ""),
      roomId: parseValue<String>(json['room_id'], ""),
      ownerSpecialId: parseValue<String>(json['owner_id_image'], ""),
      ownerImageColor: json['owner_image_color'] is Map<String, dynamic>
          ? OwnerImageColorModel.fromJson(json['owner_image_color'])
          : null,
      name: parseValue<String>(json['name'], ""),
      mode: parseValue<int>(json['mode'], 0),
      visitorsCount: parseValue<int>(json['visitors_count'], 0),
      cover: parseValue<String>(json['cover'], ""),
      isHot: parseValue<int>(json['is_hot'], 0),
      session: parseValue<String>(json['session'], ""),
      giftPrice: parseValue<String>(json['giftPrice'], ""),
      isPopular: parseValue<int>(json['is_popular'], 0),
      roomStatus: parseValue<String>(json['room_status'], ""),
      passwordStatus: parseValue<bool>(json['password_status'], false),
      roomDescription: parseValue<String>(json['room_description'], ""),
      maxAdmin: json['max_admin']?.toString(),
      isRecommended: parseValue<int>(json['is_recommended'], 0),
      lang: parseValue<String>(json['lang'], ""),
      isPk: parseValue<bool>(json['is_pk'], false),
      isParty: parseValue<bool>(json['is_party'], false),
      roomBackground: parseValue<String>(json['room_background'], ""),
      streamType: parseValue<String>(json['stream_type'], ""),
      isLive: parseValue<bool>(json['is_live'], false),
      visitorsImages:
          parseValue<List<String>>(json['visitors_images'], <String>[]),
      roomLevelImage: parseValue<String>(json['room_level_image'], ""),
    );
  }

  @override
  List<Object?> get props => [
        id,
        ownerId,
        ownerUid,
        ownerName,
        ownerImage,
        roomId,
        ownerSpecialId,
        ownerImageColor,
        name,
        mode,
        visitorsCount,
        cover,
        isHot,
        session,
        giftPrice,
        isPopular,
        roomStatus,
        passwordStatus,
        roomDescription,
        maxAdmin,
        isRecommended,
        lang,
        isPk,
        isParty,
        roomBackground,
        streamType,
        isLive,
        visitorsImages,
        roomLevelImage,
      ];
}

class OwnerImageColorModel extends Equatable {
  final int id;
  final String name;
  final String image;
  final String color;
  final String createdAt;
  final String updatedAt;

  const OwnerImageColorModel({
    required this.id,
    required this.name,
    required this.image,
    required this.color,
    required this.createdAt,
    required this.updatedAt,
  });

  factory OwnerImageColorModel.fromJson(Map<String, dynamic> json) {
    return OwnerImageColorModel(
      id: parseValue<int>(json['id'], 0),
      name: parseValue<String>(json['name'], ""),
      image: parseValue<String>(json['image'], ""),
      color: parseValue<String>(json['color'], ""),
      createdAt: parseValue<String>(json['created_at'], ""),
      updatedAt: parseValue<String>(json['updated_at'], ""),
    );
  }

  @override
  List<Object?> get props => [id, name, image, color, createdAt, updatedAt];
}

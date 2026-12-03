import 'package:general/src/components/id_look/id_view.dart';
import 'package:general/src/components/user_tiers/user_tiers.dart';
import 'package:general/src/components/id_look/id_look_of_user.dart';
import 'package:general/src/components/id_look/id_look_model.dart';
import 'package:general/src/components/id_look/id_look_entity.dart';
import 'package:general/src/components/utd_stream/room_user_fields.dart' show achievementImagesField, userTypesField;
import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/components/person_look/user_look.dart';
import 'dart:convert';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/entities/my_data_entity.dart';
import 'package:general/src/core/entities/user_entity.dart';

class UserInRoomModel extends Equatable {
  final String? name;
  final int? id;
  final int? wabbleId;
  final String? image;
  final String? receiverExp;
  final String? frame;
  final String? frameType;
  /// ⚠️ تحذير: الرقم ده صفر دايمًا لما الموديل يتبني من /users/details.
  /// UserResource على السيرفر بترجّع بلوك vip = {img_old, vip_img, colored_name}
  /// وبس — مافيهاش level خالص، فـfromUserEntity بتاخد `entity.vip?.level ?? 0`.
  /// العرض في الغرفة شغّال لأنه بيعتمد على [vipImage] مش على الرقم ده.
  /// ما تكتبش أي شرط على [vipLevel] قبل ما السيرفر يرجّعه فعلًا.
  final int? vipLevel;
  final String? vipImage;
  final String? vipColor;
  final String? vipColorName;
  final String? senderLevelImage;
  final String? receiverLevelImage;
  final String? bio;
  final String? profileFrameId;
  final String? uid;
  final int? gender;
  final int? age;
  final String? countryImage;
  final String? countryName;
  final String? countryIso;
  final String? bubble;
  final int? bubbleId;
  final int? numberOfFriends;
  final int? profileVisitors;
  final int? numberOfFollowings;
  final List<String>? achievementImages;
  final List<int>? userTypes;
  final String? coloredName;
  final num? specialId;
  final String? idImage;
  final bool? isCountryHidden;
  final ImageColorEntity? imageColorEntity;
  final Map<String, dynamic>? myAgency;

  /// The ID the screens draw (the special ID when worn), never the long account `uid`. Empty when the answer did not carry it.
  final String? publicId;

  /// The user's own (sender) level number; 0 or null when the answer did not carry it.
  final int? senderLevel;

  const UserInRoomModel({
    this.name,
    this.id,
    this.receiverExp,
    this.wabbleId,
    this.image,
    this.frame,
    this.frameType,
    this.vipLevel,
    this.vipImage,
    this.vipColor,
    this.vipColorName,
    this.senderLevelImage,
    this.receiverLevelImage,
    this.bio,
    this.profileFrameId,
    this.uid,
    this.gender,
    this.age,
    this.countryImage,
    this.countryName,
    this.countryIso,
    this.bubble,
    this.bubbleId,
    this.numberOfFriends,
    this.profileVisitors,
    this.numberOfFollowings,
    this.achievementImages,
    this.coloredName,
    this.userTypes,
    this.specialId,
    this.idImage,
    this.isCountryHidden,
    this.imageColorEntity,
    this.myAgency,
    this.publicId,
    this.senderLevel,
  });

  UserInRoomModel copyWith({
    String? name,
    int? id,
    String? receiverExp,
    int? wabbleId,
    String? image,
    String? frame,
    String? frameType,
    int? vipLevel,
    String? vipImage,
    String? vipColor,
    String? vipColorName,
    String? senderLevelImage,
    String? receiverLevelImage,
    String? bio,
    String? profileFrameId,
    String? uid,
    int? gender,
    int? age,
    String? countryImage,
    String? countryName,
    String? countryIso,
    String? bubble,
    int? bubbleId,
    int? numberOfFriends,
    int? profileVisitors,
    int? numberOfFollowings,
    List<String>? achievementImages,
    List<int>? userTypes,
    String? coloredName,
    num? specialId,
    String? idImage,
    bool? isCountryHidden,
    ImageColorEntity? imageColorEntity,
    Map<String, dynamic>? myAgency,
    String? publicId,
    int? senderLevel,
  }) {
    return UserInRoomModel(
      name: name ?? this.name,
      id: id ?? this.id,
      receiverExp: receiverExp ?? this.receiverExp,
      wabbleId: wabbleId ?? this.wabbleId,
      image: image ?? this.image,
      frame: frame ?? this.frame,
      frameType: frameType ?? this.frameType,
      vipLevel: vipLevel ?? this.vipLevel,
      vipImage: vipImage ?? this.vipImage,
      vipColor: vipColor ?? this.vipColor,
      vipColorName: vipColorName ?? this.vipColorName,
      senderLevelImage: senderLevelImage ?? this.senderLevelImage,
      receiverLevelImage: receiverLevelImage ?? this.receiverLevelImage,
      bio: bio ?? this.bio,
      profileFrameId: profileFrameId ?? this.profileFrameId,
      uid: uid ?? this.uid,
      gender: gender ?? this.gender,
      age: age ?? this.age,
      countryImage: countryImage ?? this.countryImage,
      countryName: countryName ?? this.countryName,
      countryIso: countryIso ?? this.countryIso,
      bubble: bubble ?? this.bubble,
      bubbleId: bubbleId ?? this.bubbleId,
      numberOfFriends: numberOfFriends ?? this.numberOfFriends,
      profileVisitors: profileVisitors ?? this.profileVisitors,
      numberOfFollowings: numberOfFollowings ?? this.numberOfFollowings,
      achievementImages: achievementImages ?? this.achievementImages,
      userTypes: userTypes ?? this.userTypes,
      coloredName: coloredName ?? this.coloredName,
      specialId: specialId ?? this.specialId,
      idImage: idImage ?? this.idImage,
      isCountryHidden: isCountryHidden ?? this.isCountryHidden,
      imageColorEntity: imageColorEntity ?? this.imageColorEntity,
      myAgency: myAgency ?? this.myAgency,
      publicId: publicId ?? this.publicId,
      senderLevel: senderLevel ?? this.senderLevel,
    );
  }

  /// Create from a [UserEntity] (or [UserModel]) returned by the batch
  /// `/users/details` API. Eliminates 30+ field manual mapping at call sites.
  factory UserInRoomModel.fromUserEntity(UserEntity entity) {
    return UserInRoomModel(
      id: entity.id ?? 0,
      name: entity.name ?? '',
      image: entity.profile?.image ?? '',
      receiverExp: UserTiers.of(entity.extras).receiverExp ?? '',
      bio: entity.bio ?? '',
      uid: entity.uidText,
      countryImage: _own(entity.extras, 'flag'),
      countryName: _own(entity.extras, 'name'),
      countryIso: _own(entity.extras, 'iso'),
      frame: entity.extras.text('frame') ?? '',
      frameType: entity.extras.text('frame_type') ?? '',
      gender: entity.profile?.gender ?? 0,
      age: entity.profile?.age ?? 0,
      publicId: entity.shownId,
      senderLevel: _senderLevelOf(entity.extras),
      numberOfFollowings: entity.extras.integer('number_of_followings'),
      numberOfFriends: entity.extras.integer('number_of_friends'),
      profileFrameId: (entity.extras.text('profile_frame_id') ?? 0).toString(),
      profileVisitors: entity.extras.integer('profile_visitors'),
      receiverLevelImage: UserTiers.of(entity.extras).receiverPlate ?? '',
      senderLevelImage: UserTiers.of(entity.extras).senderPlate ?? '',
      vipLevel: UserLook.of(entity.extras).grade,
      vipImage: UserLook.of(entity.extras).emblem,
      vipColorName: UserLook.of(entity.extras).nameColor,
      bubbleId: entity.extras.integer('bubble_id') ?? 0,
      bubble: entity.extras.text('bubble') ?? '',
      userTypes: userTypesField.of(entity.extras) ?? [],
      idImage: entity.idImage ?? '',
      imageColorEntity: entity.imageColorEntity ?? const ImageColorEntity(),
      specialId: IdViews.of(entity.extras).number,
      coloredName: entity.imageColorEntity?.color ?? '',
      isCountryHidden: parseValue<bool>(entity.extras.raw('country_hidden'), false),
      myAgency: entity.extras.object('agency'),
    );
  }

  /// Create from [MyDataEntity] (or [MyDataModel]) — the current user's data.
  /// Field names differ from [UserEntity] (e.g. `vip1` vs `vip`,
  /// `specialIdImage` vs `idImage`).
  factory UserInRoomModel.fromMyData(MyDataEntity data) {
    return UserInRoomModel(
      id: data.id ?? -1,
      name: data.name ?? '',
      image: data.profile?.image ?? '',
      receiverExp: UserTiers.of(data.extras).receiverExp ?? '',
      bio: data.bio ?? '',
      uid: data.uidText,
      countryImage: _own(data.extras, 'flag'),
      countryName: _own(data.extras, 'e_name'),
      countryIso: _own(data.extras, 'iso'),
      frame: data.extras.text('frame') ?? '',
      frameType: data.extras.text('frame_type') ?? '',
      gender: data.profile?.gender ?? 0,
      age: data.profile?.age ?? 0,
      publicId: data.shownId,
      senderLevel: _senderLevelOf(data.extras),
      numberOfFollowings: data.extras.integer('number_of_followings'),
      numberOfFriends: data.extras.integer('number_of_friends'),
      profileFrameId: data.extras.text('profile_frame_id') ?? '',
      profileVisitors: data.extras.integer('profile_visitors'),
      receiverLevelImage: UserTiers.of(data.extras).receiverPlate ?? '',
      senderLevelImage: UserTiers.of(data.extras).senderPlate ?? '',
      vipLevel: UserLook.of(data.extras).grade,
      vipImage: UserLook.of(data.extras).emblem,
      vipColor: UserLook.of(data.extras).color,
      vipColorName: UserLook.of(data.extras).nameColor,
      bubbleId: data.extras.integer('bubble_id') ?? 0,
      bubble: data.extras.text('bubble') ?? '',
      achievementImages: achievementImagesField.of(data.extras) ?? [],
      userTypes: userTypesField.of(data.extras) ?? [],
      wabbleId: data.extras.integer('wabble_id', -1) ?? -1,
      idImage: IdViews.of(data.extras).image,
      imageColorEntity: data.imageColorEntity ?? const ImageColorEntity(),
      specialId: IdViews.of(data.extras).number,
      coloredName: data.imageColorEntity?.color ?? '',
      isCountryHidden: parseValue<bool>(data.extras.raw('country_hidden'), false),
      myAgency: data.extras.object('agency'),
    );
  }

  factory UserInRoomModel.fromMap(Map<String, dynamic> map) {
    final imageColorMap = map['image_color'] is Map
        ? Map<String, dynamic>.from(map['image_color'] as Map)
        : null;
    final styleMap = map['id_style'] is Map
        ? Map<String, dynamic>.from(map['id_style'] as Map)
        : null;

    return UserInRoomModel(
      name: parseValue<String>(map['name'], ''),
      id: parseValue<int>(map['id'], 0),
      wabbleId: parseValue<int>(map['wabble_id'], 0),
      image: parseValue<String>(map['image'], ''),
      receiverExp: parseValue<String>(map['receiver_exp'], ''),
      frame: parseValue<String>(map['frame'], ''),
      frameType: parseValue<String>(map['frame_type'], ''),
      vipLevel: parseValue<int>(map['vip'], 0),
      vipColor: parseValue<String>(map['vnc'], ''),
      vipColorName: parseValue<String>(map['vipColorName'], ''),
      vipImage: parseValue<String>(map['vipImage'], ''),
      senderLevelImage: parseValue<String>(map['sl'], ''),
      receiverLevelImage: parseValue<String>(map['rl'], ''),
      bio: parseValue<String>(map['bio'], ''),
      profileFrameId: parseValue<String>(map['pf'], ''),
      uid: parseValue<String>(map['uid'], ''),
      gender: parseValue<int>(map['g'], 0),
      age: parseValue<int>(map['age'], 0),
      countryImage: parseValue<String>(map['cf'], ''),
      countryName: parseValue<String>(map['cn'], ''),
      countryIso: parseValue<String>(map['ciso'], ''),
      bubble: parseValue<String>(map['bubble'], ''),
      bubbleId: parseValue<int>(map['bubble_id'], 0),
      numberOfFriends: parseValue<int>(map['nf'], 0),
      profileVisitors: parseValue<int>(map['nv'], 0),
      numberOfFollowings: parseValue<int>(map['nf2'], 0),
      achievementImages: map['achievement_images'] != null
          ? parseValue<List<String>>(map['achievement_images'], [])
          : [],
      userTypes: map['user_types'] != null
          ? parseValue<List<int>>(map['user_types'], [])
          : [],
      coloredName: parseValue<String>(
        map.containsKey('colored_name') ? map['colored_name'] : null,
        '',
      ),
      imageColorEntity: (imageColorMap != null || styleMap != null)
          ? ImageColorModel.fromPayload({
              'image_color': imageColorMap?['color'] == null
                  ? null
                  : imageColorMap,
              'id_style': styleMap,
            })
          : null,
      idImage: parseValue<String>(map['id_image'], ''),
      isCountryHidden: parseValue<bool>(map['country_hidden'], false),
      specialId: parseValue<int>(map['special_ware_id'], 0),
      myAgency: map['my_agency'] is Map ? Map<String, dynamic>.from(map['my_agency'] as Map) : null,
      publicId: parseValue<String>(map['pid'], ''),
      senderLevel: parseValue<int>(map['slv'], 0),
    );
  }

  Map<String, dynamic> toMap() {
    return {
      'name': name,
      'id': id,
      'wabble_id': wabbleId,
      'bubble_id': bubbleId,
      'receiver_exp': receiverExp,
      'image': image,
      'frame': frame,
      'frame_type': frameType,
      'vip': vipLevel,
      'vipImage': vipImage,
      'vnc': vipColor,
      'vipColorName': vipColorName,
      'sl': senderLevelImage,
      'rl': receiverLevelImage,
      'bio': bio,
      'pf': profileFrameId,
      'uid': uid,
      'g': gender,
      'age': age,
      'cf': countryImage,
      'cn': countryName,
      'ciso': countryIso,
      'bubble': bubble,
      'nf': numberOfFriends,
      'nv': profileVisitors,
      'nf2': numberOfFollowings,
      'achievement_images': achievementImages,
      'colored_name': coloredName,
      'user_types': userTypes,
      'country_hidden': isCountryHidden,
      'id_image': idImage,
      // fromMap reads it back; without it a special-ID holder's participant
      // record lost the id after one round trip.
      'special_ware_id': specialId,
      'my_agency': myAgency,
      'pid': publicId,
      'slv': senderLevel,
      'image_color': {
        'color': imageColorEntity?.color,
      },
      if ((imageColorEntity?.color ?? '').isNotEmpty)
        'id_style': {
          'color': imageColorEntity?.color,
          'animation': imageColorEntity?.animation ?? '',
        },
    };
  }

  @override
  List<Object?> get props => [
        name,
        id,
        wabbleId,
        receiverExp,
        image,
        frame,
        frameType,
        vipLevel,
        vipImage,
        vipColor,
        vipColorName,
        senderLevelImage,
        receiverLevelImage,
        bio,
        profileFrameId,
        uid,
        gender,
        age,
        countryImage,
        countryName,
        countryIso,
        bubble,
        bubbleId,
        numberOfFriends,
        profileVisitors,
        numberOfFollowings,
        achievementImages,
        userTypes,
        coloredName,
        specialId,
        idImage,
        isCountryHidden,
        imageColorEntity,
        myAgency,
        publicId,
        senderLevel,
      ];

  /// The ID the identity row draws: the shown ID, else the account `uid` only when the answer carried no other.
  String get shownId => (publicId ?? '').isNotEmpty ? publicId! : (uid ?? '');

  /// What the identity row and its chips read: the level number and the ID look (colour and motion) of this user.
  UserExtras get identityExtras => UserExtras({
        if ((senderLevel ?? 0) > 0) 'level': {'sender_level': senderLevel},
        if ((imageColorEntity?.color ?? '').isNotEmpty)
          'id_style': {'color': imageColorEntity?.color, 'animation': imageColorEntity?.animation ?? ''},
      });

  /// Save as String JSON
  String toRawJson() => jsonEncode(toMap());

  /// Convert back from String JSON
  factory UserInRoomModel.fromRawJson(String str) =>
      UserInRoomModel.fromMap(jsonDecode(str));
}

int _senderLevelOf(UserExtras extras) => parseValue<int>(extras.object('level')?['sender_level'], 0);

String _own(UserExtras extras, String key) =>
    (extras.object('country')?[key] ?? '').toString();

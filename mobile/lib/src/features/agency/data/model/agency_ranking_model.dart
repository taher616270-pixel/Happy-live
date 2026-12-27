import 'package:general/src/features/agency/agency_standing.dart';
import 'package:general/src/core/utils/methods.dart';
import 'package:general/src/features/agency/domain/entity/agency_ranking_entity.dart';

class AgencyRankingModel extends AgencyRankingEntity {
  const AgencyRankingModel({
    super.standing,
    required super.id,
    required super.target,
    required super.name,
    required super.notice,
    required super.phone,
    required super.img,
    required super.owner,
  });

  factory AgencyRankingModel.fromJson(Map<String, dynamic> json) {
    return AgencyRankingModel(
      standing: AgencyStanding.absolute(
        rank: json['rank'] == null ? null : parseValue<int>(json['rank'], 0),
        score:
            json['exp'] == null ? null : parseValue<double>(json['exp'], 0.0),
        gap: json['gap_to_above'] == null
            ? null
            : parseValue<double>(json['gap_to_above'], 0.0),
      ),
      id: parseValue<int>(json['id'], 0),
      target: json['target'] == null
          ? null
          : parseValue<double>(json['target'], 0.0),
      name: parseValue<String>(json['name'], ''),
      notice: parseValue<String>(json['notice'], ''),
      phone: parseValue<String>(json['phone'], ''),
      img: parseValue<String>(json['img'], ''),
      owner: OwnerModel.fromJson(parseValue<Map<String, dynamic>>(json['owner'], {})),
    );
  }
}

class OwnerModel extends Owner {
  const OwnerModel({
    required super.id,
    required super.uid,
    required super.diamonds,
    required super.name,
    required super.vip,
    required super.level,
    required super.profile,
    required super.hasColorName,
    required super.gender,
  });

  factory OwnerModel.fromJson(Map<String, dynamic> json) {
    return OwnerModel(
      id: parseValue<int>(json['id'], 0),
      uid: parseValue<String>(json['uid'], ''),
      diamonds: parseValue<int>(json['diamonds'], 0),
      name: parseValue<String>(json['name'], ''),
      vip: Vip.fromJson(parseValue<Map<String, dynamic>>(json['vip'], {})),
      level: LevelModel.fromJson(parseValue<Map<String, dynamic>>(json['level'], {})),
      profile: ProfileModel.fromJson(parseValue<Map<String, dynamic>>(json['profile'], {})),
      hasColorName: parseValue<bool>(json['has_color_name'], false),
      gender: parseValue<int>(json['gender'], 0),
    );
  }
}

class VipModel extends Vip {
  const VipModel();

  factory VipModel.fromJson(Map<String, dynamic> json) {
    return const VipModel();
  }

  Map<String, dynamic> toJson() {
    return {};
  }
}

class LevelModel extends Level {
  const LevelModel({
    required super.receiverImg,
    required super.senderImg,
  });

  factory LevelModel.fromJson(Map<String, dynamic> json) {
    return LevelModel(
      receiverImg: parseValue<String>(json['receiver_img'], ''),
      senderImg: parseValue<String>(json['sender_img'], ''),
    );
  }
}

class ProfileModel extends Profile {
  const ProfileModel({required super.image});

  factory ProfileModel.fromJson(Map<String, dynamic> json) {
    return ProfileModel(
      image: parseValue<String>(json['image'], ''),
    );
  }
}

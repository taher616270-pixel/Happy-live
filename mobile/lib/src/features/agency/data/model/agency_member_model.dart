import 'package:general/src/features/agency/agency.dart';
import 'package:general/src/core/index.dart';

class AgencyMemberModel extends AgencyMemberEntity {
  const AgencyMemberModel({
    int super.id = 0,
    String super.uid = '',
    String super.gender = '',
    int super.diamonds = 0,
    String super.name = '',
    LevelModel super.level = const LevelModel(),
    ProfileModel super.profile = const ProfileModel(),
    bool super.hasColorName = false,
  });

  factory AgencyMemberModel.fromJson(Map<String, dynamic> json) {
    return AgencyMemberModel(
      id: parseValue<int>(json['id'],0) ,
      uid: parseValue<String>(json['uid']?.toString(),''),
      gender: parseValue<String>(json['gender']?.toString(),''),
      diamonds: parseValue<int>(json['diamonds'] ,0),
      name: parseValue<String>(json['name']?.toString() ,''),
      level: json['level'] is Map<String, dynamic>
          ? LevelModel.fromJson(json['level'])
          : const LevelModel(),
      profile: json['profile'] is Map<String, dynamic>
          ? ProfileModel.fromJson(json['profile'])
          : const ProfileModel(),
      hasColorName: parseValue<bool>(json['has_color_name'], false),
    );
  }
}

class LevelModel extends LevelEntity {
  const LevelModel({
    String super.receiverImg = '',
    String super.senderImg = '',
  });

  factory LevelModel.fromJson(Map<String, dynamic> json) {
    return LevelModel(
      receiverImg: parseValue<String>(json['receiver_img']?.toString(),'') ,
      senderImg:  parseValue<String>(json['sender_img']?.toString() ,''),
    );
  }
}

class ProfileModel extends ProfileEntity {
  const ProfileModel({
    String super.image = '',
  });

  factory ProfileModel.fromJson(Map<String, dynamic> json) {
    return ProfileModel(
      image: parseValue<String>(json['image']?.toString(),''),
    );
  }
}




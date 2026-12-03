import 'package:general/src/core/index.dart';
import 'package:general/src/core/entities/user_profile_entity.dart';

class UserProfileModel extends UserProfileEntity {
  const UserProfileModel({
    super.image,
    super.gender,
    super.imageId,
    super.birthday,
    super.age,
    super.joinedAt,
  });

  factory UserProfileModel.fromJson(Map<String, dynamic> map) {
    return UserProfileModel(
      image: parseValue<String>(map['image'], ''),
      gender: map['gender'] == null ? null : parseValue<int>(map['gender'], 0),
      imageId: parseValue<String>(map['image_id'], ''),
      birthday: parseValue<String>(map['birthday'], ''),
      age: map['age'] == null ? null : parseValue<int>(map['age'], 0),
      joinedAt: map['joined_at'] == null ? null : parseValue<String>(map['joined_at'], ''),
    );
  }
}

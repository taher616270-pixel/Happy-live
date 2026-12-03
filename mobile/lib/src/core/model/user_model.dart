import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/entities/user_entity.dart';
import 'package:general/src/core/model/user_profile_model.dart';

class UserModel extends UserEntity {
  const UserModel({
    super.id,
    super.name,
    super.profile,
    super.isFirst,
    super.notificationId,
    super.bio,
    super.onlineTime,
    super.online,
    super.lastSeenAt,
    super.extras,
  });

  /// The root keys `fromJson` reads into typed fields; every other key is kept raw in `extras` for the feature that owns it.
  static const Set<String> modeledKeys = {
    'bio',
    'id',
    'is_first',
    'last_seen_at',
    'name',
    'notification_id',
    'online',
    'online_time',
    'profile',
  };

  factory UserModel.fromJson(Map<String, dynamic> json) {
    return UserModel(
        extras: UserExtras.none.merge(json, modeledKeys),
        id: parseValue<int>(json['id'], 0),
        notificationId: parseValue<String>(json['notification_id'], ''),
        name: parseValue<String>(json['name'], ''),
        isFirst: parseValue<bool>(json['is_first'], false),
        bio: parseValue<String>(json['bio'], ''),
        profile: json['profile'] is Map<String, dynamic>
            ? UserProfileModel.fromJson(json['profile'] as Map<String, dynamic>)
            : null,
        onlineTime: parseValue<String>(json['online_time'], ''),
        online: parseValue<bool>(
          json['online'],
          false,
          customParser: (value) =>
              value == true || value == 1 || value.toString() == '1',
        ),
        lastSeenAt: parseValue<String>(json['last_seen_at'], ''));
  }

  UserModel copyWith({
    int? id,
    String? name,
    UserProfileModel? profile,
    bool? isFirst,
    String? notificationId,
    UserExtras? extras,
    String? bio,
    String? onlineTime,
  }) {
    return UserModel(
      id: id ?? this.id,
      name: name ?? this.name,
      profile: profile ?? this.profile,
      isFirst: isFirst ?? this.isFirst,
      extras: extras ?? this.extras,
      notificationId: notificationId ?? this.notificationId,
      bio: bio ?? this.bio,
      onlineTime: onlineTime ?? this.onlineTime,
    );
  }
}

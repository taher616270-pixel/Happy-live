import 'package:equatable/equatable.dart';
import 'package:general/src/core/base/public_id.dart';
import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/core/entities/user_profile_entity.dart';

class UserEntity extends Equatable {
  final int? id;
  final String? name;
  final UserProfileEntity? profile;
  final bool? isFirst;
  final String? notificationId;
  final String? bio;
  final UserExtras extras;
  final String? onlineTime;
  final bool? online;
  final String? lastSeenAt;

  const UserEntity({
    this.id,
    this.name,
    this.profile,
    this.isFirst,
    this.notificationId,
    this.bio,
    this.onlineTime,
    this.online,
    this.lastSeenAt,
    this.extras = UserExtras.none,
  });

  /// The number other users and the server know this user by (the `id`, or what a filler of the public ID place gives).
  String get uidText => PublicIds.identity(extras, id);

  /// The ID the screens draw for this user.
  String get shownId => PublicIds.shown(extras, id);

  @override
  List<Object?> get props => [
        id,
        name,
        profile,
        isFirst,
        notificationId,
        bio,
        onlineTime,
        online,
        lastSeenAt,
        extras,
      ];
}

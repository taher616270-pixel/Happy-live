import 'package:equatable/equatable.dart';
import 'package:general/src/core/base/public_id.dart';
import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/core/entities/user_profile_entity.dart';

class MyDataEntity extends Equatable {
  final int? id;
  final String? name;
  final String? email;
  final String? phone;
  final UserProfileEntity? profile;
  final bool? isFirst;

  /// The server says the details screen cannot be skipped: something is still missing (`missingInfo`, field names).
  final bool needsInfo;
  final List<String> missingInfo;
  final String? notificationId;
  final String? bio;
  final String? onlineTime;
  final String? authToken;

  /// Root keys of the server's user object the base does not model, for the
  /// features that own them (see `UserField`).
  final UserExtras extras;

  const MyDataEntity(
      {this.id,
      this.name,
      this.email,
      this.phone,
      this.profile,
      this.isFirst,
      this.needsInfo = false,
      this.missingInfo = const [],
      this.notificationId,
      this.bio,
      this.onlineTime,
      this.authToken,
      this.extras = UserExtras.none});

  /// The number other users and the server know this user by (the `id`, or what a filler of the public ID place gives).
  String get uidText => PublicIds.identity(extras, id);

  /// The ID the screens draw for this user.
  String get shownId => PublicIds.shown(extras, id);

  @override
  List<Object?> get props => [
        id,
        name,
        email,
        phone,
        profile,
        isFirst,
        needsInfo,
        missingInfo,
        notificationId,
        bio,
        onlineTime,
        authToken,
        extras,
      ];
}

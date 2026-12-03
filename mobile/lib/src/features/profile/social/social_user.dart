import 'package:general/src/core/entities/user_entity.dart';
import 'package:general/src/core/model/user_model.dart';

/// What the social feature knows about a user next to the account's own fields: the server sends it with the user and the
/// base keeps it raw in the user's extras.
extension SocialUser on UserEntity {
  /// The signed-in user follows this user.
  bool get isFollow => extras.flag('is_follow');

  /// This user follows the signed-in user.
  bool get isFollowingMe => extras.flag('is_followed');

  /// Each follows the other.
  bool get isFriend => extras.flag('is_friend');
}

extension SocialUserChange on UserModel {
  /// The same user with the follow facts changed; a fact left null keeps its value.
  UserModel withSocial({bool? follow, bool? friend, bool? followingMe}) {
    var next = extras;
    if (follow != null) next = next.withValue('is_follow', follow);
    if (friend != null) next = next.withValue('is_friend', friend);
    if (followingMe != null) next = next.withValue('is_followed', followingMe);
    return copyWith(extras: next);
  }
}

import 'package:general/src/features/ranking/domain/rank_standing.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/base/user_fields.dart';

class UserTopEntity extends Equatable {
  /// Position on the board plus whatever figures this viewer is entitled to.
  ///
  /// This replaced `exp`, the row's absolute total, which the server used to
  /// send for every row and no longer sends at all. Keeping the old field and
  /// defaulting it to 0 would have printed a believable "0" next to every
  /// name; removing it makes the compiler point at every screen that still
  /// wants a number.
  final RankStanding standing;
  final int? userId;
  final int? senderLevel;
  final int? receiverLevel;
  final String? avatar;
  final String? name;
  final UserExtras extras;
  final String? senderImage;
  final String? flag;
  final String? receiverImage;
  final String? gender;
  final int? userType;
  final String? colorName;
  final List<AchievementDataEntity>? dataAchievement;

  const UserTopEntity({
    this.standing = const RankStanding(),
    this.userId,
    this.colorName,
    this.flag,
    this.avatar,
    this.dataAchievement,
    this.senderLevel,
    this.receiverLevel,
    this.name,
    this.extras = UserExtras.none,
    this.userType,
    this.senderImage,
    this.gender,
    this.receiverImage,
  });

  @override
  List<Object?> get props => [
    standing,
    userId,
    colorName,
    flag,
    avatar,
    dataAchievement,
    senderLevel,
    receiverLevel,
    name,
    extras,
    userType,
    senderImage,
    gender,
    receiverImage,
  ];
}

class AchievementDataEntity extends Equatable {
  final String? image;

  const AchievementDataEntity({this.image});

  @override
  List<Object?> get props => [image];
}

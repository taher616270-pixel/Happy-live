import 'package:equatable/equatable.dart';
import 'package:general/src/features/levels/domain/user_levels_entity.dart';

import 'package:general/src/core/constants/enums.dart';
import 'package:general/src/features/levels/domain/level_badges_entity.dart';

class AllLevelsState extends Equatable {
  final BadgesEntity? levelsBadges;
  final UserLevelsEntity? userLevels;
  final RequestState levelsBadgesRequest;
  final RequestState userLevelsRequest;

  /// A request is on its way (a reload keeps the old answer on screen, so the request state alone cannot say it).
  final bool levelsBadgesBusy;
  final bool userLevelsBusy;

  const AllLevelsState({
    this.levelsBadges,
    this.userLevels,
    this.levelsBadgesRequest = RequestState.loading,
    this.userLevelsRequest = RequestState.loading,
    this.levelsBadgesBusy = false,
    this.userLevelsBusy = false,
  });

  bool get busy => levelsBadgesBusy || userLevelsBusy;

  AllLevelsState copyWith({
    BadgesEntity? levelsBadges,
    UserLevelsEntity? userLevels,
    RequestState? levelsBadgesRequest,
    RequestState? userLevelsRequest,
    bool? levelsBadgesBusy,
    bool? userLevelsBusy,
  }) {
    return AllLevelsState(
      levelsBadges: levelsBadges ?? this.levelsBadges,
      userLevels: userLevels ?? this.userLevels,
      levelsBadgesRequest: levelsBadgesRequest ?? this.levelsBadgesRequest,
      userLevelsRequest: userLevelsRequest ?? this.userLevelsRequest,
      levelsBadgesBusy: levelsBadgesBusy ?? this.levelsBadgesBusy,
      userLevelsBusy: userLevelsBusy ?? this.userLevelsBusy,
    );
  }

  @override
  List<Object?> get props => [
        levelsBadges,
        userLevels,
        levelsBadgesRequest,
        userLevelsRequest,
        levelsBadgesBusy,
        userLevelsBusy,
      ];
}

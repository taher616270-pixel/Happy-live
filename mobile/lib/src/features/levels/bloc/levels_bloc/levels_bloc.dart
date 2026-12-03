import 'package:general/src/core/index.dart';
import 'package:general/src/features/levels/domain/user_levels_entity.dart';
import 'package:general/src/features/levels/domain/level_badges_entity.dart';
import 'package:general/src/features/levels/domain/user_levels_uc.dart';
import 'package:general/src/features/levels/domain/levels_badges_uc.dart';
import 'levels_event.dart';
import 'levels_state.dart';

class LevelBloc extends Bloc<LevelsEvent, AllLevelsState> {
  final LevelsBadgesUc levelsBadgesUc;
  final UserLevelsUc userLevelUc;

  LevelBloc({
    required this.levelsBadgesUc,
    required this.userLevelUc,
  }) : super(const AllLevelsState()) {
    on<GetLevelsBadges>(_getLevelsBadges);
    on<GetUserLevels>(_getUserLevels);
  }

  /// A server with no level at all answers three empty lists: that is the kit's empty state, not a page of empty tables.
  static RequestState _badgesRequest(BadgesEntity? badges) =>
      badges == null || (badges.sender.isEmpty && badges.reciver.isEmpty && badges.charge.isEmpty)
          ? RequestState.empty
          : RequestState.loaded;

  Future<void> _getLevelsBadges(
    GetLevelsBadges event,
    Emitter<AllLevelsState> emit,
  ) async {
    emit(state.copyWith(levelsBadgesBusy: true));
    final result = await levelsBadgesUc();
    result.fold(
      (failure) {
        emit(
          state.copyWith(
            levelsBadgesBusy: false,
            levelsBadgesRequest: handleErrorResponse(failure),
          ),
        );
      },
      (success) {
        emit(
          state.copyWith(
            levelsBadgesBusy: false,
            levelsBadges: success.data,
            levelsBadgesRequest: _badgesRequest(success.data),
          ),
        );
      },
    );
  }

  Future<void> _getUserLevels(
    GetUserLevels event,
    Emitter<AllLevelsState> emit,
  ) async {
    emit(state.copyWith(userLevelsBusy: true));
    final result = await userLevelUc();
    result.fold(
      (failure) {
        emit(
          state.copyWith(
            userLevelsBusy: false,
            userLevelsRequest: handleErrorResponse(failure),
          ),
        );
      },
      (success) {
        emit(
          state.copyWith(
            userLevelsBusy: false,
            userLevels: success.data,
            userLevelsRequest:
                handleLoadedResponse<UserLevelsEntity>(success.data),
          ),
        );
      },
    );
  }
}

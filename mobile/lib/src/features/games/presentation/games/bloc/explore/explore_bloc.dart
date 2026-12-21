import 'package:general/src/features/games/domain/use_cases/fetch_users_gamers_uc.dart';
import 'package:general/src/features/games/domain/use_cases/stop_gamers_uc.dart';
import 'package:general/src/features/games/games.dart';

import 'package:general/src/features/games/domain/game_entity.dart';
import 'package:general/src/core/entities/user_entity.dart';

part 'explore_event.dart';

part 'explore_state.dart';

class ExploreBloc extends Bloc<ExploreEvent, ExploreState> {
  final FetchGamesUC _fetchGamesUC;
  final FetchUsersGamersUC _fetchUsersGamersUC;
  final StopGamersUc _stopGamersUC;

  ExploreBloc(
    this._fetchGamesUC,
    this._fetchUsersGamersUC,
    this._stopGamersUC,
  ) : super(const ExploreState()) {
    on<FetchGamesEvent>(_fetchGamesEvent);
    on<ScrollGameEvent>(_scrollGameEvent);
    on<FetchMoreGamersEvent>(_fetchMoreUsersEvent);
    on<FetchGamersEvent>(_fetchGamersEvent);
    on<StopGameEvent>(_stopGameEvent);
  }

  Future<void> _scrollGameEvent(
    ScrollGameEvent event,
    Emitter<ExploreState> emit,
  ) async {
    emit(state.copyWith(isScrolled: event.isScrolled));
  }

  Future<void> _fetchGamesEvent(
    FetchGamesEvent event,
    Emitter<ExploreState> emit,
  ) async {
    emit(state.copyWith(reqStateCatalogue: RequestState.loading));

    final result = await _fetchGamesUC();

    result.fold(
      (left) => emit(state.copyWith(reqStateCatalogue: handleErrorResponse(left))),
      (right) => emit(
        state.copyWith(
          catalogue: right.data,
          reqStateCatalogue: handleLoadedResponse<List<GameDataEntity>>(right.data?.fullGames ?? const <GameDataEntity>[]),
        ),
      ),
    );
  }

  Future<void> _fetchGamersEvent(
    FetchGamersEvent event,
    Emitter<ExploreState> emit,
  ) async {
    emit(state.copyWith(reqStateGamers: RequestState.loading));

    final result = await _fetchUsersGamersUC('');
    result.fold((left) {
      emit(state.copyWith(
          reqStateGamers: handleErrorResponse(left),
          gamersMessage: NetworkExceptions.getErrorMessage(left)));
    }, (right) {
      emit(
        state.copyWith(
          gamers: right.data,
          currentGamersPage: right.paginates?.currentPage,
          lastGamersPage: right.paginates?.lastPage,
          reqStateGamers: handleLoadedResponse<List<UserEntity>>(right.data),
        ),
      );
    });
  }

  Future<void> _stopGameEvent(
    StopGameEvent event,
    Emitter<ExploreState> emit,
  ) async {
    emit(state.copyWith(reqStateStopGame: RequestState.loading));

    final result = await _stopGamersUC();
    result.fold((left) {
      emit(state.copyWith(
          reqStateStopGame: handleErrorResponse(left),
          stopGameMessage: NetworkExceptions.getErrorMessage(left)));
    }, (right) {
      emit(
        state.copyWith(
          isStopGamers: right,
          reqStateStopGame: RequestState.loaded,
        ),
      );
    });
  }

  Future<void> _fetchMoreUsersEvent(
    FetchMoreGamersEvent event,
    Emitter<ExploreState> emit,
  ) async {
    if (state.currentGamersPage >= state.lastGamersPage) {
      return;
    }

    final nextPage = state.currentGamersPage + 1;

    final result = await _fetchUsersGamersUC(nextPage.toString());

    result.fold((left) {
      emit(state.copyWith(reqStateGamers: handleErrorResponse(left)));
    }, (right) {
      final newGamers = right.data ?? [];

      if (newGamers.isNotEmpty) {
        emit(
          state.copyWith(
            gamers: [...state.gamers, ...newGamers],
            currentGamersPage: nextPage,
          ),
        );
      } else {
        emit(
          state.copyWith(
            lastGamersPage: nextPage,
          ),
        );
      }
    });
  }
}

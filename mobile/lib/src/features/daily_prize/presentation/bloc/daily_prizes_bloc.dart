import 'package:general/src/core/base/place_actions.dart';
import 'dart:async';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/daily_prize/domain/entities/daily_prize_entity.dart';
import 'package:general/src/features/daily_prize/domain/use_case/open_daily_prizes_use_case.dart';

import 'package:general/src/features/daily_prize/domain/use_case/daily_prizes_use_case.dart';
import '../view/daily_prize_dialog.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';

part 'daily_prizes_events.dart';

part 'daily_prizes_states.dart';

class DailyPrizesBloc extends Bloc<GetDailyPrizesEvents, DailyPrizesState> {
  final DailyPrizesUseCase dailyPrizesUseCase;
  final OpenDailyPrizeUC openDailyPrizeUC;

  DailyPrizesBloc(
      {required this.dailyPrizesUseCase, required this.openDailyPrizeUC})
      : super(const DailyPrizesState()) {
    on<GetDailyPrizesEvent>(_getDailyPrizes);
    on<OpenDailyPrizesEvent>(_openDailyPrizes);
  }

  Future<void> _getDailyPrizes(
    GetDailyPrizesEvent event,
    Emitter<DailyPrizesState> emit,
  ) async {
    emit(state.copyWith(requestStateGetPrize: RequestState.loading));
    final result = await dailyPrizesUseCase.call();
    result.fold(
      (left) => emit(state.copyWith(
          errorMsgGetDailyPrize: NetworkExceptions.getErrorMessage(left),
          requestStateGetPrize: RequestState.error)),
      (right) {
        emit(
          state.copyWith(
            dailyPrizesEntity: right.data,
            requestStateGetPrize: RequestState.loaded,
          ),
        );
        final dialogContext = SafeNavigator.context;
        if (state.dailyPrizesEntity?.isReceived != true &&
            ConstantsManager.isOptionalUpdate == true &&
            dialogContext != null) {
          AppDialog.open(
            context: dialogContext,
            builder: (_) => const Dialog(
              backgroundColor: ColorManager.transparent,
              child: DailyPrizeDialog(
                isNeedCompleteInfoDialog: true,
              ),
            ),
          );
        } else {
          if (di<FetchUserDataBloc>().state.reqState == RequestState.loaded) {
            PlaceActions.fire('profile.complete_info', {
              'context': event.context,
              'user': di<FetchUserDataBloc>().state.userEntity,
            });
          }
        }
      },
    );
  }

  Future<void> _openDailyPrizes(
    GetDailyPrizesEvents event,
    Emitter<DailyPrizesState> emit,
  ) async {
    emit(state.copyWith(requestStateOpenPrize: RequestState.loading));
    final result = await openDailyPrizeUC();
    result.fold(
      (left) => emit(
        state.copyWith(
          openPrizeMessage: NetworkExceptions.getErrorMessage(left),
          requestStateOpenPrize: RequestState.error,
          dailyPrizesEntity:
              state.dailyPrizesEntity?.copyWith(isReceived: false),
        ),
      ),
      (right) {
        emit(
          state.copyWith(
            openPrizeSuccess: right,
            dailyPrizesEntity:
                state.dailyPrizesEntity?.copyWith(isReceived: true),
            requestStateOpenPrize: RequestState.loaded,
          ),
        );
      },
    );
  }
}

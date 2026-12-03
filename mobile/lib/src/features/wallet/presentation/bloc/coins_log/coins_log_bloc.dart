import 'package:general/src/components/paged_log/page_param.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/wallet/domain/entities/coins_log_entity.dart';

import 'package:general/src/features/wallet/domain/use_case/coins_log_uc.dart';

part 'coins_log_event.dart';

part 'coins_log_state.dart';

class CoinsLogBloc extends Bloc<CoinsLogEvent, CoinsLogState> {
  final CoinsLogUC useCase;

  CoinsLogBloc(this.useCase) : super(const CoinsLogState()) {
    on<GetCoinsLogEvent>(_getCoinsLog);
  }

  Future<void> _getCoinsLog(
    GetCoinsLogEvent event,
    Emitter<CoinsLogState> emit,
  ) async {
    final int page =
        (event.isFirstLoading || event.isRefresh) ? 1 : state.currentPage + 1;

    if (event.isFirstLoading) {
      emit(state.copyWith(requestState: RequestState.loading));
    } else if (!event.isRefresh) {
      emit(state.copyWith(isPaginating: true));
    }

    final result = await useCase(PageParam(page: page));

    result.fold(
      (failure) => emit(
        state.copyWith(
          error: NetworkExceptions.getErrorMessage(failure),
          requestState:
              event.isFirstLoading ? RequestState.error : state.requestState,
          isPaginating: false,
        ),
      ),
      (success) {
        final List<CoinsLogEntity> merged =
            page == 1
                ? (success.data ?? const [])
                : handlePaginationResponse(
                  result: success.data,
                  currentList: state.data ?? const [],
                  currentPage: page,
                );
        emit(
          state.copyWith(
            data: merged,
            currentPage: page,
            lastPage: success.paginates?.lastPage ?? page,
            requestState: handleLoadedResponse(merged),
            isPaginating: false,
          ),
        );
      },
    );
  }
}

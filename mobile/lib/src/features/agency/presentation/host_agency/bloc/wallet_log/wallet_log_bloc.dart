import 'package:general/src/components/paged_log/page_param.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/agency/domain/entity/wallet_log_entity.dart';

import '../../../../domain/use_case/wallet_log_uc.dart';

part 'wallet_log_event.dart';

part 'wallet_log_state.dart';

class WalletLogBloc extends Bloc<WalletLogEvent, WalletLogState> {
  final WalletLogUC useCase;

  WalletLogBloc(this.useCase) : super(const WalletLogState()) {
    on<GetWalletLogEvent>(_getWalletLog);
  }

  Future<void> _getWalletLog(
    GetWalletLogEvent event,
    Emitter<WalletLogState> emit,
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
        final List<WalletLogEntity> merged = page == 1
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

import 'package:general/src/components/paged_log/page_param.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/agency/domain/entity/agency_wallet_log_entity.dart';

import '../../../../domain/use_case/agency_wallet_log_uc.dart';

part 'agency_wallet_log_event.dart';

part 'agency_wallet_log_state.dart';

class AgencyWalletLogBloc
    extends Bloc<AgencyWalletLogEvent, AgencyWalletLogState> {
  final AgencyWalletLogUC useCase;

  AgencyWalletLogBloc(this.useCase) : super(const AgencyWalletLogState()) {
    on<GetAgencyWalletLogEvent>(_getAgencyWalletLog);
  }

  Future<void> _getAgencyWalletLog(
    GetAgencyWalletLogEvent event,
    Emitter<AgencyWalletLogState> emit,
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
        final List<AgencyWalletLogEntity> merged = page == 1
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

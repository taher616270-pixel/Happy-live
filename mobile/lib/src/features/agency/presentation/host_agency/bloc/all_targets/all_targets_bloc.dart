import 'package:general/src/core/index.dart';
import 'package:general/src/features/agency/domain/entity/agency_target_entity.dart';

import '../../../../domain/use_case/all_targets_uc.dart';

part 'all_targets_event.dart';

part 'all_targets_state.dart';

class AllTargetsBloc extends Bloc<AllTargetsEvent, AllTargetsState> {
  final AllTargetsUC useCase;

  AllTargetsBloc(this.useCase) : super(const AllTargetsState()) {
    on<GetAllTargetsEvent>(_getAllTargets);
  }

  Future<void> _getAllTargets(
    GetAllTargetsEvent event,
    Emitter<AllTargetsState> emit,
  ) async {
    if (event.isFirstLoading) {
      emit(state.copyWith(requestState: RequestState.loading));
    }

    final result = await useCase();

    result.fold(
      (failure) => emit(
        state.copyWith(
          error: NetworkExceptions.getErrorMessage(failure),
          requestState: RequestState.error,
        ),
      ),
      (success) => emit(
        state.copyWith(
          data: success.data ?? const [],
          requestState: handleLoadedResponse(success.data ?? const []),
        ),
      ),
    );
  }
}

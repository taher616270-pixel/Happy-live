import 'package:general/src/features/agency/agency_params.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/agency/agency.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/features/agency/agency_params.dart';

part 'join_to_agency_event.dart';

part 'join_to_agency_state.dart';

class JoinToAgenciesBloc
    extends Bloc<BaseJoinToAgencyEvent, JoinToAgencyState> {
  final JoinToAgencyUC joinToAgencyUC;

  JoinToAgenciesBloc({required this.joinToAgencyUC})
    : super(const JoinToAgencyState()) {
    on<JoinToAgencyEvent>((event, emit) async {
      emit(state.copyWith(state: RequestState.loading));

      final result = await joinToAgencyUC(
        JoinAgencyParam(
          agencyId: event.agencyId,
          whatsAppNum: event.whatsAppNum,
        ),
      );
      di<AgencySearchBloc>().add(JoinAgencyLocalEvent(event.agencyId));
      di<ShowAgencyBloc>().add(const JoinShowAgencyLocalEvent());

      result.fold(
        (left) {
          emit(
            state.copyWith(
              state: RequestState.error,
              message: NetworkExceptions.getErrorMessage(left),
            ),
          );

          AppToast.error(event.context, state.message ?? '');
        },
        (right) {
          AppToast.success(event.context, state.message ?? '');

          di<AgencySearchBloc>().add(JoinAgencyLocalEvent(event.agencyId));
          di<ShowAgencyBloc>().add(const JoinShowAgencyLocalEvent());

          // MyDataModel.myAgencyModel is only populated at login/fetch-my-data
          // time and is never touched by this join flow otherwise — refresh it
          // now so every screen reading MyDataModel.getInstance().myAgencyModel
          // (host center, withdraw gate, agency-match checks) sees the new
          // agency immediately instead of stale/empty data until next relaunch.
          di<FetchUserDataBloc>().add(const FetchMyDataEvent(isLoading: false));

          emit(
            state.copyWith(state: RequestState.loaded, message: right.message),
          );
        },
      );
    });
  }
}

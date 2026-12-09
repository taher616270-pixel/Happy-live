import 'package:general/src/core/index.dart';
import 'package:general/src/features/agency/agency.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';

part 'leave_agency_event.dart';

part 'leave_agency_state.dart';

class LeaveAgencyBloc extends Bloc<BaseLeaveAgencyEvent, LeaveAgencyState> {
  final LeaveAgencyUC leaveAgencyUC;

  LeaveAgencyBloc({required this.leaveAgencyUC})
    : super(const LeaveAgencyState()) {
    on<LeaveAgencyEvent>((event, emit) async {
      emit(state.copyWith(state: RequestState.loading));

      final result = await leaveAgencyUC();

      result.fold(
        (left) {
          emit(
            state.copyWith(
              state: RequestState.error,
              error: NetworkExceptions.getErrorMessage(left),
            ),
          );

          AppToast.success(event.context, state.message ?? '');
        },
        (right) {
          emit(
            state.copyWith(state: RequestState.loaded, message: right.message),
          );

          // MyDataModel.myAgencyModel is only populated at login/fetch-my-data
          // time and is never cleared by this leave flow otherwise — refresh it
          // now so every screen reading MyDataModel.getInstance().myAgencyModel
          // (host center, withdraw gate, agency-match checks) immediately sees
          // the user has left instead of stale agency data until next relaunch.
          di<FetchUserDataBloc>().add(const FetchMyDataEvent(isLoading: false));

          Navigator.pop(event.context);
          AppToast.success(event.context, right.message);
        },
      );
    });
  }
}

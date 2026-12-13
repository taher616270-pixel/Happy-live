import 'package:general/src/features/agency/domain/my_agency.dart';
import 'package:general/src/features/agency/agency_params.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/agency/agency.dart';

import '../../../../data/model/information_agency_model.dart';
import 'package:general/src/features/agency/agency_params.dart';

part 'information_agency_event.dart';

part 'information_agency_state.dart';

/// The agency id the profile holds, or null when it holds none.
String? ownAgencyId() {
  final int? id = MyDataModel.getInstance().myAgencyModel?.id;
  return (id == null || id <= 0) ? null : id.toString();
}

class InformationAgencyBloc
    extends Bloc<BaseInformationAgencyEvent, InformationAgencyState> {
  final InformationAgencyUC informationAgencyUC;

  InformationAgencyBloc({required this.informationAgencyUC})
      : super(const InformationAgencyState()) {
    on<InformationAgencyEvent>(_informationAgency);
    // on<EditAgencyInformationLocallyEvent>(_editAgencyInformationLocallyEvent);
    // on<EditAgentSalaryInformationLocallyEvent>(
    //     _editAgentSalaryInformationLocally);
  }

  Future<void> _informationAgency(InformationAgencyEvent event,
      Emitter<InformationAgencyState> emit) async {
    if (event.isFirstLoading == true) {
      emit(state.copyWith(requestState: RequestState.loading));
    }
    // The user's own agency comes from /my-data. When it is not there yet
    // (the profile was loaded before the agency was granted, or not at all)
    // there is no id to ask about: asking for another agency (the old `?? 1`)
    // returned 403 and the screen stayed empty (#1248).
    final String? agencyId = event.agencyId ?? ownAgencyId();
    if (agencyId == null) {
      emit(state.copyWith(
        requestState: RequestState.error,
        error: 'no agency in the profile',
      ));
      return;
    }
    final result = await informationAgencyUC(AgencyHistoryParam(
        month: event.month, year: event.year, agencyId: agencyId));
    result.fold(
      (failure) => emit(
        state.copyWith(
          requestState: handleErrorResponse(failure),
          error: NetworkExceptions.getErrorMessage(failure),
        ),
      ),
      (success) {
        int x = 0;
        if ((success.data?.img ?? '').isEmpty ||
            (success.data?.bio ?? '').isEmpty) {
          x = (state.rebuildForTheListner) + 1;
        }
        final isCurrentMonth = int.parse(event.month) == DateTime.now().month;
        final isCurrentYear = int.parse(event.year) == DateTime.now().year;
        final shouldUpdateNowStars = isCurrentMonth && isCurrentYear;

        emit(state.copyWith(
            month: event.month,
            year: event.year,
            requestState: RequestState.loaded,
            nowStars: shouldUpdateNowStars
                ? (success.data?.stars ?? [])
                : state.nowStars,
            nowAdmins: shouldUpdateNowStars
                ? (success.data?.admins ?? [])
                : state.nowAdmins,
            data: success.data ?? const InformationAgencyModel(),
            rebuildForTheListner: x));
      },
    );
  }

// void _editAgentSalaryInformationLocally(
//   EditAgentSalaryInformationLocallyEvent event,
//   Emitter<InformationAgencyState> emit,
// ) {
//   log('_editAgentSalaryInformationLocally 1: ${event.agentUsd}');
//   final int updatedAgentUsd =
//       (state.data?.agentSalary ?? event.agentUsd) - event.agentUsd;
//   log('_editAgentSalaryInformationLocally 2: $updatedAgentUsd');
//
//   final InformationAgencyEntity? updatedData =
//       state.data?.copyWith(agentSalary: updatedAgentUsd);
//   log('_editAgentSalaryInformationLocally 2: ${updatedData?.agentSalary}');
//
//   emit(state.copyWith(data: updatedData));
// }
}

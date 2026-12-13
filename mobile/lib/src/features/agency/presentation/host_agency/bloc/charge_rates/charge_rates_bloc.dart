import 'package:general/src/core/index.dart';
import 'package:general/src/features/agency/data/model/charge_rates_model.dart';
import 'package:general/src/features/agency/domain/use_case/get_charge_rates_use_case.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/charge_rates/charge_rates_event.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/charge_rates/charge_rates_state.dart';

class ChargeRatesBloc extends Bloc<ChargeRatesEvent, ChargeRatesState> {
  final GetChargeRatesUseCase getChargeRatesUseCase;

  ChargeRatesBloc({required this.getChargeRatesUseCase})
      : super(const ChargeRatesState()) {
    on<GetChargeRatesEvent>(_onGetChargeRates);
  }

  Future<void> _onGetChargeRates(
    GetChargeRatesEvent event,
    Emitter<ChargeRatesState> emit,
  ) async {
    emit(state.copyWith(reqState: RequestState.loading));
    final result = await getChargeRatesUseCase();
    result.fold(
      (left) => emit(
        state.copyWith(
          reqState: handleErrorResponse(left),
          message: NetworkExceptions.getErrorMessage(left),
        ),
      ),
      (right) => emit(
        state.copyWith(
          data: right.data,
          reqState: handleLoadedResponse<ChargeRatesModel>(right.data),
        ),
      ),
    );
  }
}

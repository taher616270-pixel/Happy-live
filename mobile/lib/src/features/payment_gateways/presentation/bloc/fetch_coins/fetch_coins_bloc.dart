import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/payment_gateways/data/model/coins_model.dart';
import 'package:general/src/features/payment_gateways/domain/use_case/get_coins_use_case.dart';
import 'package:general/src/features/payment_gateways/presentation/bloc/fetch_coins/fetch_coins_event.dart';
import 'package:general/src/features/payment_gateways/presentation/bloc/fetch_coins/fetch_coins_state.dart';

class FetchCoinsBloc extends Bloc<BaseCoinsEvent, FetchCoinsState> {
  final GetCoinsUseCase getCoinsUseCase;

  FetchCoinsBloc({
    required this.getCoinsUseCase,
  }) : super(const FetchCoinsState()) {

    on<FetchCoinsEvent>((event, emit) async {
      if (event.type == 'shipping') {
        emit(state.copyWith(shippingReqState: RequestState.loading));
        final result = await getCoinsUseCase(event.type);
        result.fold(
              (left) => emit(
            state.copyWith(
              shippingError: NetworkExceptions.getErrorMessage(left),
              shippingReqState: handleErrorResponse(left),
            ),
          ),
              (right) {
            emit(
              state.copyWith(
                shippingData: right.data,
                shippingReqState: handleLoadedResponse<List<PaymentGatewayModel>>(right.data),
              ),
            );
            Places.call('wallet.balance', {'op': 'refresh'});
          },
        );
      } else {
        // Normal coins case
        emit(state.copyWith(reqState: RequestState.loading));
        final result = await getCoinsUseCase(event.type);
        result.fold(
              (left) => emit(
            state.copyWith(
              error: NetworkExceptions.getErrorMessage(left),
              reqState: handleErrorResponse(left),
            ),
          ),
              (right) {
            emit(
              state.copyWith(
                data: right.data,
                reqState: handleLoadedResponse<List<PaymentGatewayModel>>(right.data),
              ),
            );
            Places.call('wallet.balance', {'op': 'refresh'});
          },
        );
      }
    });

    on<CheckBoxEvent>((event, emit) async {
      emit(state.copyWith(isChecked: event.isChecked));

    });

  }
}

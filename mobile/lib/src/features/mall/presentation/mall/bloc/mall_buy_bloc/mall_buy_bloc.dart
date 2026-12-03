import 'package:general/src/components/idempotency_key/idempotency_key.dart';
import 'dart:async';
import 'package:bloc_concurrency/bloc_concurrency.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/mall/mall.dart';
part 'mall_buy_event.dart';
part 'mall_buy_state.dart';

class MallBuyBloc extends Bloc<MallBuyEvent, MallBuyState> {
  final BuyFromMallUseCase buyUseCase;
  MallBuyBloc({required this.buyUseCase}) : super(BuyInitial()) {
    // a#120 (Maryam's 3rd review): a real lock, not just the disabled
    // button — see BuyVipBloc for the reasoning.
    on<BuyItemEvent>(buy, transformer: droppable());
    on<BuyKindItemEvent>(buyKindItem, transformer: droppable());
  }

  FutureOr<void> buy(BuyItemEvent event, Emitter<MallBuyState> emit) async {
    emit(BuyLoadingState());
    final result = await buyUseCase((
      id: event.idItem,
      idempotencyKey: event.idempotencyKey,
    ));

    result.fold(
      (left) => emit(BuyErrorState(
          massage: NetworkExceptions.getErrorMessage(left),
          price: event.price)),
      (right) => emit(BuySuccessState(massage: right.message)),
    );
  }

  /// A purchase through the kind's own endpoint (its own), registered by the kind's feature.
  FutureOr<void> buyKindItem(
      BuyKindItemEvent event, Emitter<MallBuyState> emit) async {
    final kind = StoreKinds.of(event.wareType);
    final request = kind?.buy(event.idItem, event.idempotencyKey);
    if (kind == null || request == null) return;
    emit(BuyLoadingState());
    final result = await request;

    result.fold(
      // A refusal that means the list is out of date (the value was taken, or is no longer for sale: nothing charged)
      // reloads the tab; any other failure, a duplicate request (idempotency) included, is just the failure.
      (left) => emit(kind.isReservedFailure(left)
          ? BuyErrorState(
              massage: kind.reservedMessage(),
              price: event.price,
              reloadWareType: event.wareType)
          : BuyErrorState(
              massage: NetworkExceptions.getErrorMessage(left),
              price: event.price)),
      (right) => emit(BuySuccessState(massage: right.message)),
    );
  }
}
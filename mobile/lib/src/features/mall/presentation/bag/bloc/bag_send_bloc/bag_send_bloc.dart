import 'dart:async';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/mall/mall.dart';
import 'package:general/src/features/mall/bag_params.dart';

part 'bag_send_event.dart';
part 'bag_send_state.dart';

class BagSendBloc extends Bloc<BagSendEvent, BagSendState> {
  final SendFromBagUseCase sendUseCase;

  BagSendBloc({required this.sendUseCase}) : super(BagSendInitial()) {
    on<SendBagItemEvent>(send);
  }
  FutureOr<void> send(SendBagItemEvent event,Emitter<BagSendState> emit)async{
    emit(SendLoadingState());
    AppToast.show(event.context, StringManager.loading, tone: AppToastTone.success, loading: true);

    final result = await sendUseCase(event.param);
    result.fold((l){
      emit(SendErrorState(message: NetworkExceptions.getErrorMessage(l)));
      AppToast.error(event.context, NetworkExceptions.getErrorMessage(l));

    }, (r){
      emit(SendSuccessState(message: r.message));
      AppToast.success(event.context, r.message);
    });

  }
}

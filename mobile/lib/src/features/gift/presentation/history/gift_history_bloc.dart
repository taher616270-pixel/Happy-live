

import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/data/gift_history_remote.dart';
import 'package:general/src/features/gift/presentation/history/gift_history_event.dart';
import 'package:general/src/features/gift/presentation/history/gift_history_state.dart';

import 'package:general/src/components/utd_stream/received_item_model.dart';






class GiftHistoryBloc extends Bloc<GiftHistoryEvent, GiftHistoryState> {
  final GiftHistoryRemote remote;
  GiftHistoryBloc({required this.remote}) : super(const GiftHistoryState()) {
    on<GetGiftHistory>((event, emit)async {
      final bool alreadyLoadedForUser = !event.force &&
          state.lastLoadedId == event.id &&
          (state.requestState == RequestState.loaded ||
              state.requestState == RequestState.empty);
      if (alreadyLoadedForUser) {
        return;
      }
       emit(state.copyWith(requestState: RequestState.loading));
      final result = await execute<BaseResponse<List<ReceivedItemModel>>>(() => remote.fetch(event.id));

      result.fold(
          (l) => emit(state.copyWith(
            requestState: RequestState.error,
            errorMessage: l,
              )),
          (r) =>
              emit(state.copyWith(giftModel:r.data??[],requestState:handleLoadedResponse<List<ReceivedItemModel>>(r.data),lastLoadedId: event.id)));

    });
  }
}

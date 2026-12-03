import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/data/model/gift_supporter.dart';
import 'package:general/src/features/gift/data/gift_supporters_remote.dart';
import 'package:general/src/features/gift/data/model/gift_supporters_model.dart';
import 'package:general/src/features/gift/presentation/supporters/supporters_event.dart';
import 'package:general/src/features/gift/presentation/supporters/supporters_state.dart';

class GiftSupportersBloc extends Bloc<GiftSupportersEvent, GiftSupportersState> {
  final GiftSupportersRemote remote;

  GiftSupportersBloc({required this.remote}) : super(const GiftSupportersState()) {
    on<GetGiftSupporters>((event, emit) async {
      if ((state.requestState == RequestState.loaded || state.requestState == RequestState.empty) &&
          state.loadedUserId == event.userId) {
        return;
      }
      emit(state.copyWith(requestState: RequestState.loading));
      final result = await execute<BaseResponse<GiftSupportersModel>>(() => remote.fetch(event.userId));

      result.fold(
        (left) => emit(state.copyWith(
          requestState: handleErrorResponse(left),
          message: NetworkExceptions.getErrorMessage(left),
        )),
        (right) {
          final data = right.data;
          emit(state.copyWith(
            supporters: data,
            loadedUserId: event.userId,
            requestState: handleLoadedResponse<List<GiftSupporter>>([...?data?.topUser, ...?data?.otherUsers]),
          ));
        },
      );
    });
  }
}

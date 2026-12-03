import 'package:general/src/core/index.dart';
import 'package:general/src/features/live/engine/live_handler/live_handler_events.dart';
import 'package:general/src/features/live/engine/live_handler/live_handler_states.dart';
import 'package:general/src/features/live/engine/use_case/enter_live_uc.dart';

class LiveHandlerBloc extends Bloc<LiveHandlerEvents, LiveHandlerStates> {
  final EnterLiveUC enterRoomUC;

  LiveHandlerBloc({required this.enterRoomUC})
      : super(InitialHandlerLiveStates()) {
    on<EnterLiveEvent>(
      (event, emit) async {
        emit(EnterLiveLoading());
        final result = await enterRoomUC(event.streamId);
        result.fold(
          (left) {
            emit(
              EnterLiveErrorMessageState(
                errorMessage: NetworkExceptions.getErrorMessage(left),
              ),
            );
          },
          (right) {
            // BaseResponse.data is nullable (data:null bodies). Force-unwrapping
            // here throws on the success branch and the room entry silently hangs
            // (no success, no error). Route a null body to the error state.
            final room = right.data;
            if (room == null) {
              emit(
                EnterLiveErrorMessageState(
                  errorMessage: StringManager.someThingWentWrong.tr(),
                ),
              );
              return;
            }
            emit(EnterLiveSuccesMessageState(room: room));
          },
        );
      },
    );

    on<EmitCachedLiveDataEvent>(
      (event, emit) {
        emit(EnterLiveSuccesMessageState(room: event.room));
      },
    );

    on<ResetLiveHandlerEvent>(
      (event, emit) {
        emit(InitialHandlerLiveStates());
      },
    );
  }
}

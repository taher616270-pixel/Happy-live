import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/engine/use_case/lock_comments_uc.dart';
import 'package:general/src/features/room/engine/on_room/on_room_events.dart';
import 'package:general/src/features/room/engine/on_room/on_room_states.dart';
import 'package:general/src/features/room/engine/use_case/remove_pass_room_uc.dart';
import 'package:general/src/features/room/room_params.dart';

class OnRoomBloc extends Bloc<OnRoomEvents, OnRoomStates> {
  final RemovePassRoomUC removePassRoomUC;
  final UnLockCommentsUC unLockCommentsUC;
  final LockCommentsUC lockCommentsUC;

  static OnRoomBloc get(context) => BlocProvider.of(context);

  OnRoomBloc({
    required this.removePassRoomUC,
    required this.lockCommentsUC,
    required this.unLockCommentsUC,
  }) : super(const OnRoomInitialState()) {
    on<InitRoomEvent>((event, emit) async {
      emit(const OnRoomInitialState());
    });

    on<RemovePassRoomEvent>(
      (event, emit) async {
        final result = await removePassRoomUC.call(event.roomId);

        result.fold(
          (left) => emit(RemovePassRoomErrorState(
              message: NetworkExceptions.getErrorMessage(left))),
          (right) => emit(RemovePassRoomSucssesState(
              message: RoomStrings.youRemoveYourPassword.tr())),
        );
      },
    );

    on<LockCommentsEvent>(
      ((event, emit) async {
        emit(LockCommentsLoadingState());
        final result = await lockCommentsUC
            .call(LockCommentsParameter(roomId: event.roomId, status: 1));

        result.fold(
          (left) => emit(LockCommentsErrorState(
              message: NetworkExceptions.getErrorMessage(left))),
          (right) => emit(LockCommentsSuccessState(message: right)),
        );
      }),
    );

    on<UnLockCommentsEvent>(
      ((event, emit) async {
        emit(UnLockCommentsLoadingState());
        final result = await unLockCommentsUC.call(
          LockCommentsParameter(
            roomId: event.roomId,
            status: 0,
          ),
        );

        result.fold(
          (left) => emit(UnLockCommentsErrorState(
              message: NetworkExceptions.getErrorMessage(left))),
          (right) => emit(UnLockCommentsSuccessState(message: right)),
        );
      }),
    );
  }
}

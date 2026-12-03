import 'package:general/src/core/base/sign_out_hooks.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/realtime/realtime_link.dart';
import 'package:general/src/core/services/auth_service.dart';
import 'package:general/src/features/setting/domain/entities/delete_account_reason_entity.dart';
import 'package:general/src/features/setting/domain/use_case/delete_account_reasons_uc.dart';
import 'package:general/src/features/setting/domain/use_case/delete_account_uc.dart';

part 'delete_account_event.dart';
part 'delete_account_state.dart';

class DeleteAccountBloc
    extends Bloc<BaseDeleteAccountEvent, DeleteAccountState> {
  final DeleteAccountUc deleteAccountUc;
  final DeleteAccountReasonsUc deleteAccountReasonsUc;

  DeleteAccountBloc({
    required this.deleteAccountUc,
    required this.deleteAccountReasonsUc,
  }) : super(const DeleteAccountState()) {
    on<LoadDeleteReasonsEvent>((event, emit) async {
      emit(state.copyWith(reasonsState: RequestState.loading));

      final result = await deleteAccountReasonsUc();

      result.fold(
        // A reason is a nicety, not a precondition: if the list cannot be
        // fetched the screen still deletes, just without one.
        (left) => emit(state.copyWith(reasonsState: RequestState.error)),
        (right) => emit(state.copyWith(
          reasons: right.data ?? const [],
          reasonsState: RequestState.loaded,
        )),
      );
    });

    on<SelectDeleteReasonEvent>((event, emit) {
      emit(state.copyWith(selectedReasonId: event.reasonId));
    });

    on<DeleteAccountEvent>((event, emit) async {
      emit(state.copyWith(requestState: RequestState.loading));

      final result = await deleteAccountUc(state.selectedReasonId);

      await result.fold<Future<void>>(
        (left) async {
          emit(state.copyWith(
            requestState: handleErrorResponse(left),
            message: NetworkExceptions.getErrorMessage(left),
          ));
        },
        (right) async {
          // The same local teardown as signing out, finished before the screen
          // is told it can leave: the realtime link of a deleted account must
          // not stay open, and the screen must not race the reset.
          await RealtimeLinks.stop();
          AuthService().clearToken();
          BanService.clear();
          const MyDataModel().clearInstance();
          await SignOutHooks.run();
          await DependencyInjectionService.reset();
          await DependencyInjectionService.init();
          emit(
            state.copyWith(
              requestState: handleLoadedResponse<String>(right),
              message: right,
            ),
          );
        },
      );
    });

    on<SelectToReadEvent>((event, emit) {
      emit(state.copyWith(isActive: event.isActive));
    });
  }
}

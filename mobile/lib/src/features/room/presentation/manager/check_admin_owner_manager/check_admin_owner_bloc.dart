import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/domain/use_case/check_admin_owner_uc.dart';
import 'package:general/src/features/room/room_params.dart';

part 'check_admin_owner_event.dart';
part 'check_admin_owner_state.dart';

class CheckAdminOwnerBloc
    extends Bloc<BaseCheckAdminOwnerEvent, CheckAdminOwnerState> {
  final CheckAdminOwnerUc _checkAdminOwnerUc;

  CheckAdminOwnerBloc(this._checkAdminOwnerUc)
      : super(const CheckAdminOwnerState()) {
    on<CheckAdminOwnerEvent>((event, emit) async {
      final result = await _checkAdminOwnerUc(
        event.params,
      );
      result.fold(
        (l) {
          emit(state.copyWith(
              requestState: RequestState.error,
              message: NetworkExceptions.getErrorMessage(l)));
          AppToast.error(event.context, NetworkExceptions.getErrorMessage(l));
        },
        (r) {
          emit(state.copyWith(
              requestState: RequestState.loaded, message: r.message));
          event.callback!();
        },
      );
    });
  }
}

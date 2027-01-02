import 'dart:async';
import 'package:general/src/features/invitation/domain/entities/earn_invite_entity.dart';
import 'package:general/src/features/invitation/domain/entities/invite_user_entity.dart';
import 'package:general/src/features/invitation/domain/use_case/add_invitation_code.dart';
import 'package:general/src/features/invitation/domain/use_case/explain_invitation_us.dart';
import 'package:general/src/features/invitation/domain/use_case/extract_invite_coins_us.dart';
import 'package:general/src/features/invitation/domain/use_case/get_invite_user_us.dart';
import 'package:general/src/features/invitation/domain/use_case/get_my_earn_invite.dart';
import 'package:general/src/core/index.dart';

part 'invite_event.dart';

part 'invite_state.dart';

class SendInviteBloc extends Bloc<BaseInviteEvent, SendInviteState> {
  final GetMyEarnInviteUseCase getMyEarnInviteUseCase;
  final GetInviteUserUseCase getEarnInviteUserUseCase;
  final ExplainInviteUseCase explainInviteUseCase;
  final AddInviteCodeUseCase addInviteCodeUseCase;
  final ExtractInviteCoinsUseCase extractInviteCoinsUseCase;

  SendInviteBloc({
    required this.getMyEarnInviteUseCase,
    required this.getEarnInviteUserUseCase,
    required this.explainInviteUseCase,
    required this.addInviteCodeUseCase,
    required this.extractInviteCoinsUseCase,
  }) : super(const SendInviteState()) {
    on<GetMyEarnInviteEvent>(_getMyEarnInvite);
    on<GetEarnInviteUserEvent>(_getEarnInviteUser);
    on<ExplainInviteEvent>(_explainInvite);
    on<AddInviteEvent>(_addInvite);
    on<ExtractInviteCoinsEvent>(_extractInviteCoins);
  }

  FutureOr<void> _getMyEarnInvite(
      GetMyEarnInviteEvent event, Emitter<SendInviteState> emit) async {
    emit(state.copyWith(getMyEarnInviteRequest: RequestState.loading));
    final result = await getMyEarnInviteUseCase();

    result.fold(
      (left) => emit(
        state.copyWith(
          getMyEarnInviteRequest: handleErrorResponse(left),
          getMyEarnInvitesError: NetworkExceptions.getErrorMessage(left),
        ),
      ),
      (right) async {
        emit(
          state.copyWith(
            getMyEarnInviteRequest: handleLoadedResponse(right.data),
            getMyEarnInviteSuccess: right.data,
          ),
        );
      },
    );
  }

  FutureOr<void> _getEarnInviteUser(
      GetEarnInviteUserEvent event, Emitter<SendInviteState> emit) async {
    emit(state.copyWith(getInviteUserRequest: RequestState.loading));
    final result = await getEarnInviteUserUseCase();

    result.fold(
      (left) => emit(
        state.copyWith(
          getInviteUserRequest: handleErrorResponse(left),
          getInviteUserError: NetworkExceptions.getErrorMessage(left),
        ),
      ),
      (right) async {
        emit(
          state.copyWith(
            getInviteUserRequest: handleLoadedResponse(right.data),
            getInviteUserSuccess: right.data,
          ),
        );
      },
    );
  }

  FutureOr<void> _explainInvite(
      ExplainInviteEvent event, Emitter<SendInviteState> emit) async {
    emit(state.copyWith(explainInviteRequest: RequestState.loading));
    final result = await explainInviteUseCase();

    result.fold(
      (left) => emit(
        state.copyWith(
          explainInviteRequest: handleErrorResponse(left),
          explainInviteMessage: NetworkExceptions.getErrorMessage(left),
        ),
      ),
      (right) async {
        emit(
          state.copyWith(
            explainInviteRequest: handleLoadedResponse(right.data),
            explainInviteSuccess: right.data,
          ),
        );
      },
    );
  }

  FutureOr<void> _addInvite(
      AddInviteEvent event, Emitter<SendInviteState> emit) async {
    emit(state.copyWith(addInviteRequest: RequestState.loading));
    final result = await addInviteCodeUseCase(event.code);

    result.fold(
      (left) => emit(
        state.copyWith(
          addInviteRequest: handleErrorResponse(left),
          addInviteMessage: NetworkExceptions.getErrorMessage(left),
        ),
      ),
      (right) async {
        emit(
          state.copyWith(
            addInviteRequest: handleLoadedResponse(right.data),
            addInviteSuccess: right.data,
            addInviteMessage: right.message,
          ),
        );
      },
    );
  }

  FutureOr<void> _extractInviteCoins(
      ExtractInviteCoinsEvent event, Emitter<SendInviteState> emit) async {
    if (state.extractCoinsRequest.isLoading) return;
    emit(state.copyWith(extractCoinsRequest: RequestState.loading));
    final result = await extractInviteCoinsUseCase();

    await result.fold(
      (left) async => emit(
        state.copyWith(
          extractCoinsRequest: handleErrorResponse(left),
          extractCoinsMessage: NetworkExceptions.getErrorMessage(left),
        ),
      ),
      (right) async {
        emit(
          state.copyWith(
            extractCoinsRequest: handleLoadedResponse(right.data),
            extractCoinsMessage: right.message,
          ),
        );
        add(GetMyEarnInviteEvent());
      },
    );
  }
}

import 'package:general/src/features/account_switch/data/account_tokens.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/account_switch/data/model/my_accounts_model.dart';
import 'package:general/src/features/account_switch/domain/entities/linked_account_entity.dart';
import 'package:general/src/features/account_switch/domain/use_case/account_switch_uc.dart';

part 'switch_accounts_event.dart';
part 'switch_accounts_state.dart';

/// The accounts-linked-to-this-device screen (#113): list ([fetch]), link a
/// new one ([addAccount]) and switch into one already linked ([switchTo]).
///
class SwitchAccountsBloc
    extends Bloc<SwitchAccountsEvent, SwitchAccountsState> {
  final GetMyAccountsUC _getMyAccountsUC;
  final AddAccountUC _addAccountUC;
  final SwitchAccountUC _switchAccountUC;

  SwitchAccountsBloc({
    required GetMyAccountsUC getMyAccountsUC,
    required AddAccountUC addAccountUC,
    required SwitchAccountUC switchAccountUC,
  })  : _getMyAccountsUC = getMyAccountsUC,
        _addAccountUC = addAccountUC,
        _switchAccountUC = switchAccountUC,
        super(const SwitchAccountsState()) {
    on<FetchMyAccountsEvent>(_fetch);
    on<AddAccountEvent>(_addAccount);
    on<SwitchToAccountEvent>(_switchTo);
  }

  Future<void> _fetch(
    FetchMyAccountsEvent event,
    Emitter<SwitchAccountsState> emit,
  ) async {
    emit(state.copyWith(listState: RequestState.loading));
    final result = await _getMyAccountsUC();
    result.fold(
      (left) => emit(state.copyWith(
        listState: RequestState.error,
        message: NetworkExceptions.getErrorMessage(left),
      )),
      (right) => emit(state.copyWith(
        listState: RequestState.loaded,
        accounts: right.data,
      )),
    );
  }

  /// The account was signed in by a login method that opens no session
  /// (`AddedAccountCredentials`, or the email form), so this only has to link
  /// it server-side with its token and, once that worked, remember the token
  /// exactly where [_switchTo] reads it back from
  /// ([AccountTokens.save]). A refused link keeps nothing.
  /// The server accepts only the account's own live session token.
  Future<void> _addAccount(
    AddAccountEvent event,
    Emitter<SwitchAccountsState> emit,
  ) async {
    if (event.authToken.isEmpty) {
      emit(state.copyWith(
        addState: RequestState.error,
        message: StringManager.someWrong.tr(),
      ));
      return;
    }
    emit(state.copyWith(addState: RequestState.loading));

    final linkResult = await _addAccountUC(event.authToken);
    await linkResult.fold(
      (left) async => emit(state.copyWith(
        addState: RequestState.error,
        message: NetworkExceptions.getErrorMessage(left),
      )),
      (right) async {
        await AccountTokens.save(
          token: event.authToken,
          accountId: event.accountId.toString(),
        );
        emit(state.copyWith(
          addState: RequestState.loaded,
          accounts: right.data,
        ));
      },
    );
  }

  /// The `token` `switch-account` verifies is whatever this device last saved
  /// for that account — set the moment it was added ([_addAccount]) and
  /// refreshed here on every successful switch. Never asks the server for it;
  /// there is no endpoint that hands out another account's token.
  Future<void> _switchTo(
    SwitchToAccountEvent event,
    Emitter<SwitchAccountsState> emit,
  ) async {
    final savedToken =
        await AccountTokens.get(event.account.id.toString());
    if (savedToken == null || savedToken.isEmpty) {
      emit(state.copyWith(
        switchState: RequestState.error,
        message: StringManager.someWrong.tr(),
      ));
      return;
    }

    emit(state.copyWith(switchState: RequestState.loading));
    final result = await _switchAccountUC(
      SwitchAccountParam(key: event.account.key, token: savedToken),
    );

    await result.fold(
      (left) async => emit(state.copyWith(
        switchState: RequestState.error,
        message: NetworkExceptions.getErrorMessage(left),
      )),
      (right) async {
        final switched = right.data;
        if (switched == null) {
          emit(state.copyWith(
            switchState: RequestState.error,
            message: StringManager.someWrong.tr(),
          ));
          return;
        }
        await AccountTokens.save(
          token: switched.authToken,
          accountId: switched.id.toString(),
        );
        await Methods.saveUserToken(token_: switched.authToken);
        emit(state.copyWith(switchState: RequestState.loaded));

        // Same reset sequence LoginBloc runs on a fresh sign-in — a switch IS
        // a fresh session, just one the user already owns.
        const MyDataModel().clearInstance();
        // The switched-to account is now the current one and its token is
        // saved above, so the features are told only after the rebuild.
        await DependencyInjectionService.reset(
          newAccountId: switched.id.toString(),
        );
        await DependencyInjectionService.init();
        if (event.context.mounted) {
          event.context.pushNamedAndRemoveUntil(Routes.layout);
        }
      },
    );
  }
}

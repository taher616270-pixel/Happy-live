part of 'switch_accounts_bloc.dart';

class SwitchAccountsState extends Equatable {
  final RequestState listState;
  final RequestState addState;
  final RequestState switchState;
  final String message;
  final MyAccountsModel? accounts;

  const SwitchAccountsState({
    this.listState = RequestState.idle,
    this.addState = RequestState.idle,
    this.switchState = RequestState.idle,
    this.message = '',
    this.accounts,
  });

  SwitchAccountsState copyWith({
    RequestState? listState,
    RequestState? addState,
    RequestState? switchState,
    String? message,
    MyAccountsModel? accounts,
  }) {
    return SwitchAccountsState(
      listState: listState ?? this.listState,
      addState: addState ?? this.addState,
      switchState: switchState ?? this.switchState,
      message: message ?? this.message,
      accounts: accounts ?? this.accounts,
    );
  }

  @override
  List<Object?> get props =>
      [listState, addState, switchState, message, accounts];
}

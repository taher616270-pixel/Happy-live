part of 'switch_accounts_bloc.dart';

sealed class SwitchAccountsEvent extends Equatable {
  const SwitchAccountsEvent();

  @override
  List<Object?> get props => [];
}

final class FetchMyAccountsEvent extends SwitchAccountsEvent {
  const FetchMyAccountsEvent();
}

/// The account to link, already signed in by one of the login methods
/// (without opening a session): its id and its own session token.
final class AddAccountEvent extends SwitchAccountsEvent {
  final int accountId;
  final String authToken;

  const AddAccountEvent({required this.accountId, required this.authToken});

  @override
  List<Object?> get props => [accountId, authToken];
}

final class SwitchToAccountEvent extends SwitchAccountsEvent {
  final BuildContext context;
  final LinkedAccountEntity account;

  const SwitchToAccountEvent({required this.context, required this.account});

  @override
  List<Object?> get props => [context, account];
}

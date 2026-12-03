import 'package:general/src/core/index.dart';

/// Endpoints owned by the account_switch feature (moved out of the base constants).
abstract final class AccountSwitchEndPoints {
  // Account switching (feature account_switch): accounts are linked only by
  // add-account with the other account's own token.
  static String get myAccounts => "${EndPoints.baseURL}/my-accounts";
  static String get addAccount => "${EndPoints.baseURL}/add-account";
  static String get switchAccount => "${EndPoints.baseURL}/switch-account";
}

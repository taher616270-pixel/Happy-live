import 'package:general/src/core/index.dart';

/// Endpoints owned by the invitation feature (moved out of the base constants).
abstract final class InvitationEndPoints {
  /// The typed code is one query value whatever it holds: a `&` or a `#` in it must not start another parameter or a fragment.
  static String addInvitationCode(String code) =>
      "${EndPoints.baseURL}/add-code-invitation?code=${Uri.encodeQueryComponent(code)}";
  static String get invitationEarn => "${EndPoints.baseURL}/invitations/summary";
  static String get invitationUsersEarn => "${EndPoints.baseURL}/user-earn-from-invitation";
  static String get explainInvitation => "${EndPoints.baseURL}/explain-invitation";
  /// Manually extract the accumulated invitation commission into the main wallet.
  static String get invitationExtract => "${EndPoints.baseURL}/invitations/extract";
}

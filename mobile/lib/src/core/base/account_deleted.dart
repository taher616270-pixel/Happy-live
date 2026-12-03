import 'package:general/src/core/constants/end_points.dart';
import 'package:general/src/core/network/network_exceptions.dart';

/// What the server says when a sign-in belongs to an account the person deleted and can still bring back. Every name of the
/// contract is here, in one place, so the answer the server gives is one edit.
abstract final class AccountDeletedContract {
  const AccountDeletedContract._();

  /// The refusal's `code`.
  static const String code = 'account_deleted';

  /// The key that says until when the account can be restored (`YYYY-MM-DD`): in `data`, and at the top of the body too.
  static const String restoreUntilKey = 'restore_until';

  /// Brings the account back (POST email + password + device token): answered like a sign-in, so it opens the session.
  static String get restoreUrl => '${EndPoints.baseURL}/auth/restore-account';
}

/// A sign-in the server refused because the account is deleted but can come back.
class AccountDeletedNotice {
  const AccountDeletedNotice({this.restoreUntil});

  /// Null when the server did not say until when.
  final DateTime? restoreUntil;

  /// Null unless [failure] is that refusal.
  static AccountDeletedNotice? from(NetworkExceptions failure) {
    if (failure.serverCode != AccountDeletedContract.code) return null;
    final server = failure.server;
    final raw = server?.data[AccountDeletedContract.restoreUntilKey] ?? server?.body[AccountDeletedContract.restoreUntilKey];
    return AccountDeletedNotice(
      restoreUntil: raw == null ? null : DateTime.tryParse('$raw')?.toLocal(),
    );
  }
}

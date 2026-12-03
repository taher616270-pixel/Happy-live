import 'package:general/src/core/base/account_deleted.dart';
import 'package:general/src/core/index.dart';
import 'package:intl/intl.dart' as intl;

/// "Your account is deleted. You can restore it until <date>. Restore it?" Shown by every sign-in that the server refuses with the
/// account-deleted code (the email form here, the phone and the providers through the same call). True when the person chose to restore.
Future<bool> showAccountDeletedDialog(BuildContext context, AccountDeletedNotice notice) {
  final until = notice.restoreUntil;
  final body = until == null
      ? StringManager.accountDeletedNoDate.tr()
      : StringManager.accountDeletedUntil.tr(namedArgs: {'date': intl.DateFormat.yMMMd(Localizations.localeOf(context).toString()).format(until)});
  return AppConfirmDialog.show(
    context,
    title: StringManager.accountDeletedTitle.tr(),
    body: body,
    confirmLabel: StringManager.restore.tr(),
    cancelLabel: StringManager.cancel.tr(),
  );
}

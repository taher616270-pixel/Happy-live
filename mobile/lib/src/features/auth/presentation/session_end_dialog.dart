import 'package:general/src/core/index.dart';

/// The one place that turns a [SessionEndNotice] into user-facing copy, shared
/// by every intro variant so the three reasons cannot drift apart per theme.
@visibleForTesting
String sessionEndTitleKey(SessionEndNotice notice) {
  switch (notice.reason) {
    case SessionEndReason.anotherDevice:
      return StringManager.loggedInFromAnotherDevice;
    case SessionEndReason.banned:
      return StringManager.accountRestrictedTitle;
    case SessionEndReason.expired:
      return StringManager.sessionEndedTitle;
    case SessionEndReason.securityStorageReset:
      return StringManager.securityStorageResetTitle;
  }
}

/// The dialog body, already localized.
///
/// Only a ban shows the server's own text — the server localizes the reason and
/// the duration. The other two reasons have translated copy here; falling back
/// to the server string would put untranslated English ("Another device login
/// with your account", "Unauthenticated") in front of every non-English user.
@visibleForTesting
String sessionEndDescription(SessionEndNotice notice) {
  final detail = notice.detail?.trim() ?? '';
  if (notice.reason == SessionEndReason.banned && detail.isNotEmpty) {
    return detail;
  }
  switch (notice.reason) {
    case SessionEndReason.anotherDevice:
      return StringManager.loggedInFromAnotherDeviceDesc.tr();
    case SessionEndReason.banned:
    case SessionEndReason.expired:
      return StringManager.sessionExpired.tr();
    case SessionEndReason.securityStorageReset:
      return StringManager.securityStorageResetDesc.tr();
  }
}

/// The dialog title as shown: the server's own for a second-device sign-in
/// when it sent one, else the translated app text.
@visibleForTesting
String sessionEndTitleText(SessionEndNotice notice) =>
    notice.reason == SessionEndReason.anotherDevice &&
            (notice.title ?? '').isNotEmpty
        ? notice.title!
        : sessionEndTitleKey(notice).tr();

/// The dialog body as shown, with the same server-first rule.
@visibleForTesting
String sessionEndBodyText(SessionEndNotice notice) =>
    notice.reason == SessionEndReason.anotherDevice &&
            (notice.body ?? '').isNotEmpty
        ? notice.body!
        : sessionEndDescription(notice);

/// Announces [notice] once the intro page has settled, and no-ops when the page
/// left the tree in the meantime.
void showSessionEndDialog(BuildContext context, SessionEndNotice notice) {
  AppDialog.open(
    context: context,
    builder: (_) => AppDialog.animated(
      title: sessionEndTitleText(notice),
      description: sessionEndBodyText(notice),
      isHideConfirm: true,
    ),
  );
}

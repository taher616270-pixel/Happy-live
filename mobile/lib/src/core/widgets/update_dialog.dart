import 'package:general/src/core/index.dart';
import 'package:general/src/core/network/server_message.dart';

/// The update notice, built on [AppDialog]. A forced update has one button and
/// no way out; an optional one adds "Maybe later".
class ForceUpdateDialog extends StatelessWidget {
  /// True when the panel gave the store link the button opens.
  static bool get hasStoreLink => ConstantsManager.appURL.trim().isNotEmpty;

  /// The one way the update dialog is opened (sign-in screen and layout alike).
  /// A forced update cannot be dismissed at all while there is a link to update
  /// from; an optional one can, by tapping outside or going back. With no link
  /// the button has nothing to open and is off, so even a forced notice can be
  /// closed: a screen with no way out and no way to update locks the user in.
  static Future<void> show(
    BuildContext context, {
    required bool isForce,
    ServerNotice? notice,
  }) {
    final bool canOpenStore = hasStoreLink;
    final bool locked = isForce && canOpenStore;
    return AppDialog.open(
      context: context,
      barrierDismissible: !locked,
      barrierColor: ColorManager.dialogScrim,
      builder: (_) => PopScope(
        canPop: !locked,
        child: ForceUpdateDialog(
          description: StringManager.updatDesc.tr(),
          isOptionalUpdate: !isForce,
          notice: notice,
          canOpenStore: canOpenStore,
          onConfirm: () => Methods.openUrl(ConstantsManager.appURL),
        ),
      ),
    );
  }

  final String description;
  final bool isOptionalUpdate;
  final VoidCallback onConfirm;

  /// False when the panel gave no store link: the update button is off and a line says the update comes from the store.
  final bool canOpenStore;

  /// The wording the panel set (`update_notice`); a missing part shows the
  /// app's own translated text.
  final ServerNotice? notice;

  const ForceUpdateDialog({
    super.key,
    this.description = StringManager.updatDesc,
    required this.isOptionalUpdate,
    required this.onConfirm,
    this.canOpenStore = true,
    this.notice,
  });

  @override
  Widget build(BuildContext context) {
    final bool isForce = !isOptionalUpdate;
    if (isForce) ConstantsManager.isOptionalUpdate = false;

    final String title =
        notice?.title ??
        (isForce
            ? StringManager.updateForcedTitle.tr()
            : StringManager.updateOptionalTitle.tr());
    final String subtitle =
        notice?.body ??
        (isForce
            ? StringManager.updateForcedSubtitle.tr()
            : StringManager.updateOptionalSubtitle.tr());

    return AppDialog(
      title: title,
      body: canOpenStore
          ? '$subtitle\n\n$description'
          : '$subtitle\n\n${StringManager.updateFromStore.tr()}',
      primaryLabel: StringManager.updateNow.tr(),
      onPrimary: canOpenStore
          ? () {
              ConstantsManager.isOptionalUpdate = true;
              onConfirm();
            }
          : null,
      secondaryLabel:
          isForce ? null : StringManager.maybeLater.tr(),
      onSecondary: () {
        ConstantsManager.isOptionalUpdate = true;
        Navigator.pop(context);
      },
    );
  }
}

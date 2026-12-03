import 'package:general/src/components/utd_stream/utd_stream_strings.dart';
import 'package:general/src/core/index.dart';

/// Tells the user the screen they were entering refused them, and takes them home.
///
/// Forced on purpose: no barrier tap, no back gesture and no cancel button. The
/// engine already refused the token, so there is nothing behind this dialog to
/// go back to - dismissing it would strand the user on an empty screen.
///
/// The screen's own teardown is [exit] and nothing else: popping the route
/// directly skips it (audio, controller, enter state) and has already cost us a
/// frozen screen once.
Future<void> showForcedExitDialog({
  required String title,
  required Future<void> Function(BuildContext context) exit,
  required List<String> popUntilRoutes,
  required Color titleColor,
  required Color confirmColor,
}) async {
  final ctx = navKey.currentContext;
  if (ctx == null) return;

  await showDialog<void>(
    context: ctx,
    barrierDismissible: false,
    builder: (dialogCtx) => AppDialog.animated(
      needPopScope: true,
      title: title,
      conText: UtdStreamStrings.backToHome.tr(),
      hideCancel: true,
      titleDivider: false,
      // These screens do not follow the app theme: the caller passes its pinned colours.
      titleColor: titleColor,
      onTap: () => Navigator.of(dialogCtx).pop(),
    ),
  );

  final exitCtx = navKey.currentContext;
  if (exitCtx == null) return;
  await exit(exitCtx);

  final popCtx = navKey.currentContext;
  if (popCtx == null) return;
  Navigator.popUntil(
    popCtx,
    (route) => popUntilRoutes.contains(route.settings.name),
  );
}

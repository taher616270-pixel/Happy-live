import 'package:general/src/core/index.dart';

/// Confirmation dialog for top-banner taps (special message, lucky-win,
/// lucky box). Built on [AnimatedDialog] because its text colors are
/// explicit - when the dark body theme is enabled, the inherited textTheme
/// is painted white (app.dart _MainLayout), which made the old plain
/// [AlertDialog] title/content invisible on the white dialog card.
Future<void> showStripDestinationDialog({
  required BuildContext context,
  required String title,
  required String question,
  required VoidCallback onConfirm,
}) {
  return AppDialog.open(context: context, builder: (ctx) => AppDialog.animated(
      title: title,
      description: question,
      conText: StringManager.yes.tr(),
      cancelText: StringManager.no.tr(),
      onTapCancel: () => Navigator.of(ctx).pop(),
      onTap: () {
        Navigator.of(ctx).pop();
        onConfirm();
      },
    ));
}

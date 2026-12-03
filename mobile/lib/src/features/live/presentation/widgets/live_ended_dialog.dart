import 'package:general/src/features/live/live_strings.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';

/// Tells a viewer the host ended the broadcast, after taking them out of it.
///
/// Forced on purpose, exactly like [showLiveBannedDialog]: no barrier tap, no
/// back gesture and no cancel button. The live is over, so there is no room
/// behind this dialog to go back to — dismissing it would strand the viewer on
/// a dead stream, which is the exact bug this exists to end.
///
/// Exit runs through [RoomStateManager.exitRoom] and nothing else. Popping the
/// route directly skips the room teardown (audio, controller, enter-room state)
/// and has already cost us a frozen screen once.
///
/// The teardown runs BEFORE the dialog, unlike the ban dialog: a ban arrives
/// with the token already refused, while an ended live leaves the viewer
/// holding a live media session. Waiting for a tap would keep it open.
///
/// Only ever called from the kit's explicit `onLiveEnded` signal — never on a
/// timer and never because the video stopped.
Future<void> showLiveEndedDialog({
  required List<String> popUntilRoutes,
}) async {
  final exitCtx = navKey.currentContext;
  if (exitCtx == null) return;
  await Places.call('room.exit', {'context': exitCtx});

  final popCtx = navKey.currentContext;
  if (popCtx == null) return;
  Navigator.popUntil(
    popCtx,
    (route) => popUntilRoutes.contains(route.settings.name) || route.isFirst,
  );

  final ctx = navKey.currentContext;
  if (ctx == null) return;
  await AppDialog.open<void>(
    context: ctx,
    barrierDismissible: false,
    builder: (dialogCtx) => AppDialog.animated(
      needPopScope: true,
      title: LiveStrings.liveEndedTitle.tr(),
      conText: StringManager.ok.tr(),
      hideCancel: true,
      titleDivider: false,
      // Room copy does not follow the app theme (owner rule) — same overrides
      // every other room/live dialog passes.
      titleColor: AppRole.textPrimary,
      onTap: () => Navigator.of(dialogCtx).pop(),
    ),
  );
}

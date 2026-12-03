import 'package:general/src/features/live/live_routes.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/live/live_strings.dart';
import 'dart:async';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/live/presentation/live_room_data.dart';
import 'package:general/src/features/live/data/live_room_api.dart';

/// Host-only exit: ending the stream kicks every viewer, so instead of the
/// viewers' exit side panel the host gets an explicit confirmation dialog
/// (إنهاء البث المباشر — خروج / إلغاء).
Future<void> showEndLiveConfirmDialog(BuildContext context) async {
  await AppDialog.open<void>(
    context: context,
    builder: (dialogCtx) => AppDialog.animated(
      titleColor: AppRole.textPrimary,
      descriptionColor: AppRole.textSecondary,
      color: AppRole.accent,
      title: LiveStrings.endLiveTitle.tr(),
      description: LiveStrings.endLiveMsg.tr(),
      isUpdateDialog: true,
      conText: LiveStrings.exit.tr(),
      cancelText: StringManager.cancel.tr(),
      onTapCancel: () => Navigator.pop(dialogCtx),
      onTap: () async {
        Navigator.pop(dialogCtx);
        // Delist the broadcast IMMEDIATELY (is_live=0 + presence cleared)
        // so it vanishes from the live list the second the host confirms —
        // the occupancy sync / webhooks are only the fallback. Fire-and-forget:
        // a transport error must not block the local teardown.
        try {
          unawaited(di<LiveRoomApi>().endLive());
        } catch (_) {}
        // END THE LIVE FOR THE VIEWERS FIRST. leave() is the only place the
        // kit broadcasts `_live_ended`, and it only broadcasts while the
        // socket is still up (`isLocalHost && isConnected`). Popping first
        // disposes UTDLiveRoom -> controller.dispose() -> roomManager.dispose(),
        // which tears the socket down BEFORE any broadcast goes out; the
        // leave() that exitRoom() runs later then fires on a dead controller.
        // Routing it through exitRoom() alone is no better: it reaches
        // _teardownLiveController() only after preCleanup() awaits a network
        // call. Either way every viewer sat in a finished stream until the
        // kit's 60s host-disconnect fallback fired.
        try {
          await LiveRoomData.instance.liveController?.leave();
        } catch (_) {}
        // Context re-read AFTER the await: the one captured before it may be
        // dead by now (the crash this screen has already paid for once).
        final navContext = SafeNavigator.context;
        if (navContext == null) return;
        // Same teardown as the viewers' exit: pop back to where the host
        // came from (the lives page when the live was opened from it, else
        // the layout), then let exitRoom() tear the live session down.
        // exitRoom()'s own leave() is now a no-op re-run (idempotent cleanup,
        // and the broadcast is guarded by isConnected).
        Navigator.popUntil(
          navContext,
          (route) =>
              route.settings.name == LiveRoutes.livesPage ||
              route.settings.name == Routes.layout ||
              route.isFirst,
        );
        await Places.call('room.exit', {'context': navContext});
      },
    ),
  );
}

import 'package:general/main.dart' show navKey;
import 'package:general/src/core/index.dart';
import 'package:general/src/core/routes/routes.dart';
import 'package:general/src/features/room/room_state_manager.dart';
import 'package:general/src/features/room/room_strings.dart';
import 'package:utd_audio_room_kit/utd_audio_room_kit.dart' show UTDBanNotice, UTDBanSource, UTDRoomController;

/// What the room tells a person the engine put out of it (`_banned`, owner rule 11-29): a KICK (طرد) names its minutes, a BAN (حظر) says he
/// is banned. The kit's own dialog says «banned until <time>» for both, in its own two languages; the room says it in the user's language.
///
/// The engine sends the end of a timed ban as `expires_at` and sends none for a ban without an end, so the minutes are what is left of it.
abstract final class RoomBanNotice {
  const RoomBanNotice._();

  /// The minutes a kick still has (rounded up, at least 1), or null when the notice has no end.
  static int? minutesLeft(UTDBanNotice notice, DateTime now) {
    final end = notice.expiresAt;
    if (end == null) return null;
    final seconds = end.difference(now).inSeconds;
    return seconds <= 60 ? 1 : (seconds / 60).ceil();
  }

  /// The text of the notice, or null when it is not the room's to say (the account signed in elsewhere keeps the kit's own).
  static String? messageOf(UTDBanNotice notice, DateTime now) {
    if (notice.source == UTDBanSource.signedInElsewhere) return null;
    final minutes = minutesLeft(notice, now);
    if (minutes != null) return RoomStrings.kickedForMinutes.tr(namedArgs: {'minutes': '$minutes'});
    // a host's remove (no ban) and a disconnect that carried no reason: the plain «kicked» title it always had
    if (notice.source == UTDBanSource.disconnect) return RoomStrings.kickedFromRoomTitle.tr();
    return RoomStrings.bannedFromRoom.tr();
  }

  /// Takes over the kit's `onBanned` of this room: the same order as the kit (out of the room first, tell him after), the room's text.
  static void install(UTDRoomController controller) {
    final kits = controller.onBanned;
    controller.onBanned = (notice) {
      final text = messageOf(notice, DateTime.now().toUtc());
      if (text == null) {
        kits?.call(notice);
        return;
      }
      _leaveThenTell(controller, text);
    };
  }

  static Future<void> _leaveThenTell(UTDRoomController controller, String text) async {
    if (controller.minimize.isMinimizing) {
      await controller.minimize.close();
    } else {
      await controller.leave();
      final ctx = navKey.currentContext;
      if (ctx != null) {
        await di<RoomStateManager>().exitRoomBounded(
          ctx,
          callback: () {
            final popCtx = navKey.currentContext;
            if (popCtx != null) Navigator.popUntil(popCtx, (route) => route.settings.name == Routes.layout);
          },
        );
      }
    }
    final ctx = navKey.currentContext;
    if (ctx == null || !ctx.mounted) return;
    AppToast.error(ctx, text);
  }
}

import 'package:general/src/core/index.dart';
import 'package:general/src/features/live/live_strings.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/live/live_routes.dart';
import 'package:utd_live_room_kit/utd_live_room_kit.dart' as live;

/// What the broadcast tells a person the engine put out of it (`_banned`): a KICK (طرد) names its minutes, a BAN (حظر) says he is banned. The kit's
/// own dialog says only «banned until <time>» for both. The engine sends the end of a timed ban as `expires_at` and none for a ban without an end.
abstract final class LiveBanNotice {
  const LiveBanNotice._();

  /// The handler this class put on a controller, to tell whether it is still the one there: the kit sets its own `onBanned` in the `initState` of its
  /// widget, and that runs again when a room is restored from the mini-window (the same controller, a fresh widget), after which ours is gone.
  static final Expando<void Function(live.UTDBanNotice)> _ours = Expando<void Function(live.UTDBanNotice)>('LiveBanNotice');

  /// The minutes a kick still has (rounded up, at least 1), or null when the notice has no end.
  static int? minutesLeft(live.UTDBanNotice notice, DateTime now) {
    final end = notice.expiresAt;
    if (end == null) return null;
    final seconds = end.difference(now).inSeconds;
    return seconds <= 60 ? 1 : (seconds / 60).ceil();
  }

  /// The text of the notice, or null when it is not the broadcast's to say (the account signed in elsewhere keeps the kit's own).
  static String? messageOf(live.UTDBanNotice notice, DateTime now) {
    if (notice.source == live.UTDBanSource.signedInElsewhere) return null;
    final minutes = minutesLeft(notice, now);
    if (minutes != null) return LiveStrings.kickedForMinutes.tr(namedArgs: {'minutes': '$minutes'});
    // a host's remove (no ban) and a disconnect that carried no reason: the plain «kicked» title it always had
    if (notice.source == live.UTDBanSource.disconnect) return LiveStrings.kickedFromRoomTitle.tr();
    return LiveStrings.bannedFromBroadcast.tr();
  }

  /// Takes over the kit's `onBanned` of this stream: the same order as the kit (out of the stream first, tell after), the broadcast's text.
  /// The kit's widget sets its own `onBanned` while it builds, so this is called once that is done (the frame after the controller is ready).
  static void install(live.UTDRoomController controller) {
    final mine = _ours[controller];
    if (mine != null && identical(controller.onBanned, mine)) return;
    final kits = controller.onBanned;
    void ours(live.UTDBanNotice notice) {
      final text = messageOf(notice, DateTime.now().toUtc());
      if (text == null) {
        kits?.call(notice);
        return;
      }
      _leaveThenTell(controller, text);
    }

    _ours[controller] = ours;
    controller.onBanned = ours;
  }

  static Future<void> _leaveThenTell(live.UTDRoomController controller, String text) async {
    if (controller.minimize.isMinimizing) {
      await controller.minimize.close();
    } else {
      await controller.leave();
      final ctx = navKey.currentContext;
      if (ctx != null) {
        await Places.call('room.exit', {
          'context': ctx,
          'callback': () {
            final popCtx = navKey.currentContext;
            if (popCtx != null) {
              Navigator.popUntil(
                popCtx,
                (route) => route.settings.name == LiveRoutes.livesPage || route.settings.name == Routes.layout,
              );
            }
          },
        });
      }
    }
    AppToast.error(navKey.currentContext, text);
  }
}

import 'package:general/src/core/index.dart';
import 'package:general/src/components/utd_stream/live_session.dart' show LiveSessions;
import 'package:general/src/components/utd_stream/user_in_room_model.dart';
import 'package:general/src/features/live/data/live_room_api.dart';
import 'package:general/src/features/live/live_strings.dart';

/// A kick (طرد) or a ban (حظر) of a person in a broadcast goes through OUR server (`POST live/streams/{stream_id}/kick`), never through the kit:
/// the server checks who may (the owner, or an admin with kick_from_room / ban_users), refuses the VIP protected ones with its own message,
/// and puts the person out of the engine itself. The person is told by [LiveBanNotice].

/// The minutes a [TimeWidget] label stands for, or null when it is none of the six.
int? liveKickMinutes(String label) {
  if (label == LiveStrings.oneMin.tr()) return 1;
  if (label == LiveStrings.threeMin.tr()) return 3;
  if (label == LiveStrings.tenMin.tr()) return 10;
  if (label == LiveStrings.thirtyMin.tr()) return 30;
  if (label == LiveStrings.sixtyMin.tr()) return 60;
  if (label == LiveStrings.twenyFourMin.tr()) return 1440;
  return null;
}

/// Timed kick of [userData] for the duration [selectedValue] names. [api] and [streamId] are the live ones unless a test gives its own.
Future<void> applyUtdKick(String? selectedValue, UserInRoomModel userData, {LiveRoomApi? api, String? streamId}) async {
  if (selectedValue == null) return;
  final minutes = liveKickMinutes(selectedValue);
  if (minutes == null) return;
  await _send(userData: userData, type: 'kick', minutes: minutes, api: api, streamId: streamId, successMessage: LiveStrings.userKicked.tr());
}

/// Ban of [userData] (حظر): no end until it is lifted from the banned list.
Future<void> applyUtdBan(UserInRoomModel userData, {LiveRoomApi? api, String? streamId}) =>
    _send(userData: userData, type: 'ban', minutes: null, api: api, streamId: streamId, successMessage: LiveStrings.userBanned.tr());

/// Asks first, then bans [userData].
Future<void> confirmUtdBan(BuildContext context, UserInRoomModel userData) {
  return AppDialog.open<void>(
    context: context,
    builder: (dialogCtx) => AppDialog.animated(
      titleColor: AppRole.textPrimary,
      descriptionColor: AppRole.textSecondary,
      title: LiveStrings.ban.tr(),
      description: LiveStrings.banConfirm.tr(),
      isUpdateDialog: true,
      conText: LiveStrings.ban.tr(),
      cancelText: StringManager.cancel.tr(),
      onTapCancel: () => Navigator.pop(dialogCtx),
      onTap: () {
        Navigator.pop(dialogCtx);
        applyUtdBan(userData);
      },
    ),
  );
}

/// Lifts the ban of [userId] (`DELETE live/streams/{stream_id}/bans/{user}`). True when the server lifted it.
Future<bool> applyUtdUnban(String userId, {LiveRoomApi? api, String? streamId}) async {
  final id = streamId ?? LiveSessions.current.roomId;
  if (id == null) {
    AppToast.error(navKey.currentContext, StringManager.someThingWentWrong.tr());
    return false;
  }
  final result = await (api ?? di<LiveRoomApi>()).unban(streamId: id, userId: userId);
  final c = navKey.currentContext;
  return result.fold(
    (cause) {
      AppToast.failure(c, cause);
      return false;
    },
    (_) {
      AppToast.success(c, LiveStrings.userUnbanned.tr());
      return true;
    },
  );
}

Future<void> _send({
  required UserInRoomModel userData,
  required String type,
  required int? minutes,
  required String successMessage,
  LiveRoomApi? api,
  String? streamId,
}) async {
  final id = streamId ?? LiveSessions.current.roomId;
  final ctx = navKey.currentContext;
  if (id == null) {
    AppToast.error(ctx, StringManager.someThingWentWrong.tr());
    return;
  }
  final result = await (api ?? di<LiveRoomApi>()).kick(streamId: id, userId: userData.id.toString(), type: type, minutes: minutes ?? 0);
  final c = navKey.currentContext;
  result.fold(
    // The server's own words: «a VIP cannot be kicked», «not allowed»…
    (cause) => AppToast.failure(c, cause),
    (_) => AppToast.success(c, successMessage),
  );
}

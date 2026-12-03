import 'package:general/src/features/live/live_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/components/utd_stream/live_session.dart' show LiveSessions;
import 'package:general/src/components/utd_stream/user_in_room_model.dart';


/// Toggles the server-side microphone mute for [userData] in the broadcast.
///
/// Mutes if the target is currently unmuted, unmutes otherwise. The target
/// stays on their seat — this is a mic mute, not a kick. No-op if the user is
/// not on a seat. Gating to host/admin is handled by the calling menu.
Future<void> toggleUtdMute(UserInRoomModel userData) async {
  final userId = userData.id.toString();
  final ctx = navKey.currentContext;

  // The live session flips the remote mic at the engine; null when the target
  // is not on a seat (no mic to mute) or no live is held.
  final toggle = await LiveSessions.current.toggleRemoteMic(userId);
  if (toggle == null) return;
  final ok = toggle.ok;
  final isMuted = toggle.ok ? !toggle.nowMuted : toggle.nowMuted;

  if (ctx != null) {
    AppToast.show(ctx, ok
          ? (isMuted ? LiveStrings.userUnmuted : LiveStrings.userMuted).tr()
          : StringManager.someThingWentWrong.tr(), tone: !ok ? AppToastTone.danger : AppToastTone.success);
  }
}

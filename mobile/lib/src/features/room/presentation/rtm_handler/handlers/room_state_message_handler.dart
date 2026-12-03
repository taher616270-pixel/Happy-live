import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/features/room/engine/room_frame_trust.dart';

import 'package:general/src/features/room/engine/room_message_processor.dart';

/// The chat is wiped only by the frame the server sends after it checked the power (`POST rooms/clear-chat`): every member can publish data, so a
/// `removeChat` from a member (an old app clears by publishing it itself) is not obeyed.
bool acceptsRemoveChat(CategorizedMessage msg) => msg.fromServer;

/// Handles room-state RTM messages: mode changes, background updates,
/// admin list changes, comment locks, seat locks, room bans/deletions.
class RoomStateMessageHandler {
  final bool isHost;
  final String roomId;

  const RoomStateMessageHandler({
    required this.isHost,
    required this.roomId,
  });

  void handle(CategorizedMessage msg, BuildContext? context) {
    final result = msg.payload;

    switch (msg.messageType) {
      case changeBackground:
        if (!roomFrameFromModerator(msg)) break;
        changeBackgroundRoom(result, RoomData.instance.roomDataUpdates);
        break;

      case removeChatKey:
        if (acceptsRemoveChat(msg)) RoomData.instance.chatController?.clearMessages();
        break;

      // Backend broadcasts "updateAdmins" after add/remove admin. This handler was
      // removed (assuming engine-driven `_role_change`), but that engine grant is
      // best-effort from the owner's device only — so promotions never reached the
      // promoted user or other viewers. Re-apply the authoritative backend list to
      // every client so role-gated UI updates in real time.
      case "updateAdmins":
        if (!roomFrameFromHost(msg)) break;
        try {
          final raw = result[messageContent]['admins'];
          final ids = <String>[];
          if (raw is List) {
            for (final e in raw) {
              if (e is Map) {
                final v = e['user_id'] ?? e['id'] ?? e['uid'];
                if (v != null && v.toString().isNotEmpty) ids.add(v.toString());
              } else if (e != null && e.toString().isNotEmpty) {
                ids.add(e.toString());
              }
            }
          }
          RoomData.instance.adminsInRoom
            ..clear()
            ..addEntries(ids.map((id) => MapEntry(id, id)));
          // the frame came from the server or the owner (the gate above): this is the trusted list too
          RoomData.instance.trustedAdmins
            ..clear()
            ..addAll(ids);
          // Merge per-admin permissions so granular powers apply live (null/absent
          // entry = ALL powers). Without this a restricted admin silently kept all
          // powers on every other client until a rejoin.
          final permsRaw = result[messageContent]['admin_permissions'];
          if (permsRaw is Map) {
            final perms = <String, List<String>?>{};
            permsRaw.forEach((k, v) {
              perms[k.toString()] =
                  (v is List) ? v.map((e) => e.toString()).toList() : null;
            });
            RoomData.instance.room.adminPermissions = perms;
          }
          RoomData.instance.bumpRoleVersion();
        } catch (_) {}
        break;

      case "isCommentsClosed":
        if (!roomFrameFromModerator(msg)) break;
        RoomData.instance.isCommentsClosed.value =
            result[messageContent]['value'];
        break;

      // Real-time room lock/unlock — flip the header lock badge for everyone.
      case "roomPassword":
        if (!roomFrameFromModerator(msg)) break;
        final v = result[messageContent]['value'] == true;
        RoomData.instance.isRoomLocked.value = v;
        break;

      case "lock_seat":
        // Seat lock state is now managed entirely by the package
        // (UTDSeatController) via _seat_update / room metadata.
        // No manual toggle needed — the backend pushes _seat_update
        // automatically after every lock/unlock API call.
        break;
    }
  }
}

import 'package:general/src/features/room/engine/room_wire_routes.dart';
import 'package:general/src/features/room/engine/room_session.dart';
import 'package:general/src/features/room/room_scene.dart' show FrameSource;

/// Every member of a room can publish data frames, so a frame that changes what the whole room shows (a kick, the comments' lock, the background, the admins' list, the
/// room's lock) is obeyed only when it comes from someone who may do it. Who sent it is the frame's publisher, which the room authenticated (the plain user id).
///
/// The sender is judged against what the SERVER told us, never against the engine's participant metadata: every participant may write his own metadata (his `role`
/// included), so a role read from it can be claimed by anyone (review 11-27).
///  - A frame from the server ([CategorizedMessage.fromServer]: published by the backend after it checked the power) is always obeyed.
///  - A frame from a participant is obeyed only when he is the owner of the room (`room.ownerId`, from enter-room) or an admin on the TRUSTED list (`trustedAdmins`:
///    enter-room and the server's or the owner's `updateAdmins`, NEVER the engine's `_role_change`, which any member can publish for himself and the kit takes from
///    anyone). This is for an app from before that still publishes some of these frames itself; the new app asks the server instead.
///  - The admins' list takes the server or the owner only.
/// A frame from anybody else, or with no sender, is dropped.
typedef IsAdmin = bool Function(String identity);

String? _serverOwner() => RoomSession.instance.roomOrNull?.ownerId?.toString();

bool _serverAdmin(String identity) => RoomSession.instance.trustedAdmins.contains(identity);

/// A moderation frame: from the server, the owner of the room, or an admin the server named.
bool roomFrameFromModerator(CategorizedMessage msg, {String? ownerId, IsAdmin? isAdmin}) =>
    roomSenderIsModerator(fromServer: msg.fromServer, senderId: msg.senderIdentity, ownerId: ownerId, isAdmin: isAdmin);

/// The admins' list: from the server or the owner of the room (an admin does not appoint admins).
bool roomFrameFromHost(CategorizedMessage msg, {String? ownerId}) =>
    roomSenderIsOwner(fromServer: msg.fromServer, senderId: msg.senderIdentity, ownerId: ownerId);

bool roomSenderIsOwner({required bool fromServer, String? senderId, String? ownerId}) {
  if (fromServer) return true;
  final id = senderId;
  if (id == null || id.isEmpty) return false;
  final owner = ownerId ?? _serverOwner();
  return owner != null && owner.isNotEmpty && id == owner;
}

/// [roomFrameFromModerator] for a caller that has only the sender (a wire handler).
bool roomSenderIsModerator({required bool fromServer, String? senderId, String? ownerId, IsAdmin? isAdmin}) {
  if (fromServer) return true;
  final id = senderId;
  if (id == null || id.isEmpty) return false;
  final owner = ownerId ?? _serverOwner();
  if (owner != null && owner.isNotEmpty && id == owner) return true;
  return (isAdmin ?? _serverAdmin)(id);
}

/// Is a frame of [source] from this publisher to be obeyed? [FrameSource.server] is the backend's alone.
bool roomFrameAllowed(FrameSource? source, {required bool fromServer, String? senderId, String? ownerId, IsAdmin? isAdmin}) {
  switch (source) {
    case null:
      return true;
    case FrameSource.server:
      return fromServer;
    case FrameSource.owner:
      return roomSenderIsOwner(fromServer: fromServer, senderId: senderId, ownerId: ownerId);
    case FrameSource.moderator:
      return roomSenderIsModerator(fromServer: fromServer, senderId: senderId, ownerId: ownerId, isAdmin: isAdmin);
  }
}

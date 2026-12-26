import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:general/src/features/room/engine/input_board.dart';
import 'package:general/src/features/room/engine/room_session.dart';
import 'package:general/src/features/room/presentation/room_controller.dart';
import 'package:general/src/features/room/room_scene.dart' show notifyRoomOutgoingMessage;
import 'package:general/src/features/room/engine/agora_config.dart';
import 'package:general/src/features/room/engine/agora_room_controller.dart';


/// The audio room's in-room message board: the shared [InRoomMessageInputBoard]
/// bound to the AUDIO room's session, chat channel, ban switch and people.
class AudioInRoomMessageInputBoard extends InRoomMessageInputBoard {
  AudioInRoomMessageInputBoard({super.mention, super.rootNavigator})
      : super(
          roomIdResolver: _roomId,
          messageSender: _send,
          chatBannedResolver: _chatBanned,
          participantIds: _participantIds,
        );

  static String _roomId() => RoomSession.instance.room.id.toString();

  static void _send(String message, Map<String, dynamic> userData) {
    if (AgoraConfig.isConfigured) {
      final sent = AgoraRoomController.instance
          .sendChat(message, userData: userData);
      unawaited(tellWhenSent(
          sent, RoomSession.instance.roomOrNull?.id?.toString(), message));
      return;
    }
    final sent = RoomData.instance.chatController?.sendMessage(message, userData: userData);
    if (sent != null) unawaited(tellWhenSent(sent, RoomSession.instance.roomOrNull?.id?.toString(), message));
  }

  /// When [sent] says the text went out, the outgoing-message listeners hear it once. A send the kit dropped (banned, too long, not connected) is
  /// not told.
  @visibleForTesting
  static Future<void> tellWhenSent(Future<bool> sent, String? roomId, String message) async {
    if (await sent && roomId != null) notifyRoomOutgoingMessage(roomId, message.trim());
  }

  static ValueListenable<bool>? _chatBanned() => AgoraConfig.isConfigured
      ? AgoraRoomController.instance.chatBanned
      : RoomData.instance.utdController?.chatBanned;

  static Stream<List<int>> _participantIds() {
    if (AgoraConfig.isConfigured) {
      return AgoraRoomController.instance.participantsStream.map(
          (participants) => [
                for (final p in participants)
                  if (int.tryParse(p.id) != null) int.parse(p.id),
              ]);
    }
    final controller = RoomData.instance.utdController;
    if (controller == null) return Stream.value(const <int>[]);
    return controller.participantsStream.map((participants) => [
          for (final p in participants)
            if (int.tryParse(p.id) != null) int.parse(p.id),
        ]);
  }
}

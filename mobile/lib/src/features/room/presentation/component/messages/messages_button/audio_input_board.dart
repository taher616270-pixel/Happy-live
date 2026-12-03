import 'package:flutter/foundation.dart';
import 'package:general/src/features/room/engine/input_board.dart';
import 'package:general/src/features/room/engine/room_session.dart';
import 'package:general/src/features/room/presentation/room_controller.dart';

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

  static void _send(String message, Map<String, dynamic> userData) =>
      RoomData.instance.chatController?.sendMessage(message, userData: userData);

  static ValueListenable<bool>? _chatBanned() =>
      RoomData.instance.utdController?.chatBanned;

  static Stream<List<int>> _participantIds() {
    final controller = RoomData.instance.utdController;
    if (controller == null) return Stream.value(const <int>[]);
    return controller.participantsStream.map((participants) => [
          for (final p in participants)
            if (int.tryParse(p.id) != null) int.parse(p.id),
        ]);
  }
}

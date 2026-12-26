import 'package:general/src/features/room/room_state_manager.dart';
import 'package:general/src/components/utd_stream/live_session.dart';
import 'package:general/src/features/room/room_scene.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/engine/room_message_processor.dart';
import 'package:general/src/components/utd_stream/system_lines.dart';
import 'package:general/src/features/room/room.dart' show UTDChatMessage;
import 'package:general/src/features/room/presentation/room_controller.dart' as rc;
import 'package:general/src/features/room/engine/agora_config.dart';
import 'package:general/src/features/room/engine/agora_room_controller.dart';


/// What other features say to the current room (audio or live) without naming
/// either: a chat line, a line only this viewer sees, a broadcast to the room.
class RoomChannelImpl implements RoomChannel {
  const RoomChannelImpl();

  @override
  void sendChat(String message, {Map<String, dynamic>? userData}) {
    if (di<RoomStateManager>().isInVideoRoom) {
      LiveSessions.current.sendChatMessage(message, userData: userData);
    } else if (AgoraConfig.isConfigured) {
      AgoraRoomController.instance.sendChat(message, userData: userData);
    } else {
      rc.RoomData.instance.chatController?.sendMessage(message, userData: userData);
    }
  }

  @override
  void showSystemLine(String text) {
    if (di<RoomStateManager>().isInVideoRoom) {
      LiveSessions.current.showSystemLine(text);
    } else if (AgoraConfig.isConfigured) {
      AgoraRoomController.instance.addDisplayMessage(audioSystemLine(text));
    } else {
      rc.RoomData.instance.chatController
          ?.addDisplayMessage(audioSystemLine(text));
    }
  }

  @override
  void sendRoomData(Map<String, dynamic> data) =>
      rc.sendRoomData(data: data);
}

/// An audio-room system line row, marked for [RoomMessageProcessor.isSystemLine].
UTDChatMessage audioSystemLine(String text) {
  final now = DateTime.now();
  final line = UTDChatMessage(
    senderUserId: RoomMessageProcessor.systemSenderUserId,
    senderName: '',
    text: text,
    timestamp: now,
    messageID: 'sys-${now.microsecondsSinceEpoch}',
  );
  return SystemLines.mark(line);
}

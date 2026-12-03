import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/features/room/engine/room_frame_trust.dart';

import 'package:general/src/features/room/engine/room_message_processor.dart';

/// Handles user-related RTM messages: entries, kicks, bans, invitations,
/// and emoji display.
class UserMessageHandler {
  final String userModelId;
  final String roomId;

  const UserMessageHandler({
    required this.userModelId,
    required this.roomId,
  });

  void handle(CategorizedMessage msg, BuildContext? context) {
    final result = msg.payload;

    switch (msg.messageType) {
      case "unableToUPMicrophone":
        if (!roomFrameFromModerator(msg)) break;
        if (result[messageContent]["user_id"].toString() ==
            MyDataModel.getInstance().id.toString()) {
          // Fire-and-forget: leaveSeat returns false on a backend reject; guard
          // any unexpected throw so it doesn't escape to the zone guard.
          RoomData.instance.utdController?.seatController
              .leaveSeat(MyDataModel.getInstance().id.toString())
              .catchError((_) => false);
        }
        break;

      case "kickUserfromMic":
        if (!roomFrameFromModerator(msg)) break;
        if (result[messageContent]["user_id"].toString() ==
            MyDataModel.getInstance().id.toString()) {
          RoomData.instance.utdController?.seatController
              .leaveSeat(MyDataModel.getInstance().id.toString())
              .catchError((_) => false);
        }
        break;

      case kicKout:
        if (!roomFrameFromModerator(msg)) break;
        // CRITICAL self-check: only the kicked user must act on this. The engine
        // can deliver a targeted send-data frame to more than the target (e.g.
        // when the destination identity doesn't match the connected participant
        // identity it may fan out), so without this guard the OWNER (and everyone
        // else in the room) would run the kick on themselves when they kick one
        // person. The backend now stamps the target id into the payload.
        final kickTargetId = result[messageContent]['user_id']?.toString();
        if (kickTargetId == null ||
            kickTargetId != MyDataModel.getInstance().id.toString()) {
          break;
        }
        final kickContext = SafeNavigator.context;
        if (kickContext == null) break;
        kicKoutMember(
          result,
          userModelId,
          RoomData.instance.room.id!,
          RoomData.instance.room.ownerId.toString(),
          kickContext,
        );
        break;

        break;
    }
  }
}

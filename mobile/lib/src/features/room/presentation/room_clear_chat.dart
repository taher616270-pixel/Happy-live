import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/room_end_points.dart';

/// Asks the server to clear the room's chat for everyone. The server answers 403 to a user without the chat power and, for one with it, sends the frame
/// the clients obey; this only asks.
class RoomClearChat {
  const RoomClearChat._();

  /// True when the server accepted. A refusal (no power) or a failed call is false and clears nothing for the others.
  static Future<bool> run(String roomId) async {
    final result = await ApiClient().post(RoomEndPoints.clearChat, data: {'room_id': roomId});
    return result.isRight();
  }
}

import 'package:general/src/features/room/room.dart';
import 'package:general/src/features/room/engine/agora_config.dart';
import 'package:general/src/features/room/engine/agora_room_controller.dart';


class RoomService {
  RoomService._();
  static final RoomService instance = RoomService._();

  List<UTDParticipant> getAllUsers() {
    if (AgoraConfig.isConfigured) {
      return AgoraRoomController.instance.visitors.value;
    }
    final controller = RoomData.instance.utdController;
    if (controller == null) return [];
    return controller.participants;
  }

  Stream<List<UTDParticipant>> getUserListStream() {
    if (AgoraConfig.isConfigured) {
      return AgoraRoomController.instance.participantsStream;
    }
    final controller = RoomData.instance.utdController;
    if (controller == null) return Stream.value([]);
    return controller.participantsStream;
  }

  void reset() {
    // No music state to clean up — handled by MusicRoomBloc
  }
}

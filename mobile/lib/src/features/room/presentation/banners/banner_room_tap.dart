import 'package:general/src/features/room/room_state_manager.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/presentation/banners/room_destination_dialog.dart';
import 'package:general/src/features/room/domain/entities/room_entity.dart';
import 'package:general/src/components/utd_stream/live_session.dart';
import 'package:general/src/features/room/room.dart';

/// Carries the viewer into the room a banner came from (gift, lucky win, boom).
/// In that very room it restores the minimized window instead of re-entering;
/// anywhere else it asks first, then enters.
Future<void> openRoomFromBanner(Map<String, dynamic> data) async {
  if (ConstantsManager.isOptionalUpdate != true) return;
  final roomId = int.parse(data['place_id'].toString());
  final ownerId = data['room_owner_id'];
  final isPassword = data['is_password'] ?? false;
  final isLive = data["room_type"].toString() == "live";

  final context = SafeNavigator.context;
  if (context == null) return;

  if (di<RoomStateManager>().isInRoom &&
      roomId.toString() == RoomData.instance.room.id.toString()) {
    final utdCtrl = RoomData.instance.utdController;
    if (!isLive && (utdCtrl?.minimize.isMinimizing ?? false)) {
      utdCtrl?.minimize.restoreWithNavigator();
      return;
    }
    if (isLive && LiveSessions.current.isMinimizing) {
      LiveSessions.current.restoreMinimized();
      return;
    }
  } else {
    await showRoomDestinationDialog(
      context: context,
      destinationName: data['room_name']?.toString(),
      isLive: isLive,
      onConfirm: () {
        di<RoomStateManager>().navigateToRoom(
          RoomEntryRequest(
            context: context,
            isLive: isLive,
            roomData: RoomEntity(
              id: roomId,
              passwordStatus: isPassword,
              giftPrice: data['gift_price'].toString(),
              ownerId: ownerId,
              name: data['room_name'],
              cover: data['room_cover'],
              roomBackground: data['room_background'],
              mode: data['room_mode'].toString(),
              uidOwnerRoom: data['room_uid'].toString(),
            ),
          ),
        );
      },
    );
  }
}

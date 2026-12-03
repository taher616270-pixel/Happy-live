import 'package:general/src/features/room/engine/models/enter_room_model.dart';
import 'package:general/src/features/room/engine/room_session.dart';
import 'package:general/src/features/room/engine/room_extra_data_listeners.dart';
import 'package:general/src/features/room/room_media_sync.dart';
import 'package:general/src/features/room/room_scene.dart';
import 'package:general/src/core/index.dart';

/// What the features that draw in a room are told when it opens.
RoomSceneContext enteredRoomScene(EnterRoomModel room) => RoomSceneContext(
      roomId: room.id.toString(),
      ownerId: room.ownerId.toString(),
      isHost: room.ownerId.toString() == MyDataModel.getInstance().id.toString(),
      extras: {'gift_price': '${room.giftPrice}'},
    );

/// What entering ANY room (audio or live) sets up once the room is known: the
/// gift-minimize flag, the open features' session hooks, the caller's coins, the
/// cached music volume and the room's extra-data. The audio room adds its own
/// loads on top (backgrounds, charisma levels, boom assets).
void applyRoomEntered({
  required EnterRoomModel room,
  required String roomId,
  required String? userCoins,
}) {
  // Features that draw in the room learn which room it is (the gifts take the
  // room's gift price from the extras).
  final enteredScene = enteredRoomScene(room);
  runRoomSessionListeners((hook) => hook.onEnter?.call(enteredScene));
  RoomSession.instance.myCoins.value = userCoins ?? '';

  Future.delayed(const Duration(seconds: 3), () {
    // Shared music is server-backed now, so we no longer preload a local
    // playlist on entry — just restore the cached volume.
    RoomMediaSyncs.current.applyCachedVolume();
  });

  // extra-data is what flips the open boom and seeds the active lucky boxes. It
  // is a single parallel GET - dispatched immediately so a cached-theme bubble
  // appears with the room, like banners.
  RoomExtraDataRequests.request(roomId);
}

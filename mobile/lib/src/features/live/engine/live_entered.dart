import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/live/engine/models/stream_model.dart';
import 'package:general/src/features/live/engine/live_engine_session.dart';
import 'package:general/src/features/live/engine/live_scene.dart';
import 'package:general/src/core/index.dart';

/// What the features that draw in a room are told when it opens.
LiveSceneContext enteredLiveScene(StreamModel room) => LiveSceneContext(
      streamId: room.streamId.toString(),
      ownerId: room.ownerId.toString(),
      isHost: room.ownerId.toString() == MyDataModel.getInstance().id.toString(),
      extras: {'gift_price': '${room.giftPrice}'},
    );

/// What entering ANY room (audio or live) sets up once the room is known: the
/// gift-minimize flag, the open features' session hooks, the caller's coins, the
/// cached music volume and the room's extra-data. The audio room adds its own
/// loads on top (backgrounds, charisma levels, boom assets).
void applyLiveEntered({
  required StreamModel room,
  required String roomId,
  required String? userCoins,
}) {
  // Features that draw in the room learn which room it is (the gifts take the
  // room's gift price from the extras).
  final enteredScene = enteredLiveScene(room);
  runLiveSessionListeners((hook) => hook.onEnter?.call(enteredScene));
  LiveEngineSession.instance.myCoins.value = userCoins ?? '';

  Future.delayed(const Duration(seconds: 3), () {
    // Shared music is server-backed now, so we no longer preload a local
    // playlist on entry — just restore the cached volume.
    Places.read<Future<void> Function()>('room.media', 'applyCachedVolume')?.call();
  });

}

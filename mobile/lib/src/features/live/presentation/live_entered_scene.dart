import 'package:general/src/features/live/engine/live_scene.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/live/engine/models/stream_model.dart';

/// What the features that draw in a room are told when a live broadcast opens:
/// the same shape the audio room hands them (a `gift_price` extra), marked live.
LiveSceneContext liveEnteredScene(StreamModel room) => LiveSceneContext(
      streamId: '${room.streamId}',
      ownerId: '${room.ownerId}',
      isHost: '${room.ownerId}' == MyDataModel.getInstance().id.toString(),
      isLive: true,
      extras: {'gift_price': '${room.giftPrice}'},
    );

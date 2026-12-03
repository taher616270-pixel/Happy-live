import 'package:general/src/features/live/live_looks.dart';
import 'package:general/src/features/live/live_strings.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/live/live_assets.dart';
import 'package:general/src/features/live/engine/live_engine_session.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/animated_media/widgets/show_svga.dart';
import 'package:general/src/features/live/presentation/live_gift_transport.dart';
import 'package:general/src/features/live/presentation/live_room_data.dart';
import 'package:general/src/features/live/engine/live_handler/live_handler_bloc.dart';
import 'package:general/src/features/live/engine/live_handler/live_handler_events.dart';

/// Opens the shared gift sheet ([GiftScreen]) over the live broadcast.
///
/// The sheet is the same one the audio room uses; everything that differs about
/// the live room — who can receive (host + on-stage guests), that the stage has
/// no numbered seats, which endpoint charges and which channel carries the
/// sender's copy — is behind [LiveGiftTransport].
void openLiveGiftScreen(BuildContext context) {
  // The full model comes from the enter-room response; until it lands, fall
  // back to the seed RoomStateManager always writes before navigation
  // (id/ownerId/giftPrice — enough for the sheet). The non-null getter threw
  // here, leaving a silent dead button. Also re-fire enter-room so the full
  // model recovers if the first call was lost.
  final liveRoom = LiveRoomData.instance.roomOrNull;
  if (liveRoom == null) {
    final roomId =
        LiveRoomData.instance.liveController?.seatController.roomId;
    if (roomId != null && roomId.isNotEmpty) {
      di<LiveHandlerBloc>().add(
        EnterLiveEvent(context, streamId: roomId),
      );
    }
  }
  final room = liveRoom ?? LiveEngineSession.instance.room;
  // A target without a user id lets the sender pick the recipients in the box.
  Places.call('gift.open', {
    'context': context,
    'target': {'userId': ''},
    'transport': LiveGiftTransport(
      placeId: room.streamId.toString(),
      ownerId: room.ownerId.toString(),
    ).values,
  });
}

/// The live room's gift button (SVGA gift icon) for the bottom bar.
class LiveGiftButton extends StatelessWidget {
  const LiveGiftButton({super.key});

  @override
  Widget build(BuildContext context) {
    // The whole slot is the tap area (its width x 48, like [LiveControlButton]); in a slot narrower than 48 only the picture scales down.
    return LiveControlsLookBuilder(
      builder: (context, look) => GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: () => openLiveGiftScreen(context),
        child: SizedBox.square(dimension: 48, child: FittedBox(fit: BoxFit.scaleDown, child: _button(context, look))),
      ),
    );
  }

  Widget _button(BuildContext context, LiveControlsLook look) {
    return AppIconButton(
      onPressed: () => openLiveGiftScreen(context),
      semanticLabel: LiveStrings.gift.tr(),
      child: look.pictureIcons
          ? ShowSVGA(
              svgaAssetPath: LiveAssets.giftIconNew,
              width: 50.w,
              height: 50.h,
              fit: BoxFit.cover,
              pauseWhenHidden: true,
            )
          : ShowSVGA(
              svgaAssetPath: LiveAssets.giftRoom,
              width: 44.w,
              height: 44.h,
              pauseWhenHidden: true,
            ),
    );
  }
}

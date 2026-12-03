import 'package:general/src/components/id_look/id_view.dart';
import 'package:general/src/components/id_look/id_look_of_user.dart';
import 'package:general/src/features/room/room_routes.dart';
import 'package:general/src/features/room/room_state_manager.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/domain/entities/room_entity.dart';
import 'package:general/src/core/services/connectivity_service.dart';
import 'package:general/src/features/room/data/model/my_rooms_model.dart';

/// Opens the room the signed-in user owns, or sends them to the create-room
/// form when they own none.
///
/// The rooms feature's flow: it provides it to the rest of the app through
/// [MyRoomsPort.provideEntry] (live's chooser calls it there), so live does
/// not import the room feature.
Future<void> enterOwnedRoom(BuildContext context, MyRoom? data) async {
  if (ConnectivityService().isConnected) {
    // Enter the owned room when a real room was passed (the caller already
    // resolved ownership via the owned MyRoom); only fall back to the
    // create-room form when no room exists. The stale MyDataModel.hasRoom
    // flag must NOT gate this — owning an audio/live room is determined by
    // the passed data, not that field.
    if (data?.id != null) {
      Future.delayed(
        const Duration(milliseconds: 700),
        () {
          di<RoomStateManager>().navigateToRoom(
            RoomEntryRequest(
              context: context,
              roomData: RoomEntity(
                ownerId: MyDataModel.getInstance().id,
                id: data?.id,
                name: data?.name,
                cover: data?.cover,
                roomBackground: data?.roomBackground,
                mode: data?.mode.toString(),
                uidOwnerRoom: MyDataModel.getInstance().uidText,
                giftPrice: data?.giftPrice,
                ownerSpecialId: IdViews.of(MyDataModel.getInstance().extras).image,
                ownerImageColor: MyDataModel.getInstance().imageColorEntity,
              ),
              isLive: false,
            ),
          );
        },
      );
    } else {
      context.pushNamedRoute(RoomRoutes.createRoomPage);
    }
  } else {
    AppToast.error(context, StringManager.unableToConnect.tr());
  }
}

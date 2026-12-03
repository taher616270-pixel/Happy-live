import 'package:general/src/features/room/domain/entities/room_entity.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';

/// Enter an audio room the user tapped in a home list.
///
/// Video live is removed, so a `streamType == "live"` card is not enterable and
/// the tap is ignored; and the room is only entered once the signed-in user's
/// own data has loaded, because [RoomStateManager] reads it on the way in.
///
/// Both room cards and asri's two list rows each wrote this guard out, so it
/// stood in four places at once — four places to change the day live rooms
/// become enterable again.
// [room] is the room card's entity; its owner (the rooms feature) hands it to the room.enter place.
void enterAudioRoom(BuildContext context, RoomEntity room) {
  if (room.streamType == "live") return;
  if (!di<FetchUserDataBloc>().state.reqState.isLoaded) return;
  Places.call('room.enter', {'context': context, 'room': room, 'isLive': false});
}

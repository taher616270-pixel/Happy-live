import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/presentation/my_rooms/bloc/fetch_my_room_data_bloc.dart';
import 'package:general/src/features/room/presentation/my_rooms/bloc/fetch_my_room_data_event.dart';

/// Loads "my rooms" (`GET rooms/mine`) once the home is on screen. The home
/// itself never calls it: the endpoint exists only when the rooms feature is
/// installed and open.
final HomeShownHook myRoomsHomeHook = HomeShownHook(
  id: 'my_rooms',
  order: 5,
  feature: 'voice_rooms',
  run: (_) {
    if (!di<FetchMyRoomDataBloc>().state.requestState.isLoaded) {
      di<FetchMyRoomDataBloc>().add(const FetchMyRoomDataEvent());
    }
  },
);

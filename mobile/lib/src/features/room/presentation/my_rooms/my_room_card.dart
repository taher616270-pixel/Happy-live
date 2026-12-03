import 'package:general/src/features/room/presentation/home_rooms/view/me/me_hero_card.dart';
import 'package:general/src/features/room/room_routes.dart';
import 'package:general/src/features/room/room_state_manager.dart';
import 'package:general/src/features/room/room_slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/data/model/my_rooms_model.dart';
import 'package:general/src/features/room/presentation/my_rooms/bloc/fetch_my_room_data_bloc.dart';
import 'package:general/src/features/room/presentation/my_rooms/bloc/fetch_my_room_data_event.dart';
import 'package:general/src/features/room/presentation/my_rooms/bloc/fetch_my_room_data_state.dart';
import 'package:general/src/features/room/domain/entities/room_entity.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';

class MyRoomCard extends StatefulWidget {
  const MyRoomCard({super.key});

  @override
  State<MyRoomCard> createState() => _MyRoomCardState();
}

class _MyRoomCardState extends State<MyRoomCard> {
  @override
  void initState() {
    if (!di<FetchMyRoomDataBloc>().state.requestState.isLoaded) {
      di<FetchMyRoomDataBloc>().add(const FetchMyRoomDataEvent());
    }
    super.initState();
  }

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<FetchMyRoomDataBloc, FetchMyRoomDataState>(
      bloc: di<FetchMyRoomDataBloc>(),
      buildWhen:
          (prev, curr) =>
              prev.requestState != curr.requestState ||
              prev.rooms != curr.rooms,
      builder: (context, state) {
        if (!di<FetchUserDataBloc>().state.reqState.isLoaded) {
          return const SizedBox();
        }

        final audioRoom = state.rooms?.audio;

        // The rooms are not known yet (not asked for, loading, or the answer failed): there is no card to draw. This used to read
        // `audioRoom!` here and throw, and a release build shows a thrown build as a grey box over the whole mine tab.
        if (audioRoom == null) {
          return state.requestState.isLoaded
              ? _buildCreateRoomCard(context)
              : const SizedBox.shrink();
        }

        if (audioRoom.id == 0) {
          /// No rooms -> show create room UI
          return _buildCreateRoomCard(context);
        }

        return _buildRoomCard(context, audioRoom);
      },
    );
  }

  Widget _buildRoomCard(BuildContext context, MyRoom room) {
    return MeHeroCard(
      room: room,
      onEnter: () {
        di<RoomStateManager>().navigateToRoom(
          RoomEntryRequest(
            context: context,
            roomData: RoomEntity(
              ownerId: MyDataModel.getInstance().id,
              id: room.id,
              name: room.name,
              cover: room.cover,
              roomBackground: room.roomBackground,
              mode: room.mode.toString(),
              uidOwnerRoom: MyDataModel.getInstance().uidText,
              giftPrice: room.giftPrice,
            ),
            isLive: false,
          ),
        );
      },
    );
  }

  Widget _buildCreateRoomCard(BuildContext context) =>
      MeNoRoomCard(onCreate: () => context.pushNamedRoute(RoomRoutes.createRoomPage));
}

/// The user's own room on top of the home rooms tab "mine".
final HomeRoomsHeaderCard myRoomCardSlot = HomeRoomsHeaderCard(
  id: 'my_room_card',
  order: 10,
  feature: 'voice_rooms',
  builder: (_) => const MyRoomCard(),
  refresh: () => di<FetchMyRoomDataBloc>().add(const FetchMyRoomDataEvent()),
);

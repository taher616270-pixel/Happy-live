import 'package:general/src/features/room/room_text_filter.dart';
import 'package:general/src/components/id_look/id_view.dart';
import 'package:general/src/components/id_look/id_look_of_user.dart';
import 'package:general/src/features/room/room_params.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/place_value.dart';
import 'package:general/src/features/room/room_state_manager.dart';
import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/features/room/room_colors.dart';
import 'dart:io';

import 'package:general/src/core/index.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/components/spend_price/price_parse.dart';
import 'package:general/src/features/room/presentation/my_rooms/bloc/fetch_my_room_data_bloc.dart';
import 'package:general/src/features/room/presentation/my_rooms/bloc/fetch_my_room_data_event.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/features/room/domain/entities/room_entity.dart';

import 'package:general/src/features/room/domain/entities/create_paid_room_entity.dart';
import 'components/audio_room_charge.dart';

part 'components/form_add_info_body.dart';
part 'components/pick_image_body.dart';

class CreateRoomPage extends StatelessWidget {
  /// When true, creates a LIVE show (sends `type: 'live'`) and enters the live
  /// room as host on success; otherwise creates an audio room (default).
  final bool isLive;

  const CreateRoomPage({super.key, this.isLive = false});

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      backgroundColor: ColorManager.scaffoldBgAlt,
      resizeToAvoidBottomInset: false,
      appBar: AppBarWidget(
        backgroundColor: ColorManager.scaffoldBgAlt,
        title: isLive ? RoomStrings.goLive.tr() : RoomStrings.createRoom.tr(),
        titleStyle:
            context.titleLarge.w600.size(16).colorExt(AppRole.textPrimary),
        iconColor: AppRole.textPrimary,
      ),
      body: BlocConsumer<CreateRoomBloc, CreateRoomStates>(
        bloc: di<CreateRoomBloc>(),
        listener: (_, state) {
          if (state.reqState.isLoaded) {
            di<FetchMyRoomDataBloc>().add(const FetchMyRoomDataEvent());
            RoomData.instance.room = EnterRoomModel(
              ownerId: MyDataModel.getInstance().id,
              id: state.createRoomData?.id??0,
              roomName: state.createRoomData?.name ?? "",
              roomCover: state.createRoomData?.cover ?? "",
              roomBackground:
                  state.createRoomData?.background ?? "",
              mode: state.createRoomData?.mode.toString() ?? '',
              uidOwnerRoom: MyDataModel.getInstance().uidText,
              giftPrice: state.createRoomData?.giftPrice ?? "",
            );

            Navigator.pop(context);
            final navContext = SafeNavigator.context;
            if (navContext == null) return;
            if (isLive) {
              // Live: enter the new live room as host via RoomStateManager so
              // room state, background service and wakelock stay consistent with
              // the normal live-entry path.
              di<RoomStateManager>().navigateToRoom(
                RoomEntryRequest(
                  context: navContext,
                  roomData: RoomEntity(
                    ownerId: MyDataModel.getInstance().id,
                    id: state.createRoomData?.id,
                    name: state.createRoomData?.name,
                    cover: state.createRoomData?.cover,
                    roomBackground: state.createRoomData?.background,
                    mode: state.createRoomData?.mode.toString(),
                    uidOwnerRoom: MyDataModel.getInstance().uidText,
                    giftPrice: state.createRoomData?.giftPrice,
                    ownerSpecialId: IdViews.of(MyDataModel.getInstance().extras).image,
                    ownerImageColor: MyDataModel.getInstance().imageColorEntity,
                    streamType: "live",
                    isLive: true,
                  ),
                  isLive: true,
                ),
              );
            } else {
              // Audio: same deal as the live branch above — the room state,
              // the keep-alive, the floating window and the wakelock all hang
              // off the manager, and this branch used to push past it.
              di<RoomStateManager>().pushRoomScreen(
                context: navContext,
                roomId: state.createRoomData?.id ?? 0,
                isLive: false,
                parameter: RoomParameter(
                  myDataModel: MyDataModel.getInstance(),
                  roomId: '${state.createRoomData?.id}',
                  ownerId: '${MyDataModel.getInstance().id}',
                  isHost: true,
                  isLocked: false,
                ),
              );
            }
          }
        },
        builder: (context, state) {
          return SingleChildScrollView(
            child: Column(
              children: [
                AppSpace.xxl.hBox,
                const PickImageBody(),
                AppSpace.md.wBox,
                AppSpace.lg.hBox,
                _FormAddInfoBody(isLive: isLive),
              ],
            ),
          );
        },
      ),
    );
  }
}

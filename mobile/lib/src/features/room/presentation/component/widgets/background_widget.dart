import 'package:general/src/components/user_tiers/user_tiers.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/features/profile/profile_reads.dart';

/// A gift send was confirmed: the room announces it in its chat, and a gift
/// that came out of the bag makes the bag reload.
void handleRoomGiftSent(Map<String, Object?> e) {
  RoomData.instance.chatController?.sendMessage(
    '${e['message']}',
    userData: {
      "img": MyDataModel.getInstance().profile?.image ?? "",
      "bu": MyDataModel.getInstance().extras.text('bubble') ?? "",
      "buId": MyDataModel.getInstance().extras.integer('bubble_id').toString(),
      "sender_level_img": UserTiers.of(MyDataModel.getInstance().extras).senderPlate ?? "",
      "receiver_level_img": UserTiers.of(MyDataModel.getInstance().extras).receiverPlate ?? "",
      "plate": ProfileNameLook.of(MyDataModel.getInstance().extras).emblem,
      "name_color": ProfileNameLook.of(MyDataModel.getInstance().extras).nameColor,
      'type': 'gift',
    },
  );
  if (e['wasBag'] == true) Places.call('gift.refresh_bag', const {});
}

/// The room listens for the gift sends through the `gift.listen` place; without the gift feature the child is drawn as it is.
Widget _listenGiftSends(BuildContext context, {required Widget child}) =>
    Places.entry('gift.listen', 'gift') == null
        ? child
        : PlaceView('gift.listen', id: 'gift', args: {
            'child': child,
            'onSent': handleRoomGiftSent,
            'onFailed': (String error) =>
                AppToast.error(context, error),
          });

class BackgroundWidget extends StatelessWidget {
  final bool isAudioRoom;

  const BackgroundWidget({
    super.key,
    this.isAudioRoom = false,
  });

  @override
  Widget build(BuildContext context) {
    return _listenGiftSends(
      context,
      child: MultiBlocListener(
      listeners: [
        BlocListener<OnRoomBloc, OnRoomStates>(
          bloc: di<OnRoomBloc>(),
          listener: (context, state) async {
            if (state is RemovePassRoomSucssesState) {
              AppToast.success(context, state.message);
            }
            // the comments' lock is told to the room by the server (it checked the power); the app no longer publishes the frame itself
          },
        ),
        BlocListener<UpdateRoomBloc, UpdateRoomStates>(
          bloc: di<UpdateRoomBloc>(),
          listener: (context, state) {
            if (state.requestState == RequestState.loaded) {
              RoomBackground.imgBackground.value =
                  state.data?.roomBackground ?? "";
              AppToast.success(context, RoomStrings.done.tr());
            } else if (state.requestState == RequestState.error) {
              AppToast.error(context, state.error);
            }
          },
        ),
      ],
      child: const RoomBackground(),
    ),
    );
  }
}

import 'package:general/src/features/room/room_controls_looks.dart';
import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/features/room/room_assets.dart';
import 'package:general/src/features/room/presentation/component/buttons/basic_tool/basic_tool_dialog.dart';
import 'package:general/src/features/room/room.dart';
import '../../../../../../core/index.dart';
import 'package:general/src/core/services/connectivity_service.dart';

class BasicToolButton extends StatelessWidget {
  final MyDataModel myDataModel;
  final String roomId;
  final String ownerId;
  final bool isOnMic;
  final EnterRoomModel roomData;
  const BasicToolButton({
    required this.roomData,
    required this.myDataModel,
    required this.roomId,
    super.key,
    required this.ownerId,
    required this.isOnMic,
  });

  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: () {
        if (ConnectivityService().isConnected == true) {
          showAppBottomSheet(navKey.currentContext ?? context, bare: true, enableDrag: false, child: BasicToolDialog(
              ownerId: ownerId,
              userId: myDataModel.id.toString(),
              isOnMic: isOnMic,
              roomData: roomData,
              isAdmin: RoomData.instance.adminsInRoom.containsKey(
                myDataModel.id.toString(),
              ),
            ),
          );
        } else {
          AppToast.error(context, RoomStrings.pleaseCheckInternet.tr());
        }
      },
      child: roomPictureIcons
          ? Image.asset(
              RoomAssets.basicToolNew,
              width: 36.w,
              height: 36.h,
              fit: BoxFit.cover,
            )
          : Image.asset(
              RoomAssets.basicTool,
              color: ColorManager.white,
              width: 39.w,
              height: 39.h,
            ),
    );
  }
}

import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/room.dart';

class UnLockRoom extends StatelessWidget {
  final String roomId;
  const UnLockRoom({super.key, required this.roomId});

  @override
  Widget build(BuildContext context) {
    return Container(
      height: 180.h,
      decoration: BoxDecoration(
        borderRadius: BorderRadius.only(
          topLeft: Radius.circular(AppRadius.xl.r),
          topRight: Radius.circular(AppRadius.xl.r),
        ),
        color: PinnedColors.surface.withValues(alpha: (0.7 )),
      ),
      child: Padding(
        padding: EdgeInsets.symmetric(horizontal: AppSpace.xxxl.w),
        child: Column(
          children: [
            SizedBox(height: AppSpace.xl.h),
            InkWell(
              onTap: () {
                di<OnRoomBloc>().add(RemovePassRoomEvent(roomId: roomId));
                LockRoomDialog.roomIsLoked = false;
                RoomData.instance.isRoomLocked.value = false;
                sendRoomData(data: {
                  "messageContent": {"message": "roomPassword", "value": false}
                });
                Navigator.pop(context);
              },
              child: Container(
                width: MediaQuery.of(context).size.width,
                height: 50.h,
                decoration: BoxDecoration(
                  color: ColorManager.transparent,
                  borderRadius: BorderRadius.circular(AppRadius.sheet.r),
                  border: Border.all(
                    color: PinnedColors.gold,
                    width: 2.w,
                  ),
                ),
                child: Center(
                  child: Text(
                    RoomStrings.unLockRoom.tr(),
                    style: context.bodyMedium.size(16).w500.colorExt(PinnedColors.gold)
                  ),
                ),
              ),
            ),
            SizedBox(height: AppSpace.xl.h),
            AppButton.solid(
              title: StringManager.cancel.tr(),
              titleSize: 18.sp,
              buttonColor: PinnedColors.gold,
              titleColor: PinnedColors.buttonText,
              height: 50.h,
              onTap: () {
                Navigator.pop(context);
              },
            ),
          ],
        ),
      ),
    );
  }
}

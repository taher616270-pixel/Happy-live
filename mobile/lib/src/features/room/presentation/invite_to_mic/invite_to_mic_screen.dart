import 'package:general/src/features/room/engine/agora_config.dart';
import 'package:general/src/features/room/engine/agora_room_controller.dart';
import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/features/room/room_colors.dart';
import 'package:general/src/components/person_look/plate_image.dart';
import 'package:general/src/components/person_look/name_plate.dart';
import 'package:general/src/components/utd_stream/user_in_room_model.dart';
import 'package:general/src/features/room/room.dart';
import '../../../../core/index.dart';

class SelectUserToMicDialog extends StatefulWidget {
  final int roomOwnerId;
  final String seatIndex;

  const SelectUserToMicDialog({
    super.key,
    required this.roomOwnerId,
    required this.seatIndex,
  });

  @override
  State<SelectUserToMicDialog> createState() => _SelectUserToMicDialogState();
}

class _SelectUserToMicDialogState extends State<SelectUserToMicDialog> {
  List<UTDParticipant> users_ = [];

  @override
  void initState() {
    super.initState();
    _initUsers();
  }

  void _initUsers() {
    final allUsers = RoomService.instance.getAllUsers();
    for (var user in allUsers) {
      if (!((AgoraConfig.isConfigured &&
                  AgoraRoomController.instance.isActive)
              ? AgoraRoomController.instance.isUserOnSeat(user.id)
              : (RoomData.instance.utdController?.seatController
                      .isUserOnSeat(user.id) ??
                  false)) &&
          MyDataModel.getInstance().id.toString() != user.id) {
        users_.add(user);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: RoomColors.roomSheetDecoration(),
      height: MediaQuery.sizeOf(context).height * 0.52,
      width: MediaQuery.sizeOf(context).width,
      child: Padding(
        padding: EdgeInsets.symmetric(vertical: AppSpace.sm.h),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            if (users_.isEmpty)
              Expanded(
                child: Center(
                  child: AppEmptyState(
                    accentColor: PinnedColors.gold,
                    icon: Icons.inbox_outlined,
                    title: StringManager.noDataYet.tr(),
                    titleStyle: context.bodyLarge.w600
                        .colorExt(RoomColors.roomSheetText),
                    message: '',
                  ),
                ),
              ),
            if (users_.isNotEmpty)
              Padding(
                padding: context.paddingOnly(start: 15, top: 15),
                child: TextWidget(
                  RoomStrings.inviteFriend.tr(),
                  style: context.bodyLarge.colorExt(RoomColors.roomSheetText).bold,
                ),
              ),
            Expanded(
              child: ListView.separated(
                padding: EdgeInsets.zero,
                itemCount: users_.length,
                separatorBuilder: (context, index) => SizedBox(height: AppSpace.xs.h),
                itemBuilder: (context, index) {
                  final user = users_[index];
                  final userId = int.tryParse(user.id) ?? 0;
                  final cachedUser = UsersCache().getUser(userId);

                  if (cachedUser != null) {
                    return _UserRowBody(
                      seatIndex: widget.seatIndex,
                      userData: cachedUser,
                    );
                  } else {
                    return FutureBuilder<Map<int, UserInRoomModel>>(
                      future: getUsersByIds([userId]),
                      builder: (context, snapshot) {
                        final fetchedUser =
                            snapshot.data?[userId] ?? const UserInRoomModel();
                        return _UserRowBody(
                          seatIndex: widget.seatIndex,
                          userData: fetchedUser,
                        );
                      },
                    );
                  }
                },
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _UserRowBody extends StatelessWidget {
  const _UserRowBody({
    required this.seatIndex,
    required this.userData,
  });

  final String seatIndex;
  final UserInRoomModel userData;

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: BoxDecoration(
        borderRadius: 12.0.radius,
      ),
      child: Padding(
        padding: const EdgeInsets.all(AppSpace.sm),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.center,
          children: [
            SizedBox(width: AppSpace.sm.w),
            UserImage(
              shape: AvatarShape.person,
              image: userData.image ?? "",
              boxFit: BoxFit.cover,
              imageSize: 40,
              displayName: userData.name ?? "",
            ),
            SizedBox(width: AppSpace.lg.w),
            Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    GradientNameText(
                      text: userData.name ?? "",
                      width: 200.w,
                      textStyle: context.bodyMedium
                          .size(13)
                          .w700
                          .colorExt(RoomColors.roomSheetText),
                      shimmer: false,
                    ),
                    AppSpace.xs.wBox,
                    Container(
                      decoration: BoxDecoration(
                        borderRadius: 20.radius,
                        color: userData.gender == 1
                            ? RoomColors.tapBarDivider
                            : ColorManager.pink.withValues(alpha: 0.4),
                      ),
                      child: Transform.rotate(
                        angle: 0.7,
                        child: Icon(
                          userData.gender == 1 ? Icons.male : Icons.female,
                          color: ColorManager.white,
                          size: 16.r,
                        ),
                      ),
                    ),
                  ],
                ),
                Row(
                  children: [
                    PlateImage(
                      image: userData.senderLevelImage,
                      isComment: true,
                      height: 20.h,
                      width: 30.w,
                    ),
                    if (userData.senderLevelImage?.isNotEmpty == true) AppSpace.xs.wBox,
                    PlateImage(
                      image: userData.receiverLevelImage,
                      isComment: true,
                      height: 20.h,
                      width: 30.w,
                    ),
                    if (userData.receiverLevelImage?.isNotEmpty == true) AppSpace.xs.wBox,
                    NamePlate(width: 30.w, image: userData.vipImage),
                  ],
                ),
              ],
            ),
            const Spacer(),
            AppButton.solid(
              buttonColor: PinnedColors.gold,
              titleColor: PinnedColors.buttonText,
              title: RoomStrings.invite.tr(),
              onTap: () async {
                Navigator.pop(context);
                // Use package API to invite user to speak
                final controller = RoomData.instance.utdController;
                final agoraActive = AgoraConfig.isConfigured &&
                    AgoraRoomController.instance.isActive;
                if (controller == null && !agoraActive) return;
                try {
                  final result = agoraActive
                      ? (await AgoraRoomController.instance.inviteToSpeak(
                            userData.id.toString(),
                            seatIndex: int.tryParse(seatIndex),
                          )
                          ? Object()
                          : null)
                      : await controller!.inviteToSpeak(
                          userData.id.toString(),
                          seatIndex: int.tryParse(seatIndex),
                        );
                  if (result == null) {
                    final ctx = navKey.currentContext;
                    if (ctx != null && ctx.mounted) {
                      AppToast.error(ctx, RoomStrings.failedToSendInvitation.tr());
                    }
                  }
                } catch (e) {
                  final ctx = navKey.currentContext;
                  if (ctx != null && ctx.mounted) {
                    AppToast.error(ctx, e.toString());
                  }
                }
              },
              style: context.bodyMedium.colorExt(ColorManager.white).w400,
              width: 75.w,
              height: 25.h,
            ),
          ],
        ),
      ),
    );
  }
}

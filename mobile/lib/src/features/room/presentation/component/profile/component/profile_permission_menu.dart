import 'package:general/src/features/room/engine/agora_config.dart';
import 'package:general/src/features/room/engine/agora_room_controller.dart';
import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/features/room/room_assets.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/components/utd_stream/user_in_room_model.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/features/room/presentation/component/report/room_report_sheet.dart';
import '../widgets/time_widget.dart';
import 'utd_ban_helper.dart';
import 'utd_mute_helper.dart';
import 'utd_role_helper.dart';

class ProfilePermissionMenu extends StatelessWidget {
  final EnterRoomModel roomData;
  final UserInRoomModel userData;
  final bool? halfImageProfile;

  ProfilePermissionMenu({
    super.key,
    required this.roomData,
    required this.userData,
    required this.halfImageProfile,
  });

  bool iAmAdmin = false;
  bool isAdmin = false;

  @override
  Widget build(BuildContext context) {
    bool iAmOwner = roomData.ownerId == MyDataModel.getInstance().id;
    return ValueListenableBuilder<int>(
      valueListenable: RoomData.instance.roleVersion,
      builder: (context, _, __) {
        final controller = RoomData.instance.utdController;
        iAmAdmin = RoomData.instance.adminsInRoom.containsKey(
          MyDataModel.getInstance().id.toString(),
        );
        // Gate moderation buttons on the ACTUAL engine role too: the live
        // `_role_change` updates adminsInRoom (so the UI flips immediately), but
        // the engine still enforces the token-baked permissions from join time.
        // Showing buttons the engine will 403 makes mute/kick/lock silently
        // fail. Only require the engine role when it is known (non-null) so we
        // never hide buttons just because the role metadata hasn't propagated.
        if (iAmAdmin && !iAmOwner) {
          final myRole = AgoraConfig.isConfigured &&
                  AgoraRoomController.instance.isActive
              ? AgoraRoomController.instance.myRole.value
              : controller?.localRole;
          if (myRole != null && myRole != 'admin' && myRole != 'host') {
            iAmAdmin = false;
          }
        }
        isAdmin = RoomData.instance.adminsInRoom.containsKey(
          userData.id.toString(),
        );
        final targetId = userData.id.toString();
        final agora = AgoraRoomController.instance;
        final agoraActive = AgoraConfig.isConfigured && agora.isActive;
        final onSeat = agoraActive
            ? agora.isUserOnSeat(targetId)
            : (controller?.seatController.isUserOnSeat(targetId) ?? false);
        final isTargetMuted = agoraActive
            ? agora.mutedParticipants.value.contains(targetId)
            : (controller?.mutedParticipants.value.contains(targetId) ??
                false);
        return PopupMenuButton<int>(
          icon: Icon(
            Icons.more_horiz,
            size: 30.sp,
            color: ColorManager.black,
          ),
          onSelected: (value) async {
            if (value == 1) {
              showTimeDialog(context, isAdmin);
            } else if ((value == 2)) {
              toggleUtdMute(userData);
              context.popRoute();
            } else if ((value == 4)) {
              // Close the menu route FIRST, then run the async role change so
              // the permissions-picker dialog (shown via navKey.currentContext)
              // isn't raced away by the pop.
              context.popRoute();
              if (isAdmin) {
                await demoteToAudience(userData);
              } else {
                await promoteToAdmin(userData);
              }
            } else if (value == 5) {
              RoomReportSheet.show('${userData.id}', '${RoomData.instance.room.id}');
            }
            // Mention (يذكر) moved OUT of this menu to a dedicated "@" button
            // next to "send gift" in the profile body.
          },
          itemBuilder: (context) => [
            // طرد (timed kick) — gated on the kick_from_room power.
            // طرد and حظر shared RoomAssets.banFromRoom, so the two were
            // indistinguishable in the menu. حظر was removed in f2015d340;
            // when it comes back it must come back with an icon of its own,
            // not this one.
            if ((userData.id != roomData.ownerId &&
                    userData.id != MyDataModel.getInstance().id) &&
                (iAmOwner || (iAmAdmin && isAdmin == false)))
              PopupMenuItem(
                value: 1,
                child: Center(
                  child: Row(
                    mainAxisAlignment: MainAxisAlignment.center,
                    crossAxisAlignment: CrossAxisAlignment.center,
                    children: [
                      Image.asset(
                        RoomAssets.banFromRoom,
                        height: 20.w,
                        width: 20.w,
                        color: PinnedColors.icon,
                      ),
                      AppSpace.xs.wBox,
                      TextWidget(
                        RoomStrings.kick.tr(),
                        textAlign: TextAlign.center,
                        style: context.bodyMedium
                            .colorExt(PinnedColors.textPrimary),
                      ),
                    ],
                  ),
                ),
              ),
            if (onSeat &&
                userData.id != roomData.ownerId &&
                userData.id != MyDataModel.getInstance().id &&
                (iAmOwner ||
                    (iAmAdmin &&
                        isAdmin == false &&
                        userData.id != roomData.ownerId)))
              PopupMenuItem(
                value: 2,
                child: Center(
                  child: Row(
                    mainAxisAlignment: MainAxisAlignment.center,
                    crossAxisAlignment: CrossAxisAlignment.center,
                    children: [
                      Image.asset(
                        RoomAssets.muteUser,
                        height: 20.w,
                        width: 20.w,
                        color: PinnedColors.icon,
                      ),
                      AppSpace.xs.wBox,
                      TextWidget(
                        (isTargetMuted
                                ? RoomStrings.unMuteUser
                                : RoomStrings.muteUser)
                            .tr(),
                        textAlign: TextAlign.center,
                        style: context.bodyMedium
                            .colorExt(PinnedColors.textPrimary),
                      ),
                    ],
                  ),
                ),
              ),
            if (iAmOwner && userData.id != MyDataModel.getInstance().id)
              PopupMenuItem(
                value: 4,
                child: Center(
                  child: Row(
                    mainAxisAlignment: MainAxisAlignment.center,
                    crossAxisAlignment: CrossAxisAlignment.center,
                    children: [
                      Image.asset(
                        isAdmin
                            ? RoomAssets.userBlock
                            : RoomAssets.userAdmin,
                        height: 20.w,
                        width: 20.w,
                        color: PinnedColors.icon,
                      ),
                      AppSpace.xs.wBox,
                      TextWidget(
                        isAdmin
                            ? RoomStrings.removeAdmin.tr()
                            : RoomStrings.addAdmin.tr(),
                        textAlign: TextAlign.center,
                        style: context.bodyMedium
                            .colorExt(PinnedColors.textPrimary),
                      ),
                    ],
                  ),
                ),
              ),
            // NOTE: account-level block is NOT here — in-room moderation is
            // room-scoped only (طرد/حظر). Account block is on the personal
            // profile ("حظر المستخدم").
            PopupMenuItem(
              value: 5,
              child: Center(
                child: Row(
                  mainAxisAlignment: MainAxisAlignment.center,
                  crossAxisAlignment: CrossAxisAlignment.center,
                  children: [
                    Image.asset(
                      RoomAssets.dangerIcon,
                      height: 20.w,
                      width: 20.w,
                      color: PinnedColors.icon,
                    ),
                    AppSpace.xs.wBox,
                    TextWidget(
                      StringManager.report.tr(),
                      textAlign: TextAlign.center,
                      style:
                          context.bodyMedium.colorExt(PinnedColors.textPrimary),
                    ),
                  ],
                ),
              ),
            ),
          ],
          offset: const Offset(50, 30),
          shape: RoundedRectangleBorder(
            borderRadius: 6.radius,
          ),
          // Opaque themed surface (was a translucent black that looked broken).
          color: PinnedColors.card,
          elevation: 4,
        );
      },
    );
  }

  /// طرد (timed kick): pick a duration then remove the user for that window.
  Future<void> showTimeDialog(BuildContext context, bool? isAdmin) async {
    String? selectedValue;

    return AppDialog.open<void>(context: context, barrierDismissible: true, builder: (_) {
        return AppDialog.animated(
          titleColor: PinnedColors.textPrimary,
          color: PinnedColors.gold,
          title: RoomStrings.kick.tr(),
          onTap: () {
            Navigator.pop(context);
            Navigator.pop(context);
            applyUtdKick(selectedValue, userData);
          },
          child: Column(
            children: [
              if (isAdmin == true)
                TextWidget(
                  RoomStrings.warningRemoveAdmin,
                  textAlign: TextAlign.center,
                  style: context.bodyMedium.colorExt(PinnedColors.textPrimary),
                ),
              TimeWidget(
                onSelected: (value) => selectedValue = value,
              ),
            ],
          ),
        );
      });
  }
}

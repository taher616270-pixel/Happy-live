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

class NewProfilePermissionMenu extends StatelessWidget {
  final EnterRoomModel roomData;
  final UserInRoomModel userData;
  final bool? halfImageProfile;

  NewProfilePermissionMenu({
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
              : RoomData.instance.utdController?.localRole;
          if (myRole != null && myRole != 'admin' && myRole != 'host') {
            iAmAdmin = false;
          }
        }
        isAdmin = RoomData.instance.adminsInRoom.containsKey(
          userData.id.toString(),
        );
        return GestureDetector(
          onTap: () {
            Navigator.pop(context);
            final ctx = navKey.currentContext;
            if (ctx == null) return;
            showAppBottomSheet(ctx, bare: true, child: Builder(builder: (_) {
                return Padding(
                  padding: const EdgeInsets.symmetric(horizontal: AppSpace.lg),
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      _ProfilePermissionOptionsSheet(
                        iAmOwner: iAmOwner,
                        iAmAdmin: iAmAdmin,
                        isAdmin: isAdmin,
                        roomData: roomData,
                        userData: userData,
                        onKick: () {
                          final ctx = navKey.currentContext;
                          if (ctx == null) return;
                          showTimeDialog(ctx, isAdmin, roomData, userData);
                        },
                      ),
                      Padding(
                        padding: EdgeInsets.symmetric(vertical: AppSpace.sm.h),
                        child: GestureDetector(
                          onTap: () {
                            Navigator.pop(context);
                          },
                          child: Container(
                            width: double.infinity,
                            height: 50.h,
                            decoration: BoxDecoration(
                              color: PinnedColors.card,
                              borderRadius: BorderRadius.circular(AppRadius.sm.r),
                            ),
                            child: Center(
                              child: Text(
                                StringManager.cancel.tr(),
                                style: context.bodyLarge
                                    .colorExt(ColorManager.inkOn(
                                        PinnedColors.card)),
                              ),
                            ),
                          ),
                        ),
                      ),
                    ],
                  ),
                );
              }));
          },
          child: Padding(
            padding: EdgeInsets.symmetric(vertical: AppSpace.xxxl.h),
            child: Image.asset(
              RoomAssets.infoIcon,
              width: 25.w,
              height: 25.h,
            ),
          ),
        );
      },
    );
  }
}

class _ProfilePermissionOptionsSheet extends StatelessWidget {
  final bool iAmOwner;
  final bool iAmAdmin;
  final bool isAdmin;
  final EnterRoomModel roomData;
  final UserInRoomModel userData;
  final VoidCallback onKick;

  const _ProfilePermissionOptionsSheet({
    required this.iAmOwner,
    required this.iAmAdmin,
    required this.isAdmin,
    required this.roomData,
    required this.userData,
    required this.onKick,
  });

  @override
  Widget build(BuildContext context) {
    List<Widget> options = [];

    final controller = RoomData.instance.utdController;
    final targetId = userData.id.toString();
    final agora = AgoraRoomController.instance;
    final agoraActive = AgoraConfig.isConfigured && agora.isActive;
    final onSeat = agoraActive
        ? agora.isUserOnSeat(targetId)
        : (controller?.seatController.isUserOnSeat(targetId) ?? false);
    final isTargetMuted = agoraActive
        ? agora.mutedParticipants.value.contains(targetId)
        : (controller?.mutedParticipants.value.contains(targetId) ?? false);

    // The target can be moderated when it isn't the owner or myself, and I'm the
    // owner or an admin acting on a non-admin. The action is then gated on its
    // own granular power (owner passes every iCan check):
    //   - طرد (kick): timed removal, room stays in the target's home.
    final canTargetUser = userData.id != roomData.ownerId &&
        userData.id != MyDataModel.getInstance().id;
    final canModerateTarget = iAmOwner || (iAmAdmin && isAdmin == false);

    if (canTargetUser &&
        canModerateTarget) {
      // طرد and حظر shared RoomAssets.banFromRoom, so the two were
      // indistinguishable in the menu. حظر was removed in f2015d340; when it
      // comes back it must come back with an icon of its own, not this one.
      options.add(_OptionTile(
        icon: RoomAssets.banFromRoom,
        label: RoomStrings.kick.tr(),
        onTap: () {
          Navigator.pop(context);
          onKick();
        },
      ));
    }

    if (onSeat &&
        userData.id != roomData.ownerId &&
        userData.id != MyDataModel.getInstance().id &&
        (iAmOwner ||
            (iAmAdmin &&
                isAdmin == false &&
                userData.id != roomData.ownerId))) {
      options.add(_OptionTile(
        icon: RoomAssets.muteUser,
        label: (isTargetMuted
                ? RoomStrings.unMuteUser
                : RoomStrings.muteUser)
            .tr(),
        onTap: () {
          toggleUtdMute(userData);
          Navigator.pop(context);
        },
      ));
    }

    if (iAmOwner && userData.id != MyDataModel.getInstance().id) {
      options.add(_OptionTile(
        icon: isAdmin ? RoomAssets.userBlock : RoomAssets.userAdmin,
        label: isAdmin
            ? RoomStrings.removeAdmin.tr()
            : RoomStrings.addAdmin.tr(),
        onTap: () async {
          // Close the sheet FIRST, then run the (async) role change. Popping
          // after an un-awaited promote raced the permissions-picker dialog and
          // it never showed (nothing happened on tap).
          Navigator.pop(context);
          if (isAdmin) {
            await demoteToAudience(userData);
          } else {
            await promoteToAdmin(userData);
          }
        },
      ));
    }

    // NOTE: account-level block (blocks DMs + broadcast view) is intentionally
    // NOT here — in-room moderation is room-scoped only (طرد kick / حظر ban).
    // Account block lives on the PERSONAL profile ("حظر المستخدم").

    options.add(_OptionTile(
      icon: RoomAssets.dangerIcon,
      label: StringManager.report.tr(),
      onTap: () {
        Navigator.pop(context);
        RoomReportSheet.show('${userData.id}', '${RoomData.instance.room.id}');
      },
    ));

    List<Widget> optionsWithDividers = [];
    for (int i = 0; i < options.length; i++) {
      optionsWithDividers.add(options[i]);
      if (i < options.length - 1) {
        optionsWithDividers.add(
          const AppDivider(color: ColorManager.lightGray1),
        );
      }
    }

    return Container(
      decoration: BoxDecoration(
        color: PinnedColors.card,
        borderRadius: BorderRadius.circular(AppRadius.sm.r),
      ),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: optionsWithDividers,
      ),
    );
  }
}

class _OptionTile extends StatelessWidget {
  final String icon;
  final String label;
  final VoidCallback onTap;

  const _OptionTile({
    required this.icon,
    required this.label,
    required this.onTap,
  });

  @override
  Widget build(BuildContext context) {
    return AppListRow(title: label, onTap: onTap, chevron: false);
  }
}

/// طرد (timed kick): pick a duration, then remove the user for that window.
Future<void> showTimeDialog(BuildContext context, bool? isAdmin,
    EnterRoomModel roomData, UserInRoomModel userData) async {
  String? selectedValue;

  return AppDialog.open<void>(context: context, barrierDismissible: true, builder: (_) {
      return AppDialog.animated(
        titleColor: PinnedColors.textPrimary,
        color: PinnedColors.gold,
        title: RoomStrings.kick.tr(),
        onTap: () {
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

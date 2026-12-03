import 'package:general/src/features/live/live_strings.dart';
import 'package:general/src/features/live/live_assets.dart';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/live/engine/models/stream_model.dart';
import 'package:general/src/features/live/presentation/live_room_data.dart';
import 'package:general/src/features/live/engine/live_engine_session.dart';
import 'package:general/src/components/utd_stream/user_in_room_model.dart';

import 'package:general/src/features/live/engine/live_admin_permissions.dart';
import 'package:general/src/features/live/presentation/profile/report/live_report_user_sheet.dart';
import 'package:general/src/features/live/presentation/profile/widgets/time_widget.dart';
import 'package:general/src/features/live/presentation/profile/live_ban_helper.dart';
import 'package:general/src/features/live/presentation/profile/live_mute_helper.dart';
import 'package:general/src/features/live/presentation/profile/live_role_helper.dart';

class LiveOldProfilePermissionMenu extends StatelessWidget {
  final StreamModel roomData;
  final UserInRoomModel userData;
  final bool? halfImageProfile;

  LiveOldProfilePermissionMenu({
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
      valueListenable: LiveEngineSession.instance.roleVersion,
      builder: (context, _, __) {
        final controller = LiveRoomData.instance.liveController;
        iAmAdmin = LiveEngineSession.instance.adminsInRoom.containsKey(
          MyDataModel.getInstance().id.toString(),
        );
        // Gate moderation buttons on the ACTUAL engine role too: the live
        // `_role_change` updates adminsInRoom (so the UI flips immediately), but
        // the engine still enforces the token-baked permissions from join time.
        // Showing buttons the engine will 403 makes mute/kick/lock silently
        // fail. Only require the engine role when it is known (non-null) so we
        // never hide buttons just because the role metadata hasn't propagated.
        if (iAmAdmin && !iAmOwner) {
          final myRole = controller?.localRole;
          if (myRole != null && myRole != 'admin' && myRole != 'host') {
            iAmAdmin = false;
          }
        }
        isAdmin = LiveEngineSession.instance.adminsInRoom.containsKey(
          userData.id.toString(),
        );
        final targetId = userData.id.toString();
        final onSeat =
            (controller?.seatController.getSeatIndexByUserId(targetId) ?? -1) >= 0;
        final isTargetMuted =
            controller?.mutedParticipants.value.contains(targetId) ?? false;
        return PopupMenuButton<int>(
          icon: Icon(
            Icons.more_horiz,
            size: 30.sp,
            color: AppRole.textPrimary,
          ),
          onSelected: (value) async {
            if (value == 1) {
              showTimeDialog(context, isAdmin);
            } else if (value == 6) {
              confirmUtdBan(navKey.currentContext ?? context, userData);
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
              showLiveReportUser(context, userId: '${userData.id}');
            }
            // Mention (يذكر) moved OUT of this menu to a dedicated "@" button
            // next to "send gift" in the profile body.
          },
          itemBuilder: (context) => [
            // طرد (timed kick) — gated on the kick_from_room power.
            // طرد and حظر shared LiveAssets.banFromLive, so the two were
            // indistinguishable in the menu. حظر was removed in f2015d340;
            // when it comes back it must come back with an icon of its own,
            // not this one.
            if ((userData.id != roomData.ownerId &&
                    userData.id != MyDataModel.getInstance().id) &&
                (iAmOwner || (iAmAdmin && isAdmin == false)) &&
                LiveAdminPermissions.iCan(LiveAdminPermissions.kickFromRoom))
              PopupMenuItem(
                value: 1,
                child: Center(
                  child: Row(
                    mainAxisAlignment: MainAxisAlignment.center,
                    crossAxisAlignment: CrossAxisAlignment.center,
                    children: [
                      Image.asset(
                        LiveAssets.banFromLive,
                        height: 20.w,
                        width: 20.w,
                        color: AppRole.textPrimary,
                      ),
                      AppSpace.xs.wBox,
                      TextWidget(
                        LiveStrings.kick.tr(),
                        textAlign: TextAlign.center,
                        style: context.bodyMedium
                            .colorExt(AppRole.textPrimary),
                      ),
                    ],
                  ),
                ),
              ),
            // حظر (ban until lifted) — gated on the ban_users power; its own icon, not the kick's.
            if ((userData.id != roomData.ownerId &&
                    userData.id != MyDataModel.getInstance().id) &&
                (iAmOwner || (iAmAdmin && isAdmin == false)) &&
                LiveAdminPermissions.iCan(LiveAdminPermissions.banUsers))
              PopupMenuItem(
                value: 6,
                child: Center(
                  child: Row(
                    mainAxisAlignment: MainAxisAlignment.center,
                    crossAxisAlignment: CrossAxisAlignment.center,
                    children: [
                      Icon(Icons.block, size: 20.w, color: AppRole.textPrimary),
                      AppSpace.xs.wBox,
                      TextWidget(
                        LiveStrings.ban.tr(),
                        textAlign: TextAlign.center,
                        style: context.bodyMedium.colorExt(AppRole.textPrimary),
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
                        LiveAssets.muteUser,
                        height: 20.w,
                        width: 20.w,
                        color: AppRole.textPrimary,
                      ),
                      AppSpace.xs.wBox,
                      TextWidget(
                        (isTargetMuted
                                ? LiveStrings.unMuteUser
                                : LiveStrings.muteUser)
                            .tr(),
                        textAlign: TextAlign.center,
                        style: context.bodyMedium
                            .colorExt(AppRole.textPrimary),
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
                        LiveAssets.userAdmin,
                        height: 20.w,
                        width: 20.w,
                        color: AppRole.textPrimary,
                      ),
                      AppSpace.xs.wBox,
                      TextWidget(
                        isAdmin
                            ? LiveStrings.removeAdmin.tr()
                            : LiveStrings.addAdmin.tr(),
                        textAlign: TextAlign.center,
                        style: context.bodyMedium
                            .colorExt(AppRole.textPrimary),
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
                      LiveAssets.dangerIcon,
                      height: 20.w,
                      width: 20.w,
                      color: AppRole.textPrimary,
                    ),
                    AppSpace.xs.wBox,
                    TextWidget(
                      StringManager.report.tr(),
                      textAlign: TextAlign.center,
                      style:
                          context.bodyMedium.colorExt(AppRole.textPrimary),
                    ),
                  ],
                ),
              ),
            ),
          ],
          offset: const Offset(50, 30),
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(AppRadius.sm.r),
          ),
          // Opaque themed surface (was a translucent black that looked broken).
          color: AppRole.surface,
          elevation: 4,
        );
      },
    );
  }

  /// طرد (timed kick): pick a duration then remove the user for that window.
  Future<void> showTimeDialog(BuildContext context, bool? isAdmin) async {
    String? selectedValue;

    return AppDialog.open<void>(
      context: context,
      builder: (_) {
        return AppDialog.animated(
          titleColor: AppRole.textPrimary,
          color: AppRole.accent,
          title: LiveStrings.kick.tr(),
          onTap: () {
            Navigator.pop(context);
            Navigator.pop(context);
            applyUtdKick(selectedValue, userData);
          },
          child: Column(
            children: [
              if (isAdmin == true)
                TextWidget(
                  LiveStrings.warningRemoveAdmin,
                  textAlign: TextAlign.center,
                  style: context.bodyMedium.colorExt(AppRole.textPrimary),
                ),
              TimeWidget(
                onSelected: (value) => selectedValue = value,
              ),
            ],
          ),
        );
      },
    );
  }
}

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

class LiveProfilePermissionMenu extends StatelessWidget {
  final StreamModel roomData;
  final UserInRoomModel userData;
  final bool? halfImageProfile;

  LiveProfilePermissionMenu({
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
          final myRole = LiveRoomData.instance.liveController?.localRole;
          if (myRole != null && myRole != 'admin' && myRole != 'host') {
            iAmAdmin = false;
          }
        }
        isAdmin = LiveEngineSession.instance.adminsInRoom.containsKey(
          userData.id.toString(),
        );
        return GestureDetector(
          onTap: () {
            Navigator.pop(context);
            final ctx = navKey.currentContext;
            if (ctx == null) return;
            showAppBottomSheet<void>(
              ctx,
              bare: true,
              child: Builder(
              builder: (_) {
                return Padding(
                  padding: const EdgeInsets.symmetric(horizontal: AppSpace.lg),
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      LiveProfilePermissionOptions(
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
                        padding: EdgeInsets.symmetric(vertical: AppSpace.md.h),
                        child: GestureDetector(
                          onTap: () {
                            Navigator.pop(context);
                          },
                          child: Container(
                            width: double.infinity,
                            height: 50.h,
                            decoration: BoxDecoration(
                              color: AppRole.surface,
                              borderRadius: BorderRadius.circular(AppRadius.sm.r),
                            ),
                            child: Center(
                              child: Text(
                                StringManager.cancel.tr(),
                                style: context.bodyLarge
                                    .colorExt(ColorManager.inkOn(
                                        AppRole.surface)),
                              ),
                            ),
                          ),
                        ),
                      ),
                    ],
                  ),
                );
              },
              ),
            );
          },
          child: Padding(
            padding: EdgeInsets.symmetric(vertical: AppSpace.xxxl.h),
            child: Image.asset(
              LiveAssets.infoIcon,
              width: 25.w,
              height: 25.h,
            ),
          ),
        );
      },
    );
  }
}

/// The moderation options of one person (kick, ban, mute...). Public for the tests, which read each tile's label and icon.
class LiveProfilePermissionOptions extends StatelessWidget {
  final bool iAmOwner;
  final bool iAmAdmin;
  final bool isAdmin;
  final StreamModel roomData;
  final UserInRoomModel userData;
  final VoidCallback onKick;

  const LiveProfilePermissionOptions({
    super.key,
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

    final controller = LiveRoomData.instance.liveController;
    final targetId = userData.id.toString();
    final onSeat = (controller?.seatController.getSeatIndexByUserId(targetId) ?? -1) >= 0;
    final isTargetMuted =
        controller?.mutedParticipants.value.contains(targetId) ?? false;

    // The target can be moderated when it isn't the owner or myself, and I'm the
    // owner or an admin acting on a non-admin. The action is then gated on its
    // own granular power (owner passes every iCan check):
    //   - طرد (kick): timed removal, room stays in the target's home.
    final canTargetUser = userData.id != roomData.ownerId &&
        userData.id != MyDataModel.getInstance().id;
    final canModerateTarget = iAmOwner || (iAmAdmin && isAdmin == false);

    if (canTargetUser &&
        canModerateTarget &&
        LiveAdminPermissions.iCan(LiveAdminPermissions.kickFromRoom)) {
      // طرد keeps banFromLive; حظر has an icon of its own (userBlock) so the two are told apart.
      options.add(LiveOptionTile(
        icon: LiveAssets.banFromLive,
        label: LiveStrings.kick.tr(),
        onTap: () {
          Navigator.pop(context);
          onKick();
        },
      ));
    }

    if (canTargetUser &&
        canModerateTarget &&
        LiveAdminPermissions.iCan(LiveAdminPermissions.banUsers)) {
      options.add(LiveOptionTile(
        icon: LiveAssets.userBlock,
        label: LiveStrings.ban.tr(),
        onTap: () {
          Navigator.pop(context);
          confirmUtdBan(navKey.currentContext ?? context, userData);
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
      options.add(LiveOptionTile(
        icon: LiveAssets.muteUser,
        label: (isTargetMuted
                ? LiveStrings.unMuteUser
                : LiveStrings.muteUser)
            .tr(),
        onTap: () {
          toggleUtdMute(userData);
          Navigator.pop(context);
        },
      ));
    }

    if (iAmOwner && userData.id != MyDataModel.getInstance().id) {
      options.add(LiveOptionTile(
        icon: LiveAssets.userAdmin, // the same picture for add and remove (the label says which): userBlock is the ban's alone
        label: isAdmin
            ? LiveStrings.removeAdmin.tr()
            : LiveStrings.addAdmin.tr(),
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

    options.add(LiveOptionTile(
      icon: LiveAssets.dangerIcon,
      label: StringManager.report.tr(),
      onTap: () {
        Navigator.pop(context);
        final reportCtx = navKey.currentContext;
        if (reportCtx == null) return;
        showLiveReportUser(reportCtx, userId: '${userData.id}');
      },
    ));

    List<Widget> optionsWithDividers = [];
    for (int i = 0; i < options.length; i++) {
      optionsWithDividers.add(options[i]);
      if (i < options.length - 1) {
        optionsWithDividers.add(
          AppDivider(color: AppRole.border),
        );
      }
    }

    return Container(
      decoration: BoxDecoration(
        color: AppRole.surface,
        borderRadius: BorderRadius.circular(AppRadius.sm.r),
      ),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: optionsWithDividers,
      ),
    );
  }
}

class LiveOptionTile extends StatelessWidget {
  final String icon;
  final String label;
  final VoidCallback onTap;

  const LiveOptionTile({
    super.key,
    required this.icon,
    required this.label,
    required this.onTap,
  });

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      child: Padding(
        padding: EdgeInsets.symmetric(
            horizontal: AppSpace.lg.w, vertical: AppSpace.md.h),
        child: Center(
          child: TextWidget(
            label,
            textAlign: TextAlign.center,
            style: context.bodyMedium
                .colorExt(ColorManager.inkOn(AppRole.surface)),
          ),
        ),
      ),
    );
  }
}

/// طرد (timed kick): pick a duration, then remove the user for that window.
Future<void> showTimeDialog(BuildContext context, bool? isAdmin,
    StreamModel roomData, UserInRoomModel userData) async {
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

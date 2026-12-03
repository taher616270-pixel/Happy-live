import 'package:general/src/features/live/live_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/live/engine/live_engine_session.dart';

/// The complete inventory of admin powers in rooms AND lives (owner spec
/// 2026-06-11). The owner picks a subset when assigning an admin; a null
/// stored set means ALL powers (legacy admins / "select all").
class LiveAdminPermissions {
  const LiveAdminPermissions._();

  static const String removeFromMic = 'remove_from_mic';
  static const String muteUsers = 'mute_users';
  static const String lockSeats = 'lock_seats';
  static const String kickFromRoom = 'kick_from_room';
  static const String banUsers = 'ban_users';
  static const String music = 'music';
  static const String manageRequests = 'manage_requests';
  static const String manageChat = 'manage_chat';
  static const String inviteToMic = 'invite_to_mic';
  static const String background = 'background';

  /// (key, i18n label key, icon)
  static const List<(String, String, IconData)> all = [
    (removeFromMic, LiveStrings.permRemoveFromMic, Icons.mic_off),
    (muteUsers, LiveStrings.permMuteUsers, Icons.volume_off_outlined),
    (lockSeats, LiveStrings.permLockSeats, Icons.lock_outline),
    (kickFromRoom, LiveStrings.permKickFromRoom,
        Icons.person_remove_outlined),
    (banUsers, LiveStrings.permBanUsers, Icons.block),
    (music, LiveStrings.permPlayMusic, Icons.music_note_outlined),
    (manageRequests, LiveStrings.permManageRequests, Icons.person_add),
    (manageChat, LiveStrings.permManageMessages, Icons.chat_bubble_outline),
    (inviteToMic, LiveStrings.permInviteToMic,
        Icons.person_add_alt_1_outlined),
    (background, LiveStrings.permBackground, Icons.wallpaper),
  ];

  /// Whether [userId] (an assigned admin) may perform [permission] in the
  /// CURRENT room. The room owner can always do everything; non-admins can't.
  static bool adminCan(String userId, String permission) {
    final room = LiveEngineSession.instance.roomOrNull;
    if (room == null) return false;
    if (room.ownerId?.toString() == userId) return true;
    if (!LiveEngineSession.instance.adminsInRoom.containsKey(userId)) return false;
    final perms = room.adminPermissions?[userId];
    // Absent entry / null = ALL powers (legacy admins).
    return perms == null || perms.contains(permission);
  }

  /// Whether the LOCAL user may perform [permission] here.
  static bool iCan(String permission) =>
      adminCan(MyDataModel.getInstance().id?.toString() ?? '', permission);
}

/// Permission picker shown when the owner assigns (or edits) an admin.
/// Returns the selected keys, or null for "ALL powers", or no result (user
/// cancelled — caller aborts the assignment).
Future<({List<String>? permissions})?> showAdminPermissionsPicker(
  BuildContext context, {
  required String adminName,
  List<String>? initial,
}) {
  return AppDialog.open<({List<String>? permissions})>(
    context: context,
    builder: (dialogCtx) =>
        _PermissionsDialog(adminName: adminName, initial: initial),
  );
}

class _PermissionsDialog extends StatefulWidget {
  final String adminName;
  final List<String>? initial;
  const _PermissionsDialog({required this.adminName, this.initial});

  @override
  State<_PermissionsDialog> createState() => _PermissionsDialogState();
}

class _PermissionsDialogState extends State<_PermissionsDialog> {
  late final Set<String> _selected = {
    ...(widget.initial ?? LiveAdminPermissions.all.map((p) => p.$1)),
  };

  bool get _all => _selected.length == LiveAdminPermissions.all.length;

  @override
  Widget build(BuildContext context) {
    return Dialog(
      backgroundColor: AppRole.surface,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(AppRadius.lg.r)),
      child: Padding(
        padding: EdgeInsets.all(AppSpace.md.w),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text(
              LiveStrings.adminPermissionsTitleWithName
                  .tr(namedArgs: {'name': widget.adminName}),
              style: AppText.body(context, color: AppRole.textPrimary),
              textAlign: TextAlign.center,
            ),
            AppSpace.sm.hBox,
            Flexible(
              child: SingleChildScrollView(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Row(
                      children: [
                        Expanded(
                          child: Text(LiveStrings.allPermissionsLabel.tr(),
                              style: context.bodyMedium.w600
                                  .colorExt(AppRole.textPrimary)),
                        ),
                        // Convenience: select-all / clear-all. Individual rows stay
                        // editable either way.
                        AppSwitch(
                          value: _all,
                          onChanged: (v) => setState(() {
                            _selected.clear();
                            if (v) {
                              _selected.addAll(LiveAdminPermissions.all.map((p) => p.$1));
                            }
                          }),
                        ),
                      ],
                    ),
                    const AppDivider(),
                    for (final p in LiveAdminPermissions.all)
                      Row(
                        children: [
                          Icon(p.$3, color: AppRole.textPrimary, size: AppSize.iconSm.sp),
                          AppSpace.sm.wBox,
                          // Always editable: toggling any row updates the set (and the
                          // "All" switch reflects it automatically).
                          Expanded(
                            child: AppCheckbox(
                              label: p.$2.tr(),
                              value: _selected.contains(p.$1),
                              onChanged: (v) => setState(() =>
                                  v ? _selected.add(p.$1) : _selected.remove(p.$1)),
                            ),
                          ),
                        ],
                      ),
                  ],
                ),
              ),
            ),
            AppSpace.md.hBox,
            Row(
              children: [
                Expanded(
                  child: AppButton(
                    label: StringManager.cancel.tr(),
                    variant: AppButtonVariant.secondary,
                    size: AppButtonSize.sm,
                    onPressed: () => Navigator.pop(context),
                  ),
                ),
                AppSpace.md.wBox,
                Expanded(
                  child: AppButton(
                    label: StringManager.save.tr(),
                    size: AppButtonSize.sm,
                    onPressed: () => Navigator.pop(
                      context,
                      (permissions: _all ? null : _selected.toList()),
                    ),
                  ),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

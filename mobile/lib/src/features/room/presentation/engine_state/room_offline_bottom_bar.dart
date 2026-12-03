import 'package:flutter/material.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/presentation/component/buttom_bar/room_bottom_bar_tool.dart';
import 'package:general/src/features/room/presentation/component/buttons/basic_tool/basic_tool_dialog.dart';
import 'package:general/src/features/room/presentation/gifts/transport/room_gift_transport.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/features/room/room_strings.dart';

/// The room's bottom bar while the engine is not connected. It never reads the engine controller (there may be none): the gift button is the
/// gift feature's and works (it is the app's own request); the message box and the speaker need the engine, so they are
/// drawn off and say why when pressed. The more button opens the tools sheet, where only the engine's own tools say it.
class RoomOfflineBottomBar extends StatelessWidget {
  const RoomOfflineBottomBar({super.key});

  void _needsEngine(BuildContext context) => AppToast.error(context, RoomStrings.engineNeedsConnection.tr());

  void _openMore(BuildContext context) {
    final room = RoomData.instance.roomOrNull;
    if (room == null) return;
    final my = MyDataModel.getInstance();
    showAppBottomSheet(
      context,
      bare: true,
      child: BasicToolDialog(
        ownerId: room.ownerId.toString(),
        userId: my.id.toString(),
        isOnMic: false,
        roomData: room,
        isAdmin: RoomData.instance.adminsInRoom.containsKey(my.id.toString()),
        engineOffline: true,
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final room = RoomData.instance.roomOrNull;
    final roomId = (room?.id ?? 0).toString();
    final ownerId = (room?.ownerId ?? 0).toString();
    return SafeArea(
      top: false,
      child: Padding(
        padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w, vertical: AppSpace.sm.h),
        child: Row(
          key: const ValueKey('room_offline_bottom_bar'),
          children: [
            Expanded(
              child: _Off(
                icon: Icons.chat_bubble_outline_rounded,
                label: RoomStrings.engineBarWrite.tr(),
                onTap: () => _needsEngine(context),
              ),
            ),
            AppSpace.sm.wBox,
            AppIconButton(icon: Icons.volume_off_rounded, onCover: true, semanticLabel: RoomStrings.engineNeedsConnection.tr(), onPressed: () => _needsEngine(context)),
            AppSpace.sm.wBox,
            roomBottomBarTool(
              context,
              roomId: roomId,
              ownerId: ownerId,
              isHost: MyDataModel.getInstance().id == room?.ownerId,
              transport: RoomGiftTransport(placeId: roomId, ownerId: ownerId).values,
            ),
            AppSpace.sm.wBox,
            AppIconButton(
              key: const ValueKey('room_offline_more_button'),
              icon: Icons.more_horiz_rounded,
              onCover: true,
              semanticLabel: RoomStrings.basicTools.tr(),
              onPressed: () => _openMore(context),
            ),
          ],
        ),
      ),
    );
  }
}

/// The message box: a 44 dp pill on the cover scrim (the same fill and edge in both looks, it sits on the room's picture), the hint at 14 in white 80%.
class _Off extends StatelessWidget {
  const _Off({required this.icon, required this.label, required this.onTap});

  final IconData icon;
  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final ink = ColorManager.white.withValues(alpha: 0.8);
    return Semantics(
      button: true,
      enabled: false,
      label: label,
      child: Material(
        type: MaterialType.transparency,
        child: GestureDetector(
          behavior: HitTestBehavior.opaque,
          onTap: onTap,
          child: Container(
            key: const ValueKey('room_offline_write_box'),
            height: 44.h,
            padding: EdgeInsets.symmetric(horizontal: AppSpace.md.w),
            decoration: BoxDecoration(
              color: AppRole.coverScrim,
              border: Border.all(color: AppRole.coverScrimBorder),
              borderRadius: BorderRadius.circular(AppRadius.full),
            ),
            child: Row(
              children: [
                Icon(icon, color: ink, size: AppSize.iconSm.w),
                AppSpace.sm.wBox,
                Expanded(
                  child: Text(
                    label,
                    maxLines: 1,
                    overflow: TextOverflow.clip,
                    softWrap: false,
                    style: context.bodyMedium.size(14).w400.colorExt(ink).copyWith(decoration: TextDecoration.none),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

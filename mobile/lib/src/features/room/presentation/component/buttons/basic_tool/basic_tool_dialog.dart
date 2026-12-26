import 'package:general/src/features/room/engine/agora_config.dart';
import 'package:general/src/features/room/engine/agora_room_controller.dart';
import 'package:general/src/features/room/room_controls_looks.dart';
import 'package:general/src/features/room/room_state_manager.dart';
import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/features/room/room_assets.dart';
import 'package:general/src/features/room/presentation/room_clear_chat.dart';
import 'package:collection/collection.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/presentation/banned_users/view/banned_users_page.dart';
import 'package:general/src/features/room/presentation/component/buttons/basic_tool/choose_mode_room.dart';
import 'package:general/src/features/room/presentation/component/buttons/basic_tool/room_effect_dailog.dart';
import 'package:general/src/features/room/api.dart';
import 'package:general/src/features/room/room.dart';

import '../../../manager/check_admin_owner_manager/check_admin_owner_bloc.dart';
import 'package:general/src/features/room/room_params.dart';
import 'package:general/src/features/room/presentation/component/room_header/room_share_action.dart';
import 'package:general/src/features/room/room_stage_looks.dart';
import 'package:general/src/features/room/presentation/component/buttom_bar/room_bar_fit.dart';
import 'package:general/src/core/base/internal_slot.dart';

part 'basic_tool_item.dart';

class ToolConfig {
  final String title;
  final String image;
  final double? height;
  final IconData? icon;
  final Color? color;
  final VoidCallback? onTap;
  final bool Function(BuildContext, BasicToolDialog) isVisible;
  final Widget? additionalWidget;

  /// A tool whose label follows live state (lock/unlock comments). The tile
  /// rebuilds from [listenTo] and asks [titleFor] for the label, so it flips
  /// the moment the state does — in any language.
  final ValueListenable<bool>? listenTo;
  final String Function(bool value)? titleFor;

  /// True for a tool that works only with the audio connection; the sheet draws it off and says why while the engine is down.
  final bool needsEngine;

  ToolConfig({
    required this.title,
    required this.image,
    this.height,
    this.color,
    this.icon,
    this.onTap,
    required this.isVisible,
    this.additionalWidget,
    this.listenTo,
    this.titleFor,
    this.needsEngine = false,
  }) : assert((listenTo == null) == (titleFor == null));
}

class BasicToolDialog extends StatefulWidget {
  final String ownerId;
  final String userId;
  final bool isAdmin;
  final bool isOnMic;
  final EnterRoomModel roomData;

  /// True while the audio connection is down: the sheet still opens, and only the tools that need the engine (speaker, mic mode, music) say so.
  final bool engineOffline;

  const BasicToolDialog({
    super.key,
    this.engineOffline = false,
    required this.roomData,
    required this.ownerId,
    required this.userId,
    required this.isOnMic,
    required this.isAdmin,
  });

  @override
  State<BasicToolDialog> createState() => _BasicToolDialogState();
}

class _BasicToolDialogState extends State<BasicToolDialog> {
  late bool isAudio;

  /// The owner, by either identity the sheet was handed: ownerId is captured
  /// when the bottom bar builds, before enter_room lands, while roomData
  /// carries the same owner from the entry response.
  bool get _isOwner =>
      widget.ownerId == widget.userId ||
      widget.roomData.ownerId?.toString() == widget.userId;

  @override
  void initState() {
    super.initState();
    isAudio = di<RoomStateManager>().isInAudioRoom;
  }

  List<ToolConfig> _getAudioToolConfigs() => [
        ToolConfig(
          title: LockRoomDialog.roomIsLoked
              ? RoomStrings.unlockRoom.tr()
              : RoomStrings.lockRoom.tr(),
          image: RoomAssets.lockRoomIcon,
          isVisible: (context, widget) => _isOwner,
          onTap: () {
            Navigator.pop(context);
            if (LockRoomDialog.roomIsLoked) {
              AppDialog.open(context: context, builder: (context) => AppDialog.animated(
                  titleColor: PinnedColors.textPrimary,
                  descriptionColor: PinnedColors.secondaryText,
                  color: PinnedColors.gold,
                  title: RoomStrings.unLockRoom.tr(),
                  description: RoomStrings.unLockRoomMsg.tr(),
                  onTap: () {
                    di<OnRoomBloc>().add(RemovePassRoomEvent(
                        roomId: widget.roomData.id.toString()));
                    LockRoomDialog.roomIsLoked = false;
                    RoomData.instance.isRoomLocked.value = false;
                    sendRoomData(data: {
                      "messageContent": {
                        "message": "roomPassword",
                        "value": false
                      }
                    });
                    Navigator.pop(context);
                  },
                ));
            } else {
              showAppBottomSheet(context, bare: true,
                child: const LockRoomDialog(),
              );
            }
          },
        ),
        //////////////////////////////////////////////////////////////////
        ToolConfig(
          title: RoomStrings.roomBackground.tr(),
          image: RoomAssets.themeIcon,
          height: 35.h,
          // the picker is the room-backgrounds addon's: no addon, no tool
          isVisible: (context, widget) =>
              roomBackgroundsSlot.visible().isNotEmpty &&
              (_isOwner ||
                  (widget.isAdmin &&
                      (_isOwner || RoomAdminPermissions.adminCan(widget.userId, RoomAdminPermissions.background)))),
          onTap: () {
            final picker = roomBackgroundsSlot.visible().firstOrNull;
            if (picker == null) return;
            Navigator.pop(context);
            showAppBottomSheet(context, bare: true, child: picker.builder.build(context, widget.ownerId),
            );
          },
        ),
        ToolConfig(
          title: RoomStrings.seatTool.tr(),
          image: RoomAssets.seat,
          // the seat shapes the owner bought (his bag) are the room-backgrounds addon's picker: no addon, no tool
          isVisible: (context, widget) =>
              roomSeatsSlot.visible().isNotEmpty &&
              (_isOwner ||
                  (widget.isAdmin &&
                      (_isOwner || RoomAdminPermissions.adminCan(widget.userId, RoomAdminPermissions.background)))),
          onTap: () {
            final picker = roomSeatsSlot.visible().firstOrNull;
            if (picker == null) return;
            Navigator.pop(context);
            showAppBottomSheet(context, bare: true, child: picker.builder.build(context, widget.roomData.id.toString(), widget.ownerId),
            );
          },
        ),
        ToolConfig(
          // Mic mode now also hosts Cinema + PK as selectable "modes".
          title: RoomStrings.micMode.tr(),
          image: RoomAssets.micMode,
          needsEngine: true,
          // the owner; an admin too when a scene mode can run here (it is the only mode an admin changes)
          // ownerId is captured when the bottom bar builds, before
          // enter_room lands; roomData carries the same owner from the
          // entry response, so either match shows the owner's tool.
          isVisible: (context, widget) =>
              _isOwner ||
              (RoomSession.instance.adminsInRoom.containsKey(widget.userId) &&
                  roomSceneModes.visible().any((m) => m.available(widget.roomData.id.toString()))),
          onTap: () {
            Navigator.pop(context);
            final ctx = navKey.currentContext;
            if (ctx == null) return;
            final roomId = widget.roomData.id.toString();
            showAppBottomSheet(ctx, bare: true, child: ChooseModeRoom(
                roomId: roomId,
                modeRoom: widget.roomData.mode.toString(),
                ownerId: widget.roomData.ownerId?.toString() ?? widget.ownerId,
                userId: widget.userId,
              ),
            );
          },
        ),
        ToolConfig(
          title: StringManager.share.tr(),
          image: RoomAssets.shareRoom,
          // the compact top bar (the mico room) has no share button on the header: it is here
          isVisible: (context, widget) => roomTopBarStyle?.compact == true,
          onTap: () {
            Navigator.pop(context);
            final ctx = navKey.currentContext;
            if (ctx != null) shareThisRoom(ctx);
          },
        ),
        ToolConfig(
          title: RoomStrings.effect.tr(),
          image: RoomAssets.effect,
          isVisible: (context, widget) => true,
          onTap: () {
            Navigator.pop(context);
            showAppBottomSheet(context, bare: true, child: const RoomEffectDailog(),
            );
          },
        ),
        ToolConfig(
          title: RoomStrings.cleanComments.tr(),
          image: RoomAssets.clearChat,
          height: 35.h,
          isVisible: (context, widget) => (_isOwner || RoomAdminPermissions.adminCan(widget.userId, RoomAdminPermissions.manageChat)),
          onTap: () {
            Navigator.pop(context);
            di<CheckAdminOwnerBloc>().add(CheckAdminOwnerEvent(
              context: context,
              params: CheckAdminOwnerParam(
                roomId: widget.roomData.id.toString(),
                type: 'clear_chat',
              ),
              callback: () {
                final ctx = navKey.currentState?.context;
                if (ctx == null) return;
                AppDialog.open(context: ctx, builder: (context) => AppDialog.animated(
                    titleColor: PinnedColors.textPrimary,
                    descriptionColor: PinnedColors.secondaryText,
                    color: PinnedColors.gold,
                    title: RoomStrings.cleanComments.tr(),
                    description: RoomStrings.areYouSureDeleteChat.tr(),
                    conText: StringManager.confirm.tr(),
                    onTap: () {
                      if (AgoraConfig.isConfigured &&
                          AgoraRoomController.instance.isActive) {
                        AgoraRoomController.instance.clearMessages();
                        // same server-checked power, broadcast on the Agora channel
                        AgoraRoomController.instance.clearChat();
                      } else {
                        RoomData.instance.chatController?.clearMessages();
                        // the server checks the power and sends the frame to the room: no client can clear another's chat by sending it
                        RoomClearChat.run(widget.roomData.id.toString());
                      }
                      Navigator.pop(context);
                    },
                  ));
              },
            ));
          },
        ),
        ToolConfig(
          title: RoomStrings.adminsTool.tr(),
          image: RoomAssets.admins,
          // appointing admins is the owner's alone
          isVisible: (context, widget) => _isOwner,
          onTap: () {
            Navigator.pop(context);
            showAppBottomSheet(context, bare: true, child: MediaQuery(
                data: MediaQueryData.fromView(View.of(context)),
                child: AdminsRoomPage(
                  isRoomManager: false,
                  ownerId: widget.ownerId,
                ),
              ),
            );
          },
        ),
        ToolConfig(
          title: RoomStrings.bannedUsers.tr(),
          image: RoomAssets.userBlock,
          // the page reads the engine's controller
          needsEngine: true,
          isVisible: (context, widget) => (_isOwner || RoomAdminPermissions.adminCan(widget.userId, RoomAdminPermissions.banUsers)),
          onTap: () {
            context.popRoute();
            showAppBottomSheet(context, bare: true, child: MediaQuery(
                data: MediaQueryData.fromView(View.of(context)),
                child: const BannedUsersPage(),
              ),
            );
          },
        ),
        ToolConfig(
          title: RoomStrings.lockComments.tr(),
          listenTo: RoomData.instance.isCommentsClosed,
          titleFor: (closed) => closed
              ? RoomStrings.unlockComments.tr()
              : RoomStrings.lockComments.tr(),
          image: RoomAssets.closeComments,
          height: 25.h,
          // locking the comments is the owner's and any admin's
          isVisible: (context, widget) => _isOwner || widget.isAdmin,
          onTap: () {
            if (RoomData.instance.isCommentsClosed.value) {
              RoomData.instance.isCommentsClosed.value = false;
              di<OnRoomBloc>().add(
                UnLockCommentsEvent(
                  roomId: widget.roomData.id.toString(),
                ),
              );
            } else {
              RoomData.instance.isCommentsClosed.value = true;
              di<OnRoomBloc>().add(
                LockCommentsEvent(
                  roomId: widget.roomData.id.toString(),
                ),
              );
            }
          },
        ),
      ];

  @override
  Widget build(BuildContext context) {
    final hasSpeaker = di<RoomStateManager>().isInAudioRoom &&
        !roomPictureIcons &&
        !widget.engineOffline;

    // One addon tile that assumes the UTD controller must never blank
    // the whole sheet on the Agora layer.
    bool safeVisible(bool Function() check) {
      try {
        return check();
      } catch (e) {
        debugPrint('[BasicTools] visibility failed: $e');
        return false;
      }
    }

    Widget? safeBuild(Widget? Function() build) {
      try {
        return build();
      } catch (e) {
        debugPrint('[BasicTools] tile build failed: $e');
        return null;
      }
    }

    final tools = _getAudioToolConfigs()
        .where((tool) => safeVisible(() => tool.isVisible(context, widget)))
        .toList();
    // Tools other features put in this sheet (games, lucky box...), after ours.
    final sceneRoom = RoomSceneContext(
      roomId: widget.roomData.id.toString(),
      ownerId: widget.ownerId.toString(),
      isHost: _isOwner,
    );
    final extraTools = roomTools
        .visible()
        .where((t) => t.placement == RoomToolPlacement.sheet && safeVisible(() => t.visibleWhen?.call(context, sceneRoom) ?? true))
        .toList();
    // The compact bottom bar (the mico room) keeps only the field, the chat, the microphone, the tools and the gift: the buttons addons put in the bar
    // (games, dice, emoji, PK...) are tiles here, after the tools. Any other bar puts here the buttons it has no room for: the ones that keep
    // their place in the bar (the games) are the first tiles, with a mark, the others are after the tools.
    final viewer = RoomBarContext(isOwner: _isOwner, isOnSeat: (AgoraConfig.isConfigured && AgoraRoomController.instance.isActive) ? AgoraRoomController.instance.isUserOnSeat(MyDataModel.getInstance().id.toString()) : (RoomData.instance.utdController?.seatController.isUserOnSeat(MyDataModel.getInstance().id.toString()) ?? false));
    final compact = roomBottomBarStyle?.compact == true;
    final moved = compact ? const <InternalSlot<RoomBarButton>>[] : roomBarMovedToSheet();
    final leadTiles = <Widget>[
      for (final e in moved.where((e) => e.builder.keepsBarPlace))
        if (safeBuild(() => e.builder.build(context, viewer)) case final w?) RoomBarMovedTile(child: w),
    ];
    final barButtons = <Widget>[
      for (final e in compact ? roomBarButtonSlot.visible().where((e) => !e.builder.staysInCompactBar) : moved.where((e) => !e.builder.keepsBarPlace))
        if (safeBuild(() => e.builder.build(context, viewer)) case final w?) w,
    ];

    return Container(
      // Size to content (scrolls if taller) instead of a fixed height that
      // clipped rows — so every tool is reachable.
      constraints: BoxConstraints(
        maxHeight: MediaQuery.sizeOf(context).height * 0.62,
      ),
      // Bottom inset too: without it the last row sat flush on the screen
      // edge (under the browser chrome / safe area) and read as clipped.
      padding: EdgeInsets.fromLTRB(10, 0, 10, MediaQuery.paddingOf(context).bottom + 12),
      decoration: BoxDecoration(
        // Translucent black, not the themed card surface: the sheet sits over
        // the owner's room background and a white slab hid it.
        color: PinnedColors.sheet,
        borderRadius: BorderRadius.only(
          topRight: Radius.circular(AppRadius.md.r),
          topLeft: Radius.circular(AppRadius.md.r),
        ),
      ),
      child: SingleChildScrollView(
        physics: const AlwaysScrollableScrollPhysics(),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            // Title
            AppSpace.xs.hBox,
            Padding(
              padding: context.paddingOnly(top: 8, start: 10),
              child: Text(
                RoomStrings.basicTools.tr(),
                style: context.bodyMedium.bold
                    .colorExt(PinnedColors.sheetIcon)
                    .size(18),
              ),
            ),
            AppSpace.xs.hBox,
            // Dynamic grid of tools
            Builder(
              builder: (context) {
                return GridView.builder(
                  shrinkWrap: true,
                  padding: context.paddingZero(),
                  physics: const NeverScrollableScrollPhysics(),
                  gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
                    crossAxisCount: 4,
                    crossAxisSpacing: 5,
                    mainAxisSpacing: 5,
                    childAspectRatio: 1,
                  ),
                  // Tools, then the other features' tools last — plus the speaker in front when it
                  // shows. Counting the speaker is what keeps games reachable:
                  // without it the last index was never built.
                  itemCount: leadTiles.length + tools.length + extraTools.length + barButtons.length + (hasSpeaker ? 1 : 0),
                  itemBuilder: (context, cell) {
                    if (cell < leadTiles.length) return Center(child: leadTiles[cell]);
                    final index = cell - leadTiles.length;
                    if (index == 0 &&
                        hasSpeaker &&
                        !roomPictureIcons) {
                      return const SpeakerButton();
                    } else if (index >= tools.length + extraTools.length + (hasSpeaker ? 1 : 0)) {
                      return Center(child: barButtons[index - tools.length - extraTools.length - (hasSpeaker ? 1 : 0)]);
                    } else if (index >= tools.length + (hasSpeaker ? 1 : 0)) {
                      final extra = extraTools[
                          index - tools.length - (hasSpeaker ? 1 : 0)];
                      final built = safeBuild(() => extra.builder(context, sceneRoom)) ?? const SizedBox.shrink();
                      if (!widget.engineOffline || !extra.needsEngine) return built;
                      return GestureDetector(
                        behavior: HitTestBehavior.opaque,
                        onTap: () => AppToast.error(context, RoomStrings.engineNeedsConnection.tr()),
                        child: Opacity(opacity: 0.4, child: IgnorePointer(child: built)),
                      );
                    }
                    final tool = tools[index - (hasSpeaker ? 1 : 0)];

                    final offline = widget.engineOffline && tool.needsEngine;
                    Widget tile(String title) => InkWell(
                          onTap: offline ? () => AppToast.error(context, RoomStrings.engineNeedsConnection.tr()) : tool.onTap,
                          child: Opacity(
                            opacity: offline ? 0.4 : 1,
                            child: Stack(
                              alignment: AlignmentDirectional.bottomEnd,
                              children: [
                                BasicToolItem(
                                  title: title,
                                  image: tool.image,
                                  icon: tool.icon,
                                  height: tool.height,
                                  color: tool.color,
                                ),
                                if (tool.additionalWidget != null)
                                  tool.additionalWidget!,
                              ],
                            ),
                          ),
                        );

                    // The label used to be computed once, when the sheet was
                    // built, and the tile only listened when its TRANSLATED
                    // title contained the English key "Comments" — never in
                    // Arabic. Now the tool names what it listens to.
                    final listenTo = tool.listenTo;
                    if (listenTo != null) {
                      return ValueListenableBuilder<bool>(
                        valueListenable: listenTo,
                        builder: (context, value, _) =>
                            tile(tool.titleFor!(value)),
                      );
                    }

                    return tile(tool.title);
                  },
                );
              },
            ),
          ],
        ),
      ),
    );
  }
}

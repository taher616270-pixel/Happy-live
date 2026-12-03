import 'package:general/src/features/live/live_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/live/engine/live_scene.dart';
import 'package:general/src/features/live/presentation/live_room_data.dart';
import 'package:utd_live_room_kit/utd_live_room_kit.dart' as live;


import 'live_broadcast_settings_sheet.dart';
import 'live_banned_users_sheet.dart';
import 'live_control_button.dart';
import 'live_share_sheet.dart';
import 'live_stream_settings_page.dart';
import 'package:general/src/features/live/api.dart';

/// The live room's "more" bottom sheet: show settings (host), music
/// (host/admin — the audio room's synced server music), share, flip camera,
/// and beauty. Speaker/requests/members live on the main bar / header instead.
///
/// Opened from [LiveControlsBar]. The beauty sheet it launches needs a context
/// under [live.UTDRoomScope], so it keeps the caller's (scoped) context and
/// uses it after closing itself.
const Set<String> _liveSheetToolIds = {'music'};

class LiveMoreSheet {
  static Future<void> show(BuildContext context) {
    final scope = live.UTDRoomScope.maybeOf(context);
    final controller = scope?.controller;
    if (controller == null) return Future.value();
    return showAppBottomSheet<void>(
      context,
      bare: true,
      child: _LiveMoreSheetBody(
        controller: controller,
        theme: scope!.theme,
        rootContext: context,
      ),
    );
  }
}

class _LiveMoreSheetBody extends StatelessWidget {
  final live.UTDRoomController controller;
  final live.UTDRoomTheme theme;

  /// The scoped controls-bar context — used to launch kit sheets (which read
  /// [live.UTDRoomScope]) after this sheet is dismissed.
  final BuildContext rootContext;

  const _LiveMoreSheetBody({
    required this.controller,
    required this.theme,
    required this.rootContext,
  });

  live.UTDRoomController get _c => controller;

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: BoxDecoration(
        color: theme.sheetBackground,
        borderRadius: const BorderRadius.vertical(top: Radius.circular(AppRadius.sheet)),
      ),
      padding: EdgeInsets.fromLTRB(AppSpace.xl.w, AppSpace.md.h, AppSpace.xl.w, AppSpace.xxl.h),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(
            width: 40,
            height: 4,
            decoration: BoxDecoration(
              color: theme.sheetHandle,
              borderRadius: BorderRadius.circular(AppRadius.full),
            ),
          ),
          AppSpace.lg.hBox,
          Wrap(
            spacing: 24.w,
            runSpacing: 16.h,
            alignment: WrapAlignment.center,
            children: _actions(context),
          ),
        ],
      ),
    );
  }

  List<Widget> _actions(BuildContext context) {
    return [
      // Broadcast settings — host only: edit the stream's name, intro and
      // cover image mid-stream.
      if (_c.isLocalHost)
        LiveControlButton(
          icon: Icons.settings_outlined,
          label: LiveStrings.streamSettings.tr(),
          onTap: () {
            Navigator.pop(context);
            LiveBroadcastSettingsSheet.show(rootContext);
          },
        ),
      // Live admins management — host only.
      if (_c.isLocalHost)
        LiveControlButton(
          icon: Icons.admin_panel_settings_outlined,
          label: LiveStrings.adminsTool.tr(),
          onTap: () {
            Navigator.pop(context);
            Navigator.of(rootContext).push(
              MaterialPageRoute(
                builder: (_) => const LiveStreamSettingsPage(),
              ),
            );
          },
        ),
      // The banned people of the stream, to lift any of them: the host, or an admin with ban_users.
      LiveBannedUsersEntry(
        isHost: _c.isLocalHost,
        onOpen: () {
          Navigator.pop(context);
          LiveBannedUsersSheet.show(rootContext);
        },
      ),
      // What other features put in the bar by key ([liveControlButtonsPlace]) and the stage bar has no room for: an item here.
      for (final e in Places.entries(liveControlButtonsPlace))
        if (e.get<Widget Function(BuildContext, VoidCallback, BuildContext)>('sheetItem') case final item?)
          item(context, () => Navigator.pop(context), rootContext),
      // Tools other features put in the more sheet. Only the ids the live
      // room offers: the sheet places also hold audio-room tiles (games,
      // lucky box) the live room draws elsewhere. Each tool decides for
      // itself whether to show.
      for (final tool in liveTools.visible().where((t) =>
          t.placement == LiveToolPlacement.sheet &&
          _liveSheetToolIds.contains(t.id)))
        tool.builder(
          context,
          LiveSceneContext(
            streamId: '${LiveRoomData.instance.roomOrNull?.streamId ?? ''}',
            ownerId: '${LiveRoomData.instance.roomOrNull?.ownerId ?? ''}',
            isHost: _c.isLocalHost,
            isLive: true,
          ),
        ),
      // Share — moved here from the header for the host (owner 2026-06-12).
      // Viewers share from the bottom bar instead.
      LiveControlButton(
        icon: Icons.share,
        label: StringManager.share.tr(),
        onTap: () {
          Navigator.pop(context);
          LiveShareSheet.open(rootContext);
        },
      ),
      // Flip camera — when the camera is on, including the host's pre-live
      // preview (switchCamera flips the preview track too).
      ValueListenableBuilder<bool>(
        valueListenable: _c.mediaController.canPublish,
        builder: (_, canPublish, __) {
          if (!canPublish) return const SizedBox.shrink();
          return AnimatedBuilder(
            animation: Listenable.merge([
              _c.mediaController.isCameraEnabled,
              _c.mediaController.isPreviewing,
            ]),
            builder: (_, __) {
              final camOn = _c.mediaController.isCameraEnabled.value ||
                  _c.mediaController.isPreviewing.value;
              if (!camOn) return const SizedBox.shrink();
              return LiveControlButton(
                icon: Icons.cameraswitch_outlined,
                label: LiveStrings.switchCamera.tr(),
                onTap: _c.mediaController.switchCamera,
              );
            },
          );
        },
      ),
      // The tools addons offer for the camera (beauty & filters) - same
      // visibility as flip camera (local camera on, including the host's
      // pre-live preview).
      for (final tool in liveToolSlot.visible())
        ValueListenableBuilder<bool>(
          valueListenable: _c.mediaController.canPublish,
          builder: (_, canPublish, __) {
            if (!canPublish) return const SizedBox.shrink();
            return AnimatedBuilder(
              animation: Listenable.merge([
                _c.mediaController.isCameraEnabled,
                _c.mediaController.isPreviewing,
              ]),
              builder: (_, __) {
                final camOn = _c.mediaController.isCameraEnabled.value ||
                    _c.mediaController.isPreviewing.value;
                if (!camOn) return const SizedBox.shrink();
                return LiveControlButton(
                  icon: tool.builder.icon,
                  label: tool.builder.label(),
                  onTap: () {
                    Navigator.pop(context);
                    tool.builder.onTap(rootContext);
                  },
                );
              },
            );
          },
        ),
      // Members + requests intentionally NOT here: members are reachable from
      // the header's viewer strip, and the requests/apply-to-speak action moved
      // to a standalone button on the main bar next to the gift box.
    ];
  }
}

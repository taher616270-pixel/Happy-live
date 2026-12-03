import 'package:general/src/features/live/live_config.dart';
import 'package:flutter/material.dart';
import 'package:general/src/features/live/engine/models/stream_model.dart';
import 'package:general/src/features/live/engine/live_engine_session.dart';
import 'package:general/src/features/live/engine/live_share_dialog.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/body_theme_background.dart';
import 'package:general/src/features/live/live_strings.dart';
import 'package:general/src/features/live/presentation/live_room_data.dart';

/// WhatsApp-style share sheet for the live stream.
///
/// The live knows no chat: it draws whatever is in the `shareDestinations`
/// place ("send to my chats" when the chat is installed) and always offers the
/// regular OS share with the room dynamic link.
class LiveShareSheet {
  /// Single entry point for the live share action (viewer bottom bar + the
  /// host's (...) sheet): the sheet when in-app sharing is enabled and some
  /// destination is installed, otherwise the plain OS share with the room link.
  static Future<void> open(BuildContext context) {
    final room = LiveEngineSession.instance.room;
    if (shareWithFriends.value &&
        shareDestinations.visible().isNotEmpty) {
      return show(context, room);
    }
    return shareLiveLink(context, room);
  }

  static Future<void> show(BuildContext context, StreamModel room) {
    return showAppBottomSheet<void>(
      context,
      bare: true,
      child: _LiveShareSheetBody(room: room),
    );
  }
}

class _LiveShareSheetBody extends StatelessWidget {
  final StreamModel room;

  const _LiveShareSheetBody({required this.room});

  Future<String> _buildWire() async {
    final secretKey = await _shareKey() ?? '-';
    return 'share_room:$secretKey:${room.title}\n'
        ':${room.streamId}:Room';
  }

  Future<void> _openDestination(
      BuildContext context, ShareDestination destination) async {
    final wire = await _buildWire();
    if (!context.mounted) return;
    final navigator = Navigator.of(context);
    final host = navigator.context;
    navigator.pop();
    await destination.open(
      host,
      ShareContent(
        message: wire,
        mediaUrl: room.cover ?? '',
        onSent: _announceShare,
      ),
    );
  }

  /// One distinctive chat line for everyone in the live when a viewer shares
  /// the broadcast (owner spec 2026-06-12): "«فلان» شارك البث المباشر 📤" —
  /// the `sharedLive` sentinel is localized in LiveMessagesView.
  void _announceShare() {
    final me = MyDataModel.getInstance();
    LiveRoomData.instance.chatController?.sendMessage(
      '${me.name ?? ''} sharedLive',
      userData: {
        'img': me.profile?.image ?? '',
        'senderId': me.id?.toString() ?? '',
        'senderName': me.name ?? '',
        'type': 'message',
      },
    );
  }

  @override
  Widget build(BuildContext context) {
    // Follows the app body theme (color/gradient/image) like the home, via the
    // clipped Stack pattern; text uses adaptive tokens so it stays readable.
    return Container(
      height: MediaQuery.of(context).size.height * 0.62,
      clipBehavior: Clip.antiAlias,
      decoration: BoxDecoration(
        borderRadius: BorderRadius.vertical(top: Radius.circular(AppRadius.sheet.r)),
      ),
      child: Stack(
        children: [
          Positioned.fill(
              child: BodyThemeBackground(
                  fallbackColor: AppRole.surface)),
          Padding(
            padding: EdgeInsets.fromLTRB(AppSpace.lg.w, AppSpace.md.h, AppSpace.lg.w, AppSpace.lg.h),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Center(
                  child: Container(
                    width: 40,
                    height: 4,
                    decoration: BoxDecoration(
                      color: AppRole.textSecondary.withValues(alpha: 0.4),
                      borderRadius: BorderRadius.circular(AppRadius.full),
                    ),
                  ),
                ),
                AppSpace.md.hBox,
                Row(
                  children: [
                    Text(
                      LiveStrings.shareLiveTitle.tr(),
                      style:
                          context.bodyLarge.bold.colorExt(AppRole.textPrimary),
                    ),
                  ],
                ),
                AppSpace.sm.hBox,
                ...[
                  for (final destination in shareDestinations.visible())
                    InkWell(
                      onTap: () => _openDestination(context, destination),
                      child: Padding(
                        padding: EdgeInsets.symmetric(vertical: AppSpace.sm.h),
                        child: Row(
                          children: [
                            Icon(destination.icon,
                                color: AppRole.textPrimary, size: 22.sp),
                            AppSpace.md.wBox,
                            Expanded(
                              child: Text(
                                destination.titleKey.tr(),
                                style: context.bodyMedium
                                    .colorExt(AppRole.textPrimary),
                              ),
                            ),
                            Icon(Icons.arrow_forward_ios,
                                color: AppRole.textSecondary, size: 14.sp),
                          ],
                        ),
                      ),
                    ),
                ],
                AppSpace.md.hBox,
                AppDivider(
                    color: AppRole.textSecondary.withValues(alpha: 0.2)),
                AppSpace.sm.hBox,
                InkWell(
                  onTap: () async {
                    Navigator.pop(context);
                    await shareLiveLink(context, room);
                    // The system sheet gives no completion signal; sharing
                    // intent shown = announced (same as TikTok's behavior).
                    _announceShare();
                  },
                  child: Padding(
                    padding: context.paddingSymmetric(vertical: AppSpace.sm),
                    child: Row(
                      children: [
                        Icon(Icons.share_outlined,
                            color: AppRole.textPrimary, size: 20.sp),
                        AppSpace.md.wBox,
                        Text(
                          LiveStrings.externalShare.tr(),
                          style: context.bodyMedium
                              .colorExt(AppRole.textPrimary),
                        ),
                        const Spacer(),
                        Icon(Icons.arrow_forward_ios,
                            color: AppRole.textSecondary, size: 14.sp),
                      ],
                    ),
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

/// The key every share wire carries: the answer of the `share.key` action (null when nobody answers or the read failed).
Future<String?> _shareKey() async {
  try {
    return (await Places.call('share.key', const <String, Object?>{}))?['key'] as String?;
  } catch (_) {
    return null;
  }
}

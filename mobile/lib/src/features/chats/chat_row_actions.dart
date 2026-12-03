import 'package:general/src/features/chats/chat_report.dart';
import 'package:general/src/features/chats/chats.dart';
import 'package:general/src/features/chats/chats_end_points.dart';
import 'package:general/src/features/chats/chat_strings.dart';
import 'package:general/src/features/chats/data/local/daos/rooms_dao.dart';

/// What a long press on a conversation row offers: pin or unpin, the contact card, clearing what was said (for this
/// person only, the row stays), blocking, and deleting the conversation.
abstract final class ChatRowActions {
  const ChatRowActions._();

  static Future<void> show(
    BuildContext context,
    RoomWithLast row, {
    required VoidCallback onOpen,
  }) {
    final room = row.room;
    final peerId = room.peerUserId ?? 0;
    final pinned = room.pinnedAt != null;
    final mine = peerId > 0 && Methods.isMe('$peerId');
    return showAppOptionsSheet(
      context,
      options: [
        if ((room.serverRoomId ?? 0) > 0)
          AppSheetOption(
            icon: pinned ? Icons.push_pin : Icons.push_pin_outlined,
            label: (pinned ? ChatStrings.unpinChat : ChatStrings.pinChat).tr(),
            onTap: () => pin(context, row, !pinned),
          ),
        if (peerId > 0)
          AppSheetOption(
            icon: Icons.person_outline,
            label: ChatStrings.viewContact.tr(),
            onTap: () => showContactQuickView(
              context,
              name: row.room.title ?? '',
              image: row.room.avatarUrl ?? '',
              userId: '$peerId',
              onMessage: onOpen,
            ),
          ),
        AppSheetOption(
          icon: Icons.layers_clear_outlined,
          label: ChatStrings.clearChatContent.tr(),
          onTap: () => _confirmClear(context, row),
        ),
        if (peerId > 0 && !mine && canBlockPeer)
          AppSheetOption(
            icon: Icons.block,
            label: ChatStrings.blockUserBtn.tr(),
            danger: true,
            onTap: () => askToBlockPeer(context, '$peerId', leaveScreen: false),
          ),
        if (peerId > 0 && !mine && (room.serverRoomId ?? 0) > 0)
          AppSheetOption(
            icon: Icons.flag_outlined,
            label: ChatStrings.reportUser.tr(),
            onTap: () => showChatReportDialog(
              context,
              chatRoomId: room.serverRoomId!,
              userId: peerId,
              name: room.title ?? '',
            ),
          ),
        AppSheetOption(
          icon: Icons.delete_outline,
          label: ChatStrings.deleteChatAction.tr(),
          danger: true,
          onTap: () => _confirmDelete(context, row),
        ),
      ],
    );
  }

  /// What a long press on a group or a channel row offers where the list has no selection bar: pin or unpin.
  static Future<void> showPin(BuildContext context, RoomWithLast row) {
    final pinned = row.room.pinnedAt != null;
    return showAppOptionsSheet(
      context,
      options: [
        if ((row.room.serverRoomId ?? 0) > 0)
          AppSheetOption(
            icon: pinned ? Icons.push_pin : Icons.push_pin_outlined,
            label: (pinned ? ChatStrings.unpinChat : ChatStrings.pinChat).tr(),
            onTap: () => pin(context, row, !pinned),
          ),
      ],
    );
  }

  /// Pins or unpins one room of any kind: the list changes at once and goes back with a message when the server refuses.
  static Future<void> pin(BuildContext context, RoomWithLast row, bool pin) async {
    final dao = di<RoomsDao>();
    final room = row.room;
    await dao.setPinned(room.localId, pin ? DateTime.now().millisecondsSinceEpoch : null);
    final result = await execute<void>(() async {
      await di<DioFactory>().post(ChatsEndPoints.pinRoom(room.serverRoomId!), data: {'pinned': pin});
    });
    final error = result.fold((l) => NetworkExceptions.getErrorMessage(l), (_) => null);
    if (error == null) return;
    await dao.setPinned(room.localId, room.pinnedAt);
    if (context.mounted) AppToast.error(context, error);
  }

  static void _confirmClear(BuildContext context, RoomWithLast row) {
    AppDialog.open(
      context: context,
      builder: (dialogCtx) => AppDialog.animated(
        title: ChatStrings.clearChatContent.tr(),
        description: ChatStrings.clearChatContentDesc.tr(),
        conText: ChatStrings.done.tr(),
        onTap: () async {
          Navigator.pop(dialogCtx);
          final serverRoomId = row.room.serverRoomId ?? 0;
          if (serverRoomId > 0) {
            final result = await execute<void>(() async {
              await di<DioFactory>().post(ChatsEndPoints.clearRoom(serverRoomId));
            });
            final error = result.fold((l) => NetworkExceptions.getErrorMessage(l), (_) => null);
            if (error != null) {
              if (context.mounted) AppToast.error(context, error);
              return;
            }
          }
          await di<RoomsDao>().clearHistory(row.room.localId);
        },
      ),
    );
  }

  static void _confirmDelete(BuildContext context, RoomWithLast row) => confirmDelete(context, [row]);

  /// Asks, then deletes the one-to-one conversations in [rows] (for this person only).
  static void confirmDelete(BuildContext context, List<RoomWithLast> rows, {VoidCallback? onDone}) {
    AppDialog.open(
      context: context,
      builder: (dialogCtx) => AppDialog.animated(
        title: ChatStrings.deleteChatTitle.tr(),
        description: ChatStrings.deleteChatSubTitle.tr(),
        conText: ChatStrings.done.tr(),
        onTap: () {
          for (final row in rows) {
            final peerId = row.room.peerUserId;
            if (peerId != null && peerId > 0) {
              di<DeleteChatBloc>().add(DeleteChatEvent(userId: peerId));
            }
            di<RoomsDao>().deleteRoom(row.room.localId);
          }
          Navigator.pop(dialogCtx);
          onDone?.call();
        },
      ),
    );
  }
}

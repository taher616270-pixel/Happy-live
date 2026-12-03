import 'package:general/src/features/chats/common/share_wire.dart';
import 'package:general/src/features/chats/chat_strings.dart';
import 'package:general/src/features/chats/chat_name_look.dart';
import 'package:general/src/features/chats/common/system_preview.dart';
import 'package:general/src/features/chats/data/local/daos/rooms_dao.dart';
import 'package:general/src/features/chats/data/local/tables/chat_tables.dart' as db;
import 'package:general/src/core/index.dart';
import 'package:general/src/features/chats/common/relative_time.dart';
import 'package:general/src/features/messages/data/mappers/drift_message_mapper.dart';
import 'package:general/src/features/messages/domain/entities/user_chat_entity.dart';

class RoomToConversationMapper {
  const RoomToConversationMapper._();

  static UserChatEntity toUserChat(RoomWithLast row) {
    final room = row.room;
    final last = _LastView.of(row);
    return UserChatEntity(
      userId: room.peerUserId ?? 0,
      chatId: room.serverRoomId ?? 0,
      unreadMessage: room.unreadCount,
      name: room.peerUserId != null && Methods.isMe('${room.peerUserId}')
          ? ChatStrings.you.tr()
          : (room.title ?? '').trim().isNotEmpty ? room.title! : (room.peerUserId == null ? '' : chatUnnamedUserName(room.peerUserId!)),
      image: room.avatarUrl ?? '',
      hasColorName: false,
      lastMessage: LastMessageEntity(
        id: last.serverMessageId,
        senderId: last.senderId,
        message: _previewText(last),
        type: last.type == null
            ? null
            : ShareWire.looksLikeShare(last.body)
                ? 'text'
                : _typeWire(last.type!),
        time: timeLabel(row),
        status: _statusOf(last),
        senderDeleted: last.deleteState == db.MessageDeleteState.deletedForAll,
        receiverDeleted: last.deleteState == db.MessageDeleteState.deletedForAll,
      ),
    );
  }

  static String timeLabel(RoomWithLast row) {
    final ms = row.last?.serverCreatedAt ??
        row.last?.createdAtClient ??
        row.room.updatedAt;
    if (ms == null) return '';
    return relativeLabel(ms);
  }

  static String relativeLabel(int ms) => RelativeTime.fromMs(ms);

  static String preview(RoomWithLast row) => _previewText(_LastView.of(row));

  /// The last message of a group or a channel as a row shows it: who sent it, then what it says.
  static String groupPreview(RoomWithLast row, {required int? myId}) {
    final text = preview(row);
    if (text.isEmpty) return text;
    final view = _LastView.of(row);
    final String? who;
    if (view.senderId != null && myId != null && view.senderId == myId) {
      who = ChatStrings.you.tr();
    } else {
      final name = row.preview.senderName?.trim();
      who = (name == null || name.isEmpty) ? null : name;
    }
    return who == null ? text : '$who: $text';
  }

  static String _previewText(_LastView last) {
    if (last.deleteState == db.MessageDeleteState.deletedForAll) {
      return ChatStrings.messageWasDeleted.tr();
    }
    final body = last.body;
    if (ChatSystemPreview.eventOf(body) != null) return '';
    final share = ShareWire.previewText(body);
    if (share != null) return share;
    if (!(last.type?.bodyIsPayload ?? false) &&
        body != null &&
        body.trim().isNotEmpty) {
      return body;
    }
    return last.type?.previewGlyph ?? '';
  }

  static String? _statusOf(_LastView last) => DriftMessageMapper.statusOf(
        state: last.state,
        serverStatus: last.serverStatus,
      );

  static String _typeWire(db.MessageContentType t) => t.listWire;
}

class _LastView {
  const _LastView({
    this.body,
    this.type,
    this.senderId,
    this.serverMessageId,
    this.serverStatus,
    this.state,
    this.deleteState,
  });

  final String? body;
  final db.MessageContentType? type;
  final int? senderId;
  final int? serverMessageId;
  final String? serverStatus;
  final db.MessageState? state;
  final db.MessageDeleteState? deleteState;

  factory _LastView.of(RoomWithLast row) {
    final m = row.last;
    if (m != null) {
      return _LastView(
        body: m.body,
        type: m.type,
        senderId: m.senderId,
        serverMessageId: m.serverMessageId,
        serverStatus: m.serverStatus,
        state: m.state,
        deleteState: m.deleteState,
      );
    }
    final p = row.preview;
    return _LastView(
      body: p.text,
      type: p.type,
      senderId: p.senderId,
      serverMessageId: p.serverMessageId,
      serverStatus: p.status,
      state: p.state,
      deleteState: p.deleteState,
    );
  }
}

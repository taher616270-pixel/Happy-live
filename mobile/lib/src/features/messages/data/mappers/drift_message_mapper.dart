import 'package:general/src/features/chats/common/link_preview.dart';
import 'package:general/src/features/chats/common/message_state.dart';
import 'dart:convert';
import 'dart:io';

import 'package:general/src/features/chats/data/local/app_database.dart' as db;
import 'package:general/src/features/chats/data/local/tables/chat_tables.dart' as db;
import 'package:general/src/features/messages/messages.dart';

class DriftMessageMapper {
  const DriftMessageMapper._();

  static MessagesEntity toEntity(
    db.Message m, {
    required int currentUserId,
    int? chatId,
  }) {
    final isMine = m.senderId == currentUserId;
    final deletedForAll = m.deleteState == db.MessageDeleteState.deletedForAll;
    final deletedForMe = m.deleteState == db.MessageDeleteState.deletedForMe;

    return MessagesEntity(
      id: m.serverMessageId,
      clientKey: m.clientKey,
      userId: m.senderId,
      chatId: chatId,
      status: _statusOf(m),
      type: _typeOf(m.type),
      message: m.body,
      createdAt: _isoOf(m.serverCreatedAt ?? m.createdAtClient),
      senderDeleted: deletedForAll || (deletedForMe && isMine),
      receiverDeleted: deletedForAll || (deletedForMe && !isMine),
      albums: _albumsOf(m.attachmentJson),
      reacts: _reactsOf(m.reactsJson),
      replay: _replyOf(m.replyPreviewJson),
      messageState: _uiStateOf(m.state),
      forwarded: m.forwarded,
      edited: m.editedAt != null,
      linkPreview: LinkPreview.fromWire(m.linkPreviewJson),
      serverSeq: m.serverSeq,
    );
  }

  static String _typeOf(db.MessageContentType t) => t.listWire;

  static MessageState _uiStateOf(db.MessageState s) {
    switch (s) {
      case db.MessageState.pending:
        return MessageState.sending;
      case db.MessageState.failed:
        return MessageState.error;
      case db.MessageState.sent:
      case db.MessageState.delivered:
      case db.MessageState.read:
        return MessageState.sent;
    }
  }

  static String? statusOf({
    required db.MessageState? state,
    required String? serverStatus,
  }) {
    final raw = serverStatus;
    if (state == db.MessageState.read || raw == 'seen' || raw == 'read') {
      return 'seen';
    }
    if (raw != null && raw.isNotEmpty) return raw;
    switch (state) {
      case db.MessageState.delivered:
        return 'delivered';
      case db.MessageState.sent:
        return 'sent';
      case db.MessageState.read:
      case db.MessageState.pending:
      case db.MessageState.failed:
      case null:
        return null;
    }
  }

  static String? _statusOf(db.Message m) => statusOf(
        state: m.state,
        serverStatus: m.serverStatus,
      );

  static String _isoOf(int msEpoch) =>
      DateTime.fromMillisecondsSinceEpoch(msEpoch).toUtc().toIso8601String();

  static List<ReactEntity>? _reactsOf(String? raw) {
    final list = _decodeList(raw);
    if (list == null || list.isEmpty) return null;
    return list.map((e) {
      final map = Map<String, dynamic>.from(e as Map);
      final ur = map['userReact'];
      return ReactEntity(
        id: _asInt(map['id']),
        react: (map['react'] ?? '').toString(),
        userReact: ur is Map
            ? UserReactEntity(
                userId: _asInt(ur['userId']) ?? 0,
                userName: (ur['userName'] ?? '').toString(),
                userImage: (ur['userImage'] ?? '').toString(),
                hasColorName: ur['hasColorName'] as bool?,
              )
            : null,
      );
    }).toList();
  }

  static AlbumsEntity? _albumsOf(String? raw) {
    final map = _decodeMap(raw);
    if (map == null) return null;
    final isLocal = map['isLocal'] == true;
    final type = map['type']?.toString();
    final path = map['file']?.toString();
    final firstFrame = map['firstFrame']?.toString();
    final isLocalVideo = isLocal && type == 'video';
    return AlbumsEntity(
      id: _asInt(map['id']),
      userId: _asInt(map['userId']),
      file: isLocalVideo ? null : path,
      type: type,
      firstFrame: isLocalVideo ? null : firstFrame,
      isLocal: isLocal,
      duration: map['duration']?.toString() ?? '',
      videoFile:
          isLocalVideo && path != null && path.isNotEmpty ? File(path) : null,
      firstFrameFile:
          isLocalVideo && firstFrame != null && firstFrame.isNotEmpty
              ? File(firstFrame)
              : null,
    );
  }

  static ReplayEntity? _replyOf(String? raw) {
    final map = _decodeMap(raw);
    if (map == null) return null;
    final album = map['albums'];
    return ReplayEntity(
      messageId: _asInt(map['messageId']),
      messageUserId: _asInt(map['messageUserId']),
      message: map['message']?.toString(),
      messageType: map['messageType']?.toString(),
      albums: album is Map
          ? AlbumsEntity(
              file: album['file']?.toString(),
              type: album['type']?.toString(),
              firstFrame: album['firstFrame']?.toString(),
            )
          : null,
    );
  }

  static List<dynamic>? _decodeList(String? raw) {
    if (raw == null || raw.isEmpty) return null;
    try {
      final decoded = jsonDecode(raw);
      return decoded is List ? decoded : null;
    } catch (_) {
      return null;
    }
  }

  static Map<String, dynamic>? _decodeMap(String? raw) {
    if (raw == null || raw.isEmpty) return null;
    try {
      final decoded = jsonDecode(raw);
      return decoded is Map ? Map<String, dynamic>.from(decoded) : null;
    } catch (_) {
      return null;
    }
  }

  static int? _asInt(dynamic v) {
    if (v == null) return null;
    if (v is int) return v;
    if (v is num) return v.toInt();
    return int.tryParse(v.toString());
  }
}

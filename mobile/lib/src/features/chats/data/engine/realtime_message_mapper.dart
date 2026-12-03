import 'dart:convert';

import 'package:drift/drift.dart';
import 'package:general/src/features/chats/common/link_preview.dart';
import 'package:general/src/features/chats/data/local/app_database.dart';
import 'package:general/src/features/chats/data/local/tables/chat_tables.dart';

class RealtimeMessageMapper {
  const RealtimeMessageMapper();

  MessagesCompanion? toCompanion(
    Map<String, dynamic> json, {
    required int roomLocalId,
    int? myUserId,
  }) {
    final clientKey = _str(json['client_key']);
    final serverMessageId = _int(json['id'] ?? json['server_message_id']);
    if ((clientKey == null || clientKey.isEmpty) && serverMessageId == null) {
      return null;
    }
    final effectiveUuid = (clientKey != null && clientKey.isNotEmpty)
        ? clientKey
        : 'srv:$serverMessageId';

    final serverSeq = _int(json['server_seq']);
    final senderId = _int(json['user_id'] ?? json['sender_id']);
    final kind = _kind(_str(json['kind']));
    final wireType = _contentType(_str(json['type']));
    final contentType = kind == MessageKind.system && wireType == MessageContentType.unsupported ? MessageContentType.text : wireType;
    final body = _str(json['message']);
    final replyTo = _str(json['reply_to_client_key']);
    final serverCreatedAt = _epochMs(json['created_at'] ?? json['server_created_at']);
    final serverStatus = _str(json['status']);

    final senderDeleted = _truthy(json['sender_deleted']);
    final receiverDeleted = _truthy(json['receiver_deleted']);
    final deletedForAll = senderDeleted && receiverDeleted;
    final deletedForMe = !deletedForAll && myUserId != null && (
      (senderDeleted && senderId != null && senderId == myUserId) ||
      (receiverDeleted && senderId != null && senderId != myUserId)
    );

    return MessagesCompanion(
      clientKey: Value(effectiveUuid),
      serverMessageId:
          serverMessageId == null ? const Value.absent() : Value(serverMessageId),
      roomId: Value(roomLocalId),
      serverSeq: serverSeq == null ? const Value.absent() : Value(serverSeq),
      senderId: senderId == null ? const Value.absent() : Value(senderId),
      kind: Value(kind),
      systemEvent: Value(_str(json['system_event'])),
      systemMetaJson: Value(json['system_meta'] is Map ? jsonEncode(json['system_meta']) : null),
      type: Value(contentType),
      body: Value(body),
      replyToClientKey:
          replyTo == null ? const Value.absent() : Value(replyTo),
      createdAtClient:
          Value(serverCreatedAt ?? DateTime.now().millisecondsSinceEpoch),
      serverCreatedAt:
          serverCreatedAt == null ? const Value.absent() : Value(serverCreatedAt),
      state: Value(_stateFromStatus(serverStatus)),
      deleteState: deletedForAll
          ? const Value(MessageDeleteState.deletedForAll)
          : deletedForMe
              ? const Value(MessageDeleteState.deletedForMe)
              : const Value.absent(),
      serverStatus: Value(serverStatus),
      reactsJson: Value(_reactsJson(json['reacts'])),
      attachmentJson:
          Value(_attachmentJson(json['albums'])),
      replyPreviewJson: Value(_replyJson(
          json['replay'])),
      forwarded: Value(_truthy(json['forwarded'])),
      editedAt: _epochMs(json['edited_at']) == null ? const Value.absent() : Value(_epochMs(json['edited_at'])),
      linkPreviewJson: Value(LinkPreview.encode(json['link_preview'])),
    );
  }

  String? reactsJson(dynamic raw) => _reactsJson(raw);

  /// The time of an edit as the server writes it (ISO text or a number), epoch ms; null when there is none.
  static int? editedAtOf(dynamic raw) => _epochMs(raw);

  static String? _reactsJson(dynamic raw) {
    if (raw is! List || raw.isEmpty) return null;
    final out = <Map<String, dynamic>>[];
    for (final e in raw) {
      if (e is! Map) continue;
      final ur = e['userReact'] ?? e['user_react'] ?? e['user'];
      out.add({
        'id': _int(e['id']),
        'react': (e['react'] ?? e['reaction'] ?? '').toString(),
        if (ur is Map)
          'userReact': {
            'userId': _int(ur['userId'] ?? ur['user_id'] ?? ur['id']),
            'userName':
                (ur['userName'] ?? ur['user_name'] ?? ur['name'] ?? '').toString(),
            'userImage': (ur['userImage'] ??
                    ur['user_image'] ??
                    ur['image'] ??
                    '')
                .toString(),
            'hasColorName': ur['hasColorName'] ?? ur['has_color_name'],
          },
      });
    }
    return out.isEmpty ? null : jsonEncode(out);
  }

  static String? _attachmentJson(dynamic raw) {
    if (raw is List) {
      raw = raw.whereType<Map>().firstOrNull;
    }
    if (raw is! Map) return null;
    final file = raw['file'] ?? raw['url'];
    if (file == null) return null;
    return jsonEncode({
      'id': _int(raw['id']),
      'userId': _int(raw['userId'] ?? raw['user_id']),
      'file': file.toString(),
      'type': (raw['type'] ?? raw['mime'])?.toString(),
      'firstFrame':
          (raw['firstFrame'] ?? raw['first_frame'] ?? raw['frame'] ?? raw['thumb'])
              ?.toString(),
      'duration': (raw['duration'] ?? '').toString(),
    });
  }

  static String? _replyJson(dynamic raw) {
    if (raw is! Map) return null;
    final albums = raw['message_albums'];
    final album = albums is List && albums.isNotEmpty ? albums.first : null;
    return jsonEncode({
      'messageId': _int(raw['message_id']),
      'messageUserId': _int(raw['message_user_id']),
      'message': raw['message']?.toString(),
      'messageType': raw['message_type']?.toString(),
      if (album is Map)
        'albums': {
          'file': album['file']?.toString(),
          'type': album['type']?.toString(),
          'firstFrame': album['frame']?.toString(),
        },
    });
  }

  int? serverRoomId(Map<String, dynamic> json) =>
      _int(json['chat_room_id'] ?? json['room_id']);

  MessageState _stateFromStatus(String? status) {
    switch (status) {
      case 'seen':
      case 'read':
        return MessageState.read;
      case 'delivered':
      case 'received':
        return MessageState.delivered;
      case 'sent':
        return MessageState.sent;
      default:
        return MessageState.delivered;
    }
  }

  MessageKind _kind(String? raw) =>
      raw == 'system' ? MessageKind.system : MessageKind.user;

  MessageContentType _contentType(String? raw) => MessageContentType.fromWire(raw);

  static bool _truthy(dynamic v) =>
      v == true || v == 1 || v == '1' || v == 'true';

  static String? _str(dynamic v) => v?.toString();

  static int? _int(dynamic v) {
    if (v == null) return null;
    if (v is int) return v;
    if (v is num) return v.toInt();
    return int.tryParse(v.toString());
  }

  static int? _epochMs(dynamic v) {
    if (v == null) return null;
    if (v is int) return v;
    if (v is num) return v.toInt();
    final parsed = DateTime.tryParse(v.toString());
    return parsed?.millisecondsSinceEpoch;
  }
}

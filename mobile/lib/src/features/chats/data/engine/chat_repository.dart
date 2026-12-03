import 'package:general/src/features/chats/data/engine/media_upload_progress.dart';
import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:drift/drift.dart';
import 'package:general/src/features/chats/data/local/app_database.dart';
import 'package:general/src/features/chats/data/local/daos/media_uploads_dao.dart';
import 'package:general/src/features/chats/data/local/daos/messages_dao.dart';
import 'package:general/src/features/chats/data/local/daos/outbox_dao.dart';
import 'package:general/src/features/chats/data/local/daos/rooms_dao.dart';
import 'package:general/src/features/chats/data/local/tables/chat_tables.dart';
import 'package:general/src/features/chats/data/engine/chat_http.dart';
import 'package:general/src/features/chats/data/engine/realtime_message_mapper.dart';
import 'package:general/src/features/chats/data/engine/coalesced_calls.dart';
import 'package:general/src/features/chats/data/engine/sync_engine.dart';
import 'package:general/src/features/chats/common/link_preview.dart';
import 'package:general/src/features/chats/common/link_preview_draft.dart';
import 'package:path/path.dart' as p;
import 'package:path_provider/path_provider.dart';
import 'package:uuid/uuid.dart';

/// An edit that already shows on the row, with what [ChatRepository.confirmEdit] and [ChatRepository.putEditBack] need. It waits in the
/// outbox as JSON, so a phone that was closed before the server answered still knows what to confirm or to put back.
class ShownEdit {
  const ShownEdit({required this.roomLocalId, required this.serverMessageId, required this.shownText, required this.before, required this.clientKey});

  factory ShownEdit.fromJson(Map<String, dynamic> json) {
    final before = json['before'] as Map<String, dynamic>;
    return ShownEdit(
      roomLocalId: json['room'] as int,
      serverMessageId: json['id'] as int,
      shownText: json['text'] as String,
      clientKey: json['key'] as String,
      before: EditedWords(body: before['body'] as String?, editedAt: before['editedAt'] as int?, linkPreviewJson: before['card'] as String?),
    );
  }

  final int roomLocalId;
  final int serverMessageId;
  final String shownText;
  final EditedWords before;

  /// The key the outbox holds the edit under: whoever waits for the server's answer waits for this one.
  final String clientKey;

  Map<String, dynamic> toJson() => {
        'room': roomLocalId,
        'id': serverMessageId,
        'text': shownText,
        'key': clientKey,
        'before': {'body': before.body, 'editedAt': before.editedAt, 'card': before.linkPreviewJson},
      };
}

class ChatRepository {
  ChatRepository({
    required RoomsDao roomsDao,
    required MessagesDao messagesDao,
    required OutboxDao outboxDao,
    required MediaUploadsDao mediaUploadsDao,
    required SyncEngine syncEngine,
    required int Function() currentUserId,
    RealtimeHttp? http,
    String? ensureRoomUrl,
    OutboxKick? onEnqueued,
    Uuid uuid = const Uuid(),
    int Function()? clock,
    Future<Directory> Function()? keepDir,
  })  : _roomsDao = roomsDao,
        _messagesDao = messagesDao,
        _outboxDao = outboxDao,
        _mediaUploadsDao = mediaUploadsDao,
        _syncEngine = syncEngine,
        _currentUserId = currentUserId,
        _http = http,
        _ensureRoomUrl = ensureRoomUrl,
        _onEnqueued = onEnqueued,
        _uuid = uuid,
        _clock = clock ?? (() => DateTime.now().millisecondsSinceEpoch),
        _keepDir = keepDir ?? getApplicationDocumentsDirectory;

  final RoomsDao _roomsDao;
  final MessagesDao _messagesDao;
  final OutboxDao _outboxDao;
  final MediaUploadsDao _mediaUploadsDao;
  final SyncEngine _syncEngine;
  final int Function() _currentUserId;
  final RealtimeHttp? _http;
  final String? _ensureRoomUrl;
  final OutboxKick? _onEnqueued;
  final Uuid _uuid;
  final int Function() _clock;
  final Future<Directory> Function() _keepDir;


  Future<int> ensureDmRoom({
    required int serverRoomId,
    int? peerUserId,
    String? title,
    String? avatarUrl,
  }) {
    return _roomsDao.getOrCreateDmRoom(
      serverRoomId: serverRoomId,
      peerUserId: peerUserId,
      title: title,
      avatarUrl: avatarUrl,
    );
  }

  Future<RoomRef?> roomByServerId(int serverRoomId) async {
    final room = await _roomsDao.findByServerRoomId(serverRoomId);
    if (room == null) return null;
    return RoomRef(localId: room.localId, serverRoomId: serverRoomId);
  }

  Future<int> resolveServerRoomId({required int peerUserId}) async {
    final http = _http;
    final url = _ensureRoomUrl;
    if (http == null || url == null || peerUserId <= 0) return 0;
    try {
      final response = await http.post(url, data: {'user_id': peerUserId});
      return _extractChatRoomId(response.data);
    } catch (_) {
      return 0;
    }
  }

  Future<RoomRef> ensureDmRoomResolved({
    required int serverRoomId,
    required int peerUserId,
    String? title,
    String? avatarUrl,
  }) async {
    var resolvedServerId = serverRoomId;
    if (resolvedServerId <= 0) {
      resolvedServerId = await resolveServerRoomId(peerUserId: peerUserId);
    }
    final localId = await ensureDmRoom(
      serverRoomId: resolvedServerId,
      peerUserId: peerUserId,
      title: title,
      avatarUrl: avatarUrl,
    );
    return RoomRef(localId: localId, serverRoomId: resolvedServerId);
  }

  static int _extractChatRoomId(dynamic body) {
    dynamic node = body;
    if (node is Map && node['data'] is Map) node = node['data'];
    if (node is! Map) return 0;
    final raw = node['chat_room_id'] ?? node['id'];
    if (raw is int) return raw;
    if (raw is num) return raw.toInt();
    return int.tryParse(raw?.toString() ?? '') ?? 0;
  }

  Stream<List<RoomWithLast>> watchRooms() => _roomsDao.watchListedRooms();

  Future<int> refreshRooms() => _syncEngine.syncRoomsList();


  Stream<List<Message>> watchMessages(int roomLocalId, {int limit = 50}) =>
      _messagesDao.watchRoomMessages(roomLocalId, limit: limit);

  Future<List<Message>> conversation(int roomLocalId, {int limit = 50}) {
    return _messagesDao.watchRoomMessages(roomLocalId, limit: limit).first;
  }

  Future<List<Message>> olderPage({
    required int roomLocalId,
    required int beforeServerSeq,
    int limit = 50,
  }) {
    return _messagesDao.getOlderPage(
      roomId: roomLocalId,
      beforeServerSeq: beforeServerSeq,
      limit: limit,
    );
  }


  /// The card shown on a message of mine while it waits to be sent: the one the composer showed, unless the person removed it (the server
  /// then writes none, and its answer replaces this either way).
  static Value<String?> _linkPreviewValue(LinkPreview? card, bool declined) {
    if (declined || card == null) return const Value.absent();
    return Value(LinkPreview.encode(card));
  }

  Future<SentMessage> send({
    required int roomLocalId,
    required int peerUserId,
    String? body,
    MessageContentType type = MessageContentType.text,
    String? replyToClientKey,
    int? replyToServerMessageId,
    String? mediaLocalRef,
    String? mediaRemoteRef,
    String? attachmentJson,
    String? duration,
    String? clientKey,
    LinkPreview? linkPreview,
    bool noLinkPreview = false,
  }) async {
    final uuid = clientKey ?? _uuid.v4();
    final now = _clock();
    final senderId = _currentUserId();

    final existing = await _messagesDao.findByClientKey(uuid);
    if (existing != null) {
      return SentMessage(
        clientKey: uuid,
        localId: existing.localId,
        alreadyQueued: true,
      );
    }

    final localId = await _messagesDao.insertPending(MessagesCompanion(
      clientKey: Value(uuid),
      roomId: Value(roomLocalId),
      senderId: Value(senderId),
      kind: const Value(MessageKind.user),
      type: Value(type),
      body: body == null ? const Value.absent() : Value(body),
      attachmentJson: attachmentJson == null
          ? const Value.absent()
          : Value(attachmentJson),
      replyToClientKey: replyToClientKey == null
          ? const Value.absent()
          : Value(replyToClientKey),
      replyPreviewJson: await _replyPreviewOf(replyToServerMessageId),
      linkPreviewJson: _linkPreviewValue(linkPreview, noLinkPreview),
      createdAtClient: Value(now),
      state: const Value(MessageState.pending),
    ));

    await _roomsDao.applyOutgoingMessageMeta(
      roomLocalId: roomLocalId,
      lastMessageLocalId: localId,
      createdAtClient: now,
    );

    final payload = <String, dynamic>{
      'client_key': uuid,
      'user_id': peerUserId,
      if (noLinkPreview) 'no_link_preview': true,
      if (body != null) 'message': body,
      'type': _typeWire(type),
      if (mediaRemoteRef != null) 'file': mediaRemoteRef,
      if (duration != null) 'duration': duration,
      if (replyToServerMessageId != null) 'message_id': replyToServerMessageId,
      if (replyToClientKey != null)
        'reply_to_client_key': replyToClientKey,
    };

    await _outboxDao.enqueue(OutboxCompanion(
      opType: const Value(OutboxOpType.sendMsg),
      clientKey: Value(uuid),
      roomId: Value(roomLocalId),
      payloadJson: Value(jsonEncode(payload)),
      mediaLocalRef:
          mediaLocalRef == null ? const Value.absent() : Value(mediaLocalRef),
      createdAt: Value(now),
    ));

    _onEnqueued?.call();

    return SentMessage(clientKey: uuid, localId: localId);
  }

  /// "Forward": a copy of a message already in the chat database goes to another conversation, marked forwarded. The server copies
  /// the words and the stored files by reference, so nothing is uploaded again: the queued request carries only which message.
  /// [sendPath] is the group or channel send route; null sends to [peerUserId] as a one-to-one message.
  Future<SentMessage?> forward({
    required int sourceServerMessageId,
    required int roomLocalId,
    int? peerUserId,
    String? sendPath,
    String? clientKey,
  }) async {
    final source = await _messagesDao.findByServerMessageId(sourceServerMessageId);
    if (source == null || source.kind != MessageKind.user || source.deleteState != MessageDeleteState.none) return null;
    if (sendPath == null && peerUserId == null) return null;
    final uuid = clientKey ?? _uuid.v4();
    final now = _clock();

    final existing = await _messagesDao.findByClientKey(uuid);
    if (existing != null) {
      return SentMessage(clientKey: uuid, localId: existing.localId, alreadyQueued: true);
    }

    final localId = await _messagesDao.insertPending(MessagesCompanion(
      clientKey: Value(uuid),
      roomId: Value(roomLocalId),
      senderId: Value(_currentUserId()),
      kind: const Value(MessageKind.user),
      type: Value(source.type),
      body: source.body == null ? const Value.absent() : Value(source.body),
      attachmentJson: source.attachmentJson == null ? const Value.absent() : Value(source.attachmentJson),
      forwarded: const Value(true),
      createdAtClient: Value(now),
      state: const Value(MessageState.pending),
    ));

    await _roomsDao.applyOutgoingMessageMeta(roomLocalId: roomLocalId, lastMessageLocalId: localId, createdAtClient: now);

    final payload = <String, dynamic>{
      if (sendPath != null) '__path': sendPath else 'user_id': peerUserId,
      'client_key': uuid,
      'forward_of': sourceServerMessageId,
    };
    await _outboxDao.enqueue(OutboxCompanion(
      opType: const Value(OutboxOpType.sendMsg),
      clientKey: Value(uuid),
      roomId: Value(roomLocalId),
      payloadJson: Value(jsonEncode(payload)),
      createdAt: Value(now),
    ));
    _onEnqueued?.call();

    return SentMessage(clientKey: uuid, localId: localId);
  }

  Future<SentMessage> sendMedia({
    required int roomLocalId,
    required int peerUserId,
    required String localPath,
    required MessageContentType type,
    String? thumbLocalPath,
    String? duration,
    String? caption,
    int? replyToServerMessageId,
  }) async {
    final uuid = _uuid.v4();
    if (type == MessageContentType.audio) localPath = await _keepVoice(localPath, uuid);

    await _mediaUploadsDao.upsert(MediaUploadsCompanion(
      clientKey: Value(uuid),
      localPath: Value(localPath),
      thumbLocalPath: thumbLocalPath == null
          ? const Value.absent()
          : Value(thumbLocalPath),
      uploadState: const Value(MediaUploadState.queued),
    ));

    return send(
      roomLocalId: roomLocalId,
      peerUserId: peerUserId,
      type: type,
      body: caption == null || caption.trim().isEmpty ? null : caption.trim(),
      mediaLocalRef: uuid,
      clientKey: uuid,
      duration: duration,
      attachmentJson: _localAttachmentJson(
        file: localPath,
        type: _typeWire(type),
        firstFrame: thumbLocalPath,
        duration: duration,
      ),
      replyToServerMessageId: replyToServerMessageId,
    );
  }

  /// A recording lives in the temp folder, which the system may clear while the send waits for the network: it moves
  /// to the app's own folder first. When that fails the recording stays where it is.
  Future<String> _keepVoice(String path, String key) async {
    try {
      final dir = Directory(p.join((await _keepDir()).path, 'chat_voice'));
      if (p.isWithin(dir.path, path)) return path;
      await dir.create(recursive: true);
      final kept = File(p.join(dir.path, '$key${p.extension(path)}'));
      await File(path).copy(kept.path);
      await File(path).delete();
      return kept.path;
    } catch (_) {
      return path;
    }
  }

  /// The cross on a bubble that is uploading: the bytes stop, the queued send is dropped and the message
  /// is removed like on WhatsApp. False when the message is not sending any more (it went out first).
  Future<bool> cancelUpload(String clientKey) async {
    MediaUploadProgress.cancel(clientKey);
    final message = await _messagesDao.findByClientKey(clientKey);
    if (message == null || message.state != MessageState.pending) return false;
    await _outboxDao.removeByClientKey(clientKey);
    await _mediaUploadsDao.markFailed(clientKey);
    await _messagesDao.markFailed(clientKey);
    return discardFailed(clientKey);
  }

  /// Optimistic attachment JSON for an own, still-uploading media message. Carries
  /// the on-device path + `isLocal:true` so [DriftMessageMapper] renders the local
  /// file (not a network url) until the server echo replaces it.
  static String _localAttachmentJson({
    required String file,
    required String type,
    String? firstFrame,
    String? duration,
  }) {
    return jsonEncode({
      'file': file,
      'type': type,
      'isLocal': true,
      if (firstFrame != null) 'firstFrame': firstFrame,
      'duration': duration ?? '',
    });
  }

  Future<SentMessage> sendGroup({
    required int roomLocalId,
    required int serverGroupId,
    required String sendPath,
    String? body,
    MessageContentType type = MessageContentType.text,
    String? replyToClientKey,
    int? replyToServerMessageId,
    String? mediaLocalRef,
    String? attachmentJson,
    String? duration,
    String? clientKey,
    LinkPreview? linkPreview,
    bool noLinkPreview = false,
  }) async {
    final uuid = clientKey ?? _uuid.v4();
    final now = _clock();
    final senderId = _currentUserId();

    final existing = await _messagesDao.findByClientKey(uuid);
    if (existing != null) {
      return SentMessage(
        clientKey: uuid,
        localId: existing.localId,
        alreadyQueued: true,
      );
    }

    final localId = await _messagesDao.insertPending(MessagesCompanion(
      clientKey: Value(uuid),
      roomId: Value(roomLocalId),
      senderId: Value(senderId),
      kind: const Value(MessageKind.user),
      type: Value(type),
      body: body == null ? const Value.absent() : Value(body),
      attachmentJson: attachmentJson == null
          ? const Value.absent()
          : Value(attachmentJson),
      replyToClientKey: replyToClientKey == null
          ? const Value.absent()
          : Value(replyToClientKey),
      replyPreviewJson: await _replyPreviewOf(replyToServerMessageId),
      linkPreviewJson: _linkPreviewValue(linkPreview, noLinkPreview),
      createdAtClient: Value(now),
      state: const Value(MessageState.pending),
    ));

    await _roomsDao.applyOutgoingMessageMeta(
      roomLocalId: roomLocalId,
      lastMessageLocalId: localId,
      createdAtClient: now,
    );

    final payload = <String, dynamic>{
      '__path': sendPath,
      'client_key': uuid,
      if (noLinkPreview) 'no_link_preview': true,
      if (body != null) 'message': body,
      'type': _typeWire(type),
      if (duration != null) 'duration': duration,
      if (replyToServerMessageId != null) 'reply_to': replyToServerMessageId,
      if (replyToClientKey != null)
        'reply_to_client_key': replyToClientKey,
    };

    await _outboxDao.enqueue(OutboxCompanion(
      opType: const Value(OutboxOpType.sendMsg),
      clientKey: Value(uuid),
      roomId: Value(roomLocalId),
      payloadJson: Value(jsonEncode(payload)),
      mediaLocalRef:
          mediaLocalRef == null ? const Value.absent() : Value(mediaLocalRef),
      createdAt: Value(now),
    ));

    _onEnqueued?.call();

    return SentMessage(clientKey: uuid, localId: localId);
  }

  Future<SentMessage> sendGroupMedia({
    required int roomLocalId,
    required int serverGroupId,
    required String sendPath,
    required String localPath,
    required MessageContentType type,
    String? thumbLocalPath,
    String? duration,
    String? caption,
    int? replyToServerMessageId,
  }) async {
    final uuid = _uuid.v4();

    await _mediaUploadsDao.upsert(MediaUploadsCompanion(
      clientKey: Value(uuid),
      localPath: Value(localPath),
      thumbLocalPath: thumbLocalPath == null
          ? const Value.absent()
          : Value(thumbLocalPath),
      uploadState: const Value(MediaUploadState.queued),
    ));

    return sendGroup(
      roomLocalId: roomLocalId,
      serverGroupId: serverGroupId,
      sendPath: sendPath,
      type: type,
      body: caption == null || caption.trim().isEmpty ? null : caption.trim(),
      mediaLocalRef: uuid,
      clientKey: uuid,
      duration: duration,
      attachmentJson: _localAttachmentJson(
        file: localPath,
        type: _typeWire(type),
        firstFrame: thumbLocalPath,
        duration: duration,
      ),
      replyToServerMessageId: replyToServerMessageId,
    );
  }

  Future<RoomRef> openGroupConversation({
    required int serverGroupRoomId,
    int? serverGroupId,
    String? title,
    String? avatarUrl,
    String? myRole,
    RoomType kind = RoomType.group,
  }) async {
    final localId = await _roomsDao.upsertByServerRoomId(RoomsCompanion(
      serverRoomId: Value(serverGroupRoomId),
      type: Value(kind),
      groupId:
          serverGroupId == null ? const Value.absent() : Value(serverGroupId),
      title: title == null ? const Value.absent() : Value(title),
      avatarUrl: avatarUrl == null ? const Value.absent() : Value(avatarUrl),
      myRole: myRole == null ? const Value.absent() : Value(myRole),
    ));
    _syncEngine.backfillLatest(
      roomLocalId: localId,
      serverRoomId: serverGroupRoomId,
    ).catchError((_) => 0);
    _syncEngine.syncRoom(
      roomLocalId: localId,
      serverRoomId: serverGroupRoomId,
    ).catchError((_) => 0);
    return RoomRef(localId: localId, serverRoomId: serverGroupRoomId);
  }

  Future<void> retry(String clientKey, {String? sendPath}) async {
    final message = await _messagesDao.findByClientKey(clientKey);
    if (message == null) return;
    if (message.state == MessageState.sent ||
        message.state == MessageState.delivered ||
        message.state == MessageState.read) {
      return;
    }

    final now = _clock();
    final isMedia = message.type == MessageContentType.image ||
        message.type == MessageContentType.video ||
        message.type == MessageContentType.audio;
    if (isMedia) {
      final upload = await _mediaUploadsDao.findByClientKey(clientKey);
      final stillThere = upload != null && File(upload.localPath).existsSync();
      if (!stillThere) return;
      await _mediaUploadsDao.requeue(clientKey);
    }

    await _messagesDao.requeueForRetry(clientKey, now);
    await _roomsDao.applyOutgoingMessageMeta(
      roomLocalId: message.roomId,
      lastMessageLocalId: message.localId,
      createdAtClient: now,
    );

    final existing = await _outboxDao.findByClientKey(clientKey);
    if (existing == null) {
      final peerUserId = (await _roomsDao.findByLocalId(message.roomId))?.peerUserId;
      final payload = <String, dynamic>{
        if (sendPath != null) '__path': sendPath,
        'client_key': clientKey,
        if (peerUserId != null && sendPath == null) 'user_id': peerUserId,
        if (message.body != null) 'message': message.body,
        'type': _typeWire(message.type),
        if (isMedia && _attachedDuration(message.attachmentJson) != null)
          'duration': _attachedDuration(message.attachmentJson),
        if (message.replyToClientKey != null)
          'reply_to_client_key': message.replyToClientKey,
      };
      await _outboxDao.enqueue(OutboxCompanion(
        opType: const Value(OutboxOpType.sendMsg),
        clientKey: Value(clientKey),
        roomId: Value(message.roomId),
        payloadJson: Value(jsonEncode(payload)),
        mediaLocalRef: isMedia ? Value(clientKey) : const Value.absent(),
        createdAt: Value(now),
      ));
    } else {
      await _outboxDao.recordFailure(
        localId: existing.localId,
        nextRetryAt: now,
        error: 'manual_retry',
      );
    }
    _onEnqueued?.call();
  }

  static String? _attachedDuration(String? attachmentJson) {
    if (attachmentJson == null) return null;
    try {
      final decoded = jsonDecode(attachmentJson);
      final value = decoded is Map ? decoded['duration']?.toString() : null;
      return value == null || value.isEmpty ? null : value;
    } catch (_) {
      return null;
    }
  }

  Future<bool> discardFailed(String clientKey) async {
    final message = await _messagesDao.findByClientKey(clientKey);
    if (message == null || message.state != MessageState.failed) return false;
    await _outboxDao.removeByClientKey(clientKey);
    await _mediaUploadsDao.remove(clientKey);
    await _messagesDao.deleteByClientKey(clientKey);
    await _roomsDao.repointLastMessageAfterRemoval(
      message.roomId,
      message.localId,
    );
    return true;
  }


  Future<RoomRef> openConversation({
    required int serverRoomId,
    int? peerUserId,
    String? title,
    String? avatarUrl,
  }) async {
    final localId = await ensureDmRoom(
      serverRoomId: serverRoomId,
      peerUserId: peerUserId,
      title: title,
      avatarUrl: avatarUrl,
    );
    await _syncEngine.syncRoom(roomLocalId: localId, serverRoomId: serverRoomId);
    return RoomRef(localId: localId, serverRoomId: serverRoomId);
  }

  Future<int> syncRoom({
    required int roomLocalId,
    required int serverRoomId,
  }) {
    return _syncEngine.syncRoom(
      roomLocalId: roomLocalId,
      serverRoomId: serverRoomId,
    );
  }

  Future<int> backfillLatest({
    required int roomLocalId,
    required int serverRoomId,
    int limit = 50,
  }) {
    return _syncEngine.backfillLatest(
      roomLocalId: roomLocalId,
      serverRoomId: serverRoomId,
      limit: limit,
    );
  }


  Future<void> markRead({required int roomLocalId, required int upToSeq}) {
    return _roomsDao.markRead(roomLocalId, upToSeq);
  }

  Future<void> clearUnread(int roomLocalId) => _roomsDao.clearUnread(roomLocalId);

  /// The reader's last read sequence when the conversation opens, or null when nothing in it is unread. Read before [clearUnread].
  Future<int?> unreadBoundary(int roomLocalId) async {
    final room = await _roomsDao.findByLocalId(roomLocalId);
    if (room == null || room.unreadCount <= 0) return null;
    return room.myLastReadSeq;
  }

  Future<int> roomLastSeq(int roomLocalId) async {
    final room = await _roomsDao.findByLocalId(roomLocalId);
    return room?.lastServerSeq ?? 0;
  }

  /// Overridable so a test does not wait the real seconds.
  static Duration readReceiptEvery = const Duration(seconds: 5);
  final CoalescedCalls<int> _readReceipts = CoalescedCalls<int>(() => readReceiptEvery);

  /// A busy conversation moves the newest seq on every message; the server is told at most twice per window, the newest seq last.
  Future<void> markReadRemote({
    required int roomLocalId,
    required String readPath,
    required int upToSeq,
  }) async {
    _readReceipts(roomLocalId, () => _enqueueReadReceipt(roomLocalId, readPath, upToSeq));
  }

  Future<void> _enqueueReadReceipt(int roomLocalId, String readPath, int upToSeq) async {
    await _outboxDao.enqueue(OutboxCompanion(
      opType: const Value(OutboxOpType.markRead),
      clientKey: Value(_uuid.v4()),
      roomId: Value(roomLocalId),
      payloadJson:
          Value(jsonEncode({'__path': readPath, 'last_read_seq': upToSeq})),
      createdAt: Value(_clock()),
    ));
    _onEnqueued?.call();
  }

  Future<void> setDraft(int roomLocalId, String? draft) =>
      _roomsDao.setDraft(roomLocalId, draft);


  Future<void> react({
    required int roomLocalId,
    required int serverMessageId,
    required String reactType,
    required String reactPath,
  }) async {
    final msg = await _messagesDao.findByServerMessageId(serverMessageId);
    if (msg == null) return;

    final updated = _toggleReact(msg.reactsJson, reactType, _currentUserId());
    await _messagesDao.setReactsByServerId(serverMessageId, updated);

    await _outboxDao.enqueue(OutboxCompanion(
      opType: const Value(OutboxOpType.react),
      clientKey: Value(_uuid.v4()),
      roomId: Value(roomLocalId),
      payloadJson: Value(jsonEncode({
        '__path': reactPath,
        'message_id': serverMessageId,
        'react': reactType,
      })),
      createdAt: Value(_clock()),
    ));
    _onEnqueued?.call();
  }

  Future<void> deleteMessages({
    required int roomLocalId,
    required List<int> serverMessageIds,
    required bool forEveryone,
    required String deletePath,
  }) async {
    if (serverMessageIds.isEmpty) return;

    await _messagesDao.setDeleteStateByServerIds(
      serverMessageIds,
      forEveryone
          ? MessageDeleteState.deletedForAll
          : MessageDeleteState.deletedForMe,
    );

    await _outboxDao.enqueue(OutboxCompanion(
      opType: const Value(OutboxOpType.delete),
      clientKey: Value(_uuid.v4()),
      roomId: Value(roomLocalId),
      payloadJson: Value(jsonEncode({
        '__path': deletePath,
        'id': serverMessageIds.map((e) => e.toString()).toList(),
      })),
      createdAt: Value(_clock()),
    ));
    _onEnqueued?.call();
  }

  /// The words of an edit show before the server has answered: the row takes them with the time of this phone (and keeps its card only while the
  /// first link is the same), and the room list shows them if it is the last message. Null when the phone holds no such message.
  Future<ShownEdit?> showEditNow({required int serverMessageId, required String text, required String clientKey}) async {
    final row = await _messagesDao.findByServerMessageId(serverMessageId);
    if (row == null) return null;
    final card = LinkPreview.fromWire(row.linkPreviewJson);
    final before = await _messagesDao.applyEditNow(serverMessageId, text, _clock(), keepCard: card != null && LinkPreviewDraft.firstLink(text) == card.url);
    if (before == null) return null;
    await _roomsDao.refreshLastMessagePreview(row.roomId);
    return ShownEdit(roomLocalId: row.roomId, serverMessageId: serverMessageId, shownText: text, before: before, clientKey: clientKey);
  }

  /// Shows the edit now and queues it like a deletion or a reaction: the outbox asks the server, and asks again after a restart if the
  /// answer never came. [path] and [body] are what the route of the room's kind takes. Null when the phone holds no such message.
  Future<ShownEdit?> queueEdit({required int serverMessageId, required String text, required String path, required Map<String, dynamic> body}) async {
    final clientKey = _uuid.v4();
    final shown = await showEditNow(serverMessageId: serverMessageId, text: text, clientKey: clientKey);
    if (shown == null) return null;
    await _outboxDao.enqueue(OutboxCompanion(
      opType: const Value(OutboxOpType.edit),
      clientKey: Value(clientKey),
      roomId: Value(shown.roomLocalId),
      payloadJson: Value(jsonEncode({'__path': path, '__shown': shown.toJson(), ...body})),
      createdAt: Value(_clock()),
    ));
    _onEnqueued?.call();
    return shown;
  }

  /// The server took the edit: its words, time and card replace the guess of this phone (not when another edit has replaced the words meanwhile).
  Future<void> confirmEdit(ShownEdit shown, {required String text, required dynamic editedAt, Map<dynamic, dynamic> answer = const {}}) async {
    await _messagesDao.confirmEdit(shown.serverMessageId, shown.shownText, text, RealtimeMessageMapper.editedAtOf(editedAt) ?? _clock(),
        linkPreviewJson: MessagesDao.linkPreviewOfEdit(answer));
    await _roomsDao.refreshLastMessagePreview(shown.roomLocalId);
  }

  /// The server refused the edit: the old words, time and card come back (not when another edit has replaced the words meanwhile).
  Future<void> putEditBack(ShownEdit shown) async {
    await _messagesDao.revertEdit(shown.serverMessageId, shown.shownText, shown.before);
    await _roomsDao.refreshLastMessagePreview(shown.roomLocalId);
  }

  Future<void> deleteGroupMessages({
    required int roomLocalId,
    required List<int> serverMessageIds,
    required String deletePath,
  }) async {
    if (serverMessageIds.isEmpty) return;

    await _messagesDao.setDeleteStateByServerIds(
      serverMessageIds,
      MessageDeleteState.deletedForAll,
    );

    await _outboxDao.enqueue(OutboxCompanion(
      opType: const Value(OutboxOpType.delete),
      clientKey: Value(_uuid.v4()),
      roomId: Value(roomLocalId),
      payloadJson: Value(jsonEncode({
        '__path': deletePath,
        'id': serverMessageIds.map((e) => e.toString()).toList(),
      })),
      createdAt: Value(_clock()),
    ));
    _onEnqueued?.call();
  }

  static String? _toggleReact(String? raw, String reactType, int userId) {
    List<dynamic> list;
    try {
      final decoded = (raw == null || raw.isEmpty) ? <dynamic>[] : jsonDecode(raw);
      list = decoded is List ? List<dynamic>.from(decoded) : <dynamic>[];
    } catch (_) {
      list = <dynamic>[];
    }

    int indexOfMine() {
      for (var i = 0; i < list.length; i++) {
        final e = list[i];
        if (e is! Map) continue;
        final ur = e['userReact'];
        if (ur is Map && _eqInt(ur['userId'], userId)) return i;
      }
      return -1;
    }

    final idx = indexOfMine();
    if (idx >= 0) {
      final current = Map<String, dynamic>.from(list[idx] as Map);
      if ((current['react'] ?? '').toString() == reactType) {
        list.removeAt(idx);
      } else {
        current['react'] = reactType;
        list[idx] = current;
      }
    } else {
      list.add({
        'react': reactType,
        'userReact': {'userId': userId},
      });
    }
    return list.isEmpty ? null : jsonEncode(list);
  }

  static bool _eqInt(dynamic a, int b) {
    if (a is int) return a == b;
    if (a is num) return a.toInt() == b;
    return int.tryParse(a?.toString() ?? '') == b;
  }

  /// The quote a reply carries from the first moment, read from the message it answers (the server sends the same shape back).
  Future<Value<String>> _replyPreviewOf(int? serverMessageId) async {
    if (serverMessageId == null) return const Value.absent();
    final original = await _messagesDao.findByServerMessageId(serverMessageId);
    if (original == null) return const Value.absent();
    Object? album;
    final raw = original.attachmentJson;
    if (raw != null && raw.isNotEmpty) {
      try {
        final decoded = jsonDecode(raw);
        if (decoded is Map) {
          album = {'file': decoded['file'], 'type': decoded['type'], 'firstFrame': decoded['firstFrame']};
        }
      } catch (_) {}
    }
    return Value(jsonEncode({
      'messageId': serverMessageId,
      'messageUserId': original.senderId,
      'message': original.body,
      'messageType': original.type.listWire,
      if (album != null) 'albums': album,
    }));
  }

  static String _typeWire(MessageContentType type) => type.sendWire;
}

class RoomRef {
  const RoomRef({required this.localId, required this.serverRoomId});

  final int localId;
  final int serverRoomId;
}

class SentMessage {
  const SentMessage({
    required this.clientKey,
    required this.localId,
    this.alreadyQueued = false,
  });

  final String clientKey;

  final int localId;

  final bool alreadyQueued;
}

typedef OutboxKick = void Function();

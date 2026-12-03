import 'package:drift/drift.dart';

import '../../../common/system_preview.dart';
import '../app_database.dart';
import '../tables/chat_tables.dart';

part 'rooms_dao.g.dart';

class LastPreview {
  const LastPreview({
    this.text,
    this.type,
    this.senderId,
    this.senderName,
    this.serverMessageId,
    this.status,
    this.state,
    this.deleteState,
  });

  final String? text;
  final MessageContentType? type;
  final int? senderId;
  final String? senderName;
  final int? serverMessageId;
  final String? status;
  final MessageState? state;
  final MessageDeleteState? deleteState;

  bool get isEmpty =>
      type == null &&
      (text == null || text!.isEmpty) &&
      serverMessageId == null &&
      state == null;

  static LastPreview fromRoom(Room room) {
    return LastPreview(
      text: room.lastPreviewText,
      type: room.lastPreviewType == null
          ? null
          : MessageContentType.fromId(room.lastPreviewType!),
      senderId: room.lastPreviewSenderId,
      senderName: room.lastPreviewSenderName,
      serverMessageId: room.lastPreviewServerMessageId,
      status: room.lastPreviewStatus,
      state: room.lastPreviewState == null
          ? null
          : MessageState.values[room.lastPreviewState!],
      deleteState: room.lastPreviewDeleteState == null
          ? null
          : MessageDeleteState.values[room.lastPreviewDeleteState!],
    );
  }
}

class RoomWithLast {
  const RoomWithLast({required this.room, this.last, LastPreview? preview})
      : _preview = preview;
  final Room room;
  final Message? last;
  final LastPreview? _preview;

  LastPreview get preview => _preview ?? LastPreview.fromRoom(room);
}

class MessageHit {
  const MessageHit({required this.message, required this.room});
  final Message message;
  final Room room;
}

@DriftAccessor(tables: [Rooms, Messages])
class RoomsDao extends DatabaseAccessor<AppDatabase> with _$RoomsDaoMixin {
  RoomsDao(super.db);

  /// A direct chat that was opened but where nobody has written yet: it exists so the first message has a place to go, and it is no row of the list.
  static bool _neverWrittenIn(Room room) =>
      room.type == RoomType.dm &&
      room.lastMessageLocalId == null &&
      room.lastServerSeq == 0 &&
      LastPreview.fromRoom(room).isEmpty;

  /// The rows of the chats list: every room except a direct chat nobody has written in.
  Stream<List<RoomWithLast>> watchListedRooms() =>
      watchRoomsWithLast().map((rows) => rows.where((row) => !_neverWrittenIn(row.room)).toList());

  Stream<List<RoomWithLast>> watchRoomsWithLast() {
    final query = select(rooms)
      ..orderBy([
        (r) => OrderingTerm(expression: r.pinnedAt.isNotNull(), mode: OrderingMode.desc),
        (r) => OrderingTerm(expression: r.pinnedAt, mode: OrderingMode.desc),
        (r) => OrderingTerm(expression: r.updatedAt, mode: OrderingMode.desc),
      ]);
    return query.watch().map(
          (rows) => rows
              .map((room) => RoomWithLast(
                    room: room,
                    preview: LastPreview.fromRoom(room),
                  ))
              .toList(),
        );
  }

  Future<List<({int localId, int serverRoomId})>> serverRoomsNewestFirst() async {
    final rows = await (select(rooms)
          ..where((r) => r.serverRoomId.isNotNull())
          ..orderBy([
            (r) => OrderingTerm(expression: r.updatedAt, mode: OrderingMode.desc),
            (r) => OrderingTerm(expression: r.localId, mode: OrderingMode.desc),
          ]))
        .get();
    return [
      for (final r in rows)
        if ((r.serverRoomId ?? 0) > 0)
          (localId: r.localId, serverRoomId: r.serverRoomId!),
    ];
  }

  /// The chats list search: a channel is found on the updates page, so it is left out here unless [withChannels].
  Future<List<RoomWithLast>> searchRooms(String query, {bool withChannels = false}) async {
    final like = '%${query.trim()}%';
    final q = select(rooms).join([
      leftOuterJoin(
        messages,
        messages.localId.equalsExp(rooms.lastMessageLocalId),
      ),
    ])
      ..where(rooms.title.like(like) & (withChannels ? const Constant(true) : rooms.type.equalsValue(RoomType.channel).not()))
      ..orderBy([
        OrderingTerm(expression: rooms.updatedAt, mode: OrderingMode.desc),
      ]);
    final rows = await q.get();
    return rows
        .map((row) => RoomWithLast(
              room: row.readTable(rooms),
              last: row.readTableOrNull(messages),
            ))
        .toList();
  }

  Future<List<MessageHit>> searchMessages(String query, {int limit = 60, bool withChannels = false}) async {
    final like = '%${query.trim()}%';
    final q = select(messages).join([
      innerJoin(rooms, rooms.localId.equalsExp(messages.roomId)),
    ])
      ..where(messages.body.like(like) & (withChannels ? const Constant(true) : rooms.type.equalsValue(RoomType.channel).not()))
      ..orderBy([
        OrderingTerm(
          expression: messages.serverCreatedAt,
          mode: OrderingMode.desc,
        ),
      ])
      ..limit(limit);
    final rows = await q.get();
    return rows
        .map((row) => MessageHit(
              message: row.readTable(messages),
              room: row.readTable(rooms),
            ))
        .where((hit) =>
            hit.message.deleteState != MessageDeleteState.deletedForAll &&
            (hit.message.body ?? '').isNotEmpty)
        .toList();
  }

  Future<Room?> findByServerRoomId(int serverRoomId) {
    return (select(rooms)..where((r) => r.serverRoomId.equals(serverRoomId)))
        .getSingleOrNull();
  }

  Future<Room?> findByPeerUserId(int peerUserId) async {
    final rows = await (select(rooms)
          ..where((r) =>
              r.peerUserId.equals(peerUserId) &
              r.type.equalsValue(RoomType.dm))
          ..orderBy([(r) => OrderingTerm.desc(r.serverRoomId)]))
        .get();
    if (rows.isEmpty) return null;
    return rows.firstWhere((r) => (r.serverRoomId ?? 0) > 0,
        orElse: () => rows.first);
  }

  Future<Room?> findByLocalId(int localId) {
    return (select(rooms)..where((r) => r.localId.equals(localId)))
        .getSingleOrNull();
  }

  Future<int> upsertByServerRoomId(RoomsCompanion entry) async {
    return transaction(() async {
      int realLocalId;
      if (entry.serverRoomId.present && entry.serverRoomId.value != null) {
        final existing = await findByServerRoomId(entry.serverRoomId.value!);
        if (existing != null) {
          await (update(rooms)..where((r) => r.localId.equals(existing.localId)))
              .write(entry);
          realLocalId = existing.localId;
        } else {
          realLocalId = await into(rooms).insert(entry);
        }
      } else {
        return into(rooms).insert(entry);
      }

      final sid = entry.serverRoomId.value ?? 0;
      final isDm = entry.type.present && entry.type.value == RoomType.dm;
      if (sid > 0 && isDm) {
        int? peerId;
        if (entry.peerUserId.present) {
          peerId = entry.peerUserId.value;
        } else {
          peerId = (await findByLocalId(realLocalId))?.peerUserId;
        }
        if (peerId != null) {
          final orphans = await (select(rooms)
                ..where((r) =>
                    r.peerUserId.equals(peerId!) &
                    r.type.equalsValue(RoomType.dm) &
                    r.localId.isNotValue(realLocalId) &
                    (r.serverRoomId.isNull() | r.serverRoomId.equals(0))))
              .get();
          for (final orphan in orphans) {
            await _migrateMessages(
              fromRoomLocalId: orphan.localId,
              toRoomLocalId: realLocalId,
            );
            await (delete(rooms)..where((r) => r.localId.equals(orphan.localId)))
                .go();
          }
        }
      }
      return realLocalId;
    });
  }

  Future<void> _migrateMessages({
    required int fromRoomLocalId,
    required int toRoomLocalId,
  }) async {
    await customUpdate(
      'UPDATE OR IGNORE messages SET room_id = ? WHERE room_id = ?',
      variables: [
        Variable.withInt(toRoomLocalId),
        Variable.withInt(fromRoomLocalId),
      ],
      updates: {messages},
      updateKind: UpdateKind.update,
    );
  }

  Future<int> getOrCreateDmRoom({
    required int serverRoomId,
    int? peerUserId,
    String? title,
    String? avatarUrl,
  }) async {
    return transaction(() async {
      final meta = RoomsCompanion(
        serverRoomId: Value(serverRoomId),
        type: const Value(RoomType.dm),
        peerUserId:
            peerUserId == null ? const Value.absent() : Value(peerUserId),
        title: title == null ? const Value.absent() : Value(title),
        avatarUrl: avatarUrl == null ? const Value.absent() : Value(avatarUrl),
      );

      if (serverRoomId > 0) {
        return upsertByServerRoomId(meta);
      }

      if (peerUserId != null) {
        final existing = await findByPeerUserId(peerUserId);
        if (existing != null) {
          await (update(rooms)
                ..where((r) => r.localId.equals(existing.localId)))
              .write(RoomsCompanion(
            title: title == null ? const Value.absent() : Value(title),
            avatarUrl:
                avatarUrl == null ? const Value.absent() : Value(avatarUrl),
          ));
          return existing.localId;
        }
      }
      return into(rooms).insert(meta);
    });
  }

  Future<int> insertRoom(RoomsCompanion entry) => into(rooms).insert(entry);

  Future<bool> updateRoom(int localId, RoomsCompanion entry) async {
    final count = await (update(rooms)
          ..where((r) => r.localId.equals(localId)))
        .write(entry);
    return count > 0;
  }

  Future<void> applyIncomingMessageMeta({
    required int roomLocalId,
    required int lastMessageLocalId,
    required int serverSeq,
    required int serverCreatedAt,
    bool incrementUnread = false,
    int unreadDelta = 0,
    String? senderName,
  }) async {
    await transaction(() async {
      final room = await findByLocalId(roomLocalId);
      if (room == null) return;
      final advanced = serverSeq > room.lastServerSeq;
      final newLastSeq = advanced ? serverSeq : room.lastServerSeq;
      final setLast = advanced || room.lastMessageLocalId == null;
      final preview = setLast ? await _lastPreviewFor(lastMessageLocalId) : null;
      await (update(rooms)..where((r) => r.localId.equals(roomLocalId))).write(
        RoomsCompanion(
          lastMessageLocalId:
              setLast ? Value(lastMessageLocalId) : const Value.absent(),
          lastServerSeq: Value(newLastSeq),
          updatedAt: setLast ? Value(serverCreatedAt) : const Value.absent(),
          unreadCount: (incrementUnread && advanced)
              ? Value(room.unreadCount + 1)
              : (unreadDelta > 0)
                  ? Value(room.unreadCount + unreadDelta)
                  : const Value.absent(),
          lastPreviewText: preview?.text ?? const Value.absent(),
          lastPreviewType: preview?.type ?? const Value.absent(),
          lastPreviewSenderId: preview?.senderId ?? const Value.absent(),
          lastPreviewSenderName: setLast && senderName != null && senderName.isNotEmpty
              ? Value(senderName)
              : const Value.absent(),
          lastPreviewServerMessageId:
              preview?.serverMessageId ?? const Value.absent(),
          lastPreviewStatus: preview?.status ?? const Value.absent(),
          lastPreviewState: preview?.state ?? const Value.absent(),
          lastPreviewDeleteState: preview?.deleteState ?? const Value.absent(),
        ),
      );
    });
  }

  Future<void> applyOutgoingMessageMeta({
    required int roomLocalId,
    required int lastMessageLocalId,
    required int createdAtClient,
  }) async {
    await transaction(() async {
      final preview = await _lastPreviewFor(lastMessageLocalId);
      await (update(rooms)..where((r) => r.localId.equals(roomLocalId))).write(
        RoomsCompanion(
          lastMessageLocalId: Value(lastMessageLocalId),
          updatedAt: Value(createdAtClient),
          lastPreviewText: preview.text,
          lastPreviewType: preview.type,
          lastPreviewSenderId: preview.senderId,
          lastPreviewSenderName: const Value(null),
          lastPreviewServerMessageId: preview.serverMessageId,
          lastPreviewStatus: preview.status,
          lastPreviewState: preview.state,
          lastPreviewDeleteState: preview.deleteState,
        ),
      );
    });
  }

  Future<void> repointLastMessageAfterRemoval(
    int roomLocalId,
    int removedMessageLocalId,
  ) async {
    await transaction(() async {
      final room = await findByLocalId(roomLocalId);
      if (room == null || room.lastMessageLocalId != removedMessageLocalId) {
        return;
      }
      final newest = await (select(messages)
            ..where((m) => m.roomId.equals(roomLocalId))
            ..orderBy([
              (m) => OrderingTerm(
                  expression: m.createdAtClient, mode: OrderingMode.desc),
              (m) => OrderingTerm(
                  expression: m.localId, mode: OrderingMode.desc),
            ])
            ..limit(1))
          .getSingleOrNull();
      await (update(rooms)..where((r) => r.localId.equals(roomLocalId))).write(
        RoomsCompanion(lastMessageLocalId: Value(newest?.localId)),
      );
      if (newest != null) {
        await refreshLastMessagePreview(roomLocalId);
      } else {
        await (update(rooms)..where((r) => r.localId.equals(roomLocalId)))
            .write(const RoomsCompanion(
          lastPreviewText: Value(null),
          lastPreviewType: Value(null),
          lastPreviewSenderId: Value(null),
          lastPreviewServerMessageId: Value(null),
          lastPreviewStatus: Value(null),
          lastPreviewState: Value(null),
          lastPreviewDeleteState: Value(null),
        ));
      }
    });
  }

  Future<void> setEditsSyncedAt(int roomLocalId, int seconds) {
    return (update(rooms)..where((r) => r.localId.equals(roomLocalId))).write(RoomsCompanion(editsSyncedAt: Value(seconds)));
  }

  Future<void> refreshLastMessagePreview(int roomLocalId) async {
    await transaction(() async {
      final room = await findByLocalId(roomLocalId);
      if (room == null || room.lastMessageLocalId == null) return;
      final preview = await _lastPreviewFor(room.lastMessageLocalId!);
      await (update(rooms)..where((r) => r.localId.equals(roomLocalId))).write(
        RoomsCompanion(
          lastPreviewText: preview.text,
          lastPreviewType: preview.type,
          lastPreviewSenderId: preview.senderId,
          lastPreviewSenderName: const Value(null),
          lastPreviewServerMessageId: preview.serverMessageId,
          lastPreviewStatus: preview.status,
          lastPreviewState: preview.state,
          lastPreviewDeleteState: preview.deleteState,
        ),
      );
    });
  }

  Future<_PreviewCompanion> _lastPreviewFor(int messageLocalId) async {
    final m = await (select(messages)
          ..where((x) => x.localId.equals(messageLocalId)))
        .getSingleOrNull();
    if (m == null) return const _PreviewCompanion.absent();
    return _PreviewCompanion(
      text: Value(m.kind == MessageKind.system && (m.systemEvent ?? '').isNotEmpty
          ? ChatSystemPreview.mark(m.systemEvent!)
          : m.body),
      type: Value(m.type.index),
      senderId: Value(m.senderId),
      serverMessageId: Value(m.serverMessageId),
      status: Value(m.serverStatus),
      state: Value(m.state.index),
      deleteState: Value(m.deleteState.index),
    );
  }

  Future<void> markRead(int roomLocalId, int upToSeq) async {
    await transaction(() async {
      final room = await findByLocalId(roomLocalId);
      if (room == null) return;
      if (upToSeq <= room.myLastReadSeq) return;
      final caughtUp = upToSeq >= room.lastServerSeq;
      await (update(rooms)..where((r) => r.localId.equals(roomLocalId))).write(
        RoomsCompanion(
          myLastReadSeq: Value(upToSeq),
          unreadCount: caughtUp ? const Value(0) : const Value.absent(),
        ),
      );
    });
  }

  Future<void> clearUnread(int roomLocalId) async {
    await transaction(() async {
      final room = await findByLocalId(roomLocalId);
      if (room == null) return;
      await (update(rooms)..where((r) => r.localId.equals(roomLocalId))).write(
        RoomsCompanion(
          myLastReadSeq: Value(room.lastServerSeq),
          unreadCount: const Value(0),
        ),
      );
    });
  }

  Future<void> setPinned(int roomLocalId, int? pinnedAt) {
    return (update(rooms)..where((r) => r.localId.equals(roomLocalId)))
        .write(RoomsCompanion(pinnedAt: Value(pinnedAt)));
  }

  /// Everything said in the room up to [throughSeq] (or all of it) goes from this phone because the person cleared the chat,
  /// here or on another phone; the row stays. Cleared here, nothing in it is unread; the server's own count rules a sync.
  /// Messages still waiting to be sent stay.
  Future<void> clearHistory(int roomLocalId, {int? throughSeq}) async {
    await transaction(() async {
      final room = await findByLocalId(roomLocalId);
      if (room == null) return;
      final through = throughSeq ?? room.lastServerSeq;
      await (delete(messages)
            ..where((m) => m.roomId.equals(roomLocalId) & m.serverSeq.isNotNull() & m.serverSeq.isSmallerOrEqualValue(through)))
          .go();
      final lastId = room.lastMessageLocalId;
      if (lastId != null) await repointLastMessageAfterRemoval(roomLocalId, lastId);
      if (throughSeq == null) {
        await (update(rooms)..where((r) => r.localId.equals(roomLocalId)))
            .write(RoomsCompanion(myLastReadSeq: Value(room.lastServerSeq), unreadCount: const Value(0)));
      }
    });
  }

  Future<void> setDraft(int roomLocalId, String? draft) {
    return (update(rooms)..where((r) => r.localId.equals(roomLocalId)))
        .write(RoomsCompanion(draftText: Value(draft)));
  }

  Future<int> deleteRoom(int localId) {
    return (delete(rooms)..where((r) => r.localId.equals(localId))).go();
  }

  /// Rooms the server no longer lists for this person (a room merged into another, left, or removed): they go, with their
  /// messages (cascade), unless the conversation is open now, or something typed here has not reached the server yet
  /// (waiting in the outbox, or a message of the room the server never numbered).
  Future<int> deleteRoomsServerNoLongerLists(
    Set<int> listedServerRoomIds, {
    int? openPeerUserId,
    int? openServerRoomId,
  }) async {
    final stale = await (select(rooms)
          ..where((r) => r.serverRoomId.isBiggerThanValue(0) & r.serverRoomId.isNotIn(listedServerRoomIds)))
        .get();
    var removed = 0;
    for (final room in stale) {
      if (openServerRoomId != null && room.serverRoomId == openServerRoomId) continue;
      if (openPeerUserId != null && room.peerUserId == openPeerUserId) continue;
      final waiting = await (select(attachedDatabase.outbox)..where((o) => o.roomId.equals(room.localId))).get();
      if (waiting.isNotEmpty) continue;
      final typedHere = await (select(attachedDatabase.messages)
            ..where((m) => m.roomId.equals(room.localId) & m.serverSeq.isNull())
            ..limit(1))
          .get();
      if (typedHere.isNotEmpty) continue;
      removed += await deleteRoom(room.localId);
    }
    return removed;
  }

  Future<int> deleteRoomByServerRoomId(int serverRoomId) {
    return (delete(rooms)..where((r) => r.serverRoomId.equals(serverRoomId)))
        .go();
  }

  Future<int> deleteRoomByPeer(int peerUserId) {
    return (delete(rooms)..where((r) => r.peerUserId.equals(peerUserId))).go();
  }

  Future<int> deleteOrphanDmRooms() async {
    return transaction(() async {
      final all =
          await (select(rooms)..where((r) => r.peerUserId.isNotNull())).get();
      final realRoomForPeer = <int, int>{};
      final realServerIdForPeer = <int, int>{};
      for (final r in all) {
        if ((r.serverRoomId ?? 0) > 0 && r.peerUserId != null) {
          final bestSid = realServerIdForPeer[r.peerUserId!];
          if (bestSid == null || r.serverRoomId! > bestSid) {
            realServerIdForPeer[r.peerUserId!] = r.serverRoomId!;
            realRoomForPeer[r.peerUserId!] = r.localId;
          }
        }
      }
      var removed = 0;
      for (final r in all) {
        if ((r.serverRoomId ?? 0) <= 0 &&
            r.peerUserId != null &&
            realRoomForPeer.containsKey(r.peerUserId)) {
          await _migrateMessages(
            fromRoomLocalId: r.localId,
            toRoomLocalId: realRoomForPeer[r.peerUserId]!,
          );
          removed +=
              await (delete(rooms)..where((x) => x.localId.equals(r.localId)))
                  .go();
        }
      }
      return removed;
    });
  }
}

class _PreviewCompanion {
  const _PreviewCompanion({
    required this.text,
    required this.type,
    required this.senderId,
    required this.serverMessageId,
    required this.status,
    required this.state,
    required this.deleteState,
  });

  const _PreviewCompanion.absent()
      : text = const Value.absent(),
        type = const Value.absent(),
        senderId = const Value.absent(),
        serverMessageId = const Value.absent(),
        status = const Value.absent(),
        state = const Value.absent(),
        deleteState = const Value.absent();

  final Value<String?> text;
  final Value<int?> type;
  final Value<int?> senderId;
  final Value<int?> serverMessageId;
  final Value<String?> status;
  final Value<int?> state;
  final Value<int?> deleteState;
}

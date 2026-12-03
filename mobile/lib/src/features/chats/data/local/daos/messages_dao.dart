import 'package:drift/drift.dart';

import 'package:general/src/features/chats/common/link_preview.dart';
import '../app_database.dart';
import '../tables/chat_tables.dart';

part 'messages_dao.g.dart';

/// What an edit changes on a row, kept to put it back when the server refuses.
class EditedWords {
  const EditedWords({required this.body, required this.editedAt, required this.linkPreviewJson});

  final String? body;
  final int? editedAt;
  final String? linkPreviewJson;
}

@DriftAccessor(tables: [Messages])
class MessagesDao extends DatabaseAccessor<AppDatabase> with _$MessagesDaoMixin {
  MessagesDao(super.db);

  Stream<List<Message>> watchRoomMessages(int roomId, {int limit = 50}) {
    return (select(messages)
          ..where((m) => m.roomId.equals(roomId))
          ..orderBy([
            (m) => OrderingTerm(
                  expression: m.serverSeq,
                  mode: OrderingMode.desc,
                  nulls: NullsOrder.first,
                ),
            (m) => OrderingTerm(
                  expression: m.createdAtClient,
                  mode: OrderingMode.desc,
                ),
          ])
          ..limit(limit))
        .watch();
  }

  Future<List<Message>> getOlderPage({
    required int roomId,
    required int beforeServerSeq,
    int limit = 50,
  }) {
    return (select(messages)
          ..where((m) =>
              m.roomId.equals(roomId) &
              m.serverSeq.isNotNull() &
              m.serverSeq.isSmallerThanValue(beforeServerSeq))
          ..orderBy([
            (m) => OrderingTerm(
                  expression: m.serverSeq,
                  mode: OrderingMode.desc,
                ),
          ])
          ..limit(limit))
        .get();
  }

  Future<Message?> findByClientKey(String clientKey) {
    return (select(messages)..where((m) => m.clientKey.equals(clientKey)))
        .getSingleOrNull();
  }

  Future<Message?> findByLocalId(int localId) {
    return (select(messages)..where((m) => m.localId.equals(localId)))
        .getSingleOrNull();
  }

  Future<Message?> findByServerMessageId(int serverMessageId) {
    return (select(messages)
          ..where((m) => m.serverMessageId.equals(serverMessageId)))
        .getSingleOrNull();
  }

  Future<int> insertPending(MessagesCompanion entry) {
    return into(messages)
        .insert(entry, mode: InsertMode.insertOrIgnore);
  }

  /// A page older than an edit this phone already holds must not bring the old words back or clear the mark.
  Future<MessagesCompanion> _keepNewerEdit(MessagesCompanion entry) async {
    final existing = entry.clientKey.present
        ? await findByClientKey(entry.clientKey.value) ??
            (entry.serverMessageId.present && entry.serverMessageId.value != null
                ? await findByServerMessageId(entry.serverMessageId.value!)
                : null)
        : (entry.serverMessageId.present && entry.serverMessageId.value != null
            ? await findByServerMessageId(entry.serverMessageId.value!)
            : null);
    final held = existing?.editedAt;
    if (held == null) return entry;
    final incoming = entry.editedAt.present ? entry.editedAt.value : null;
    if (incoming != null && incoming >= held) return entry;
    return entry.copyWith(body: const Value.absent(), editedAt: const Value.absent());
  }

  Future<int> upsertFromServer(MessagesCompanion incoming) async {
    return transaction(() async {
      final entry = await _keepNewerEdit(incoming);
      if (entry.clientKey.present) {
        final byUuid = await findByClientKey(entry.clientKey.value);
        if (byUuid != null) {
          if (entry.serverMessageId.present &&
              entry.serverMessageId.value != null) {
            final bySid =
                await findByServerMessageId(entry.serverMessageId.value!);
            if (bySid != null && bySid.localId != byUuid.localId) {
              await (delete(messages)
                    ..where((m) => m.localId.equals(bySid.localId)))
                  .go();
            }
          }
          await (update(messages)
                ..where((m) => m.localId.equals(byUuid.localId)))
              .write(entry);
          return byUuid.localId;
        }
      }
      if (entry.serverMessageId.present && entry.serverMessageId.value != null) {
        final bySid =
            await findByServerMessageId(entry.serverMessageId.value!);
        if (bySid != null) {
          await (update(messages)
                ..where((m) => m.localId.equals(bySid.localId)))
              .write(entry);
          return bySid.localId;
        }
      }
      return into(messages).insert(entry);
    });
  }

  Future<void> markSent({
    required String clientKey,
    required int serverMessageId,
    required int serverSeq,
    int? serverCreatedAt,
    bool linkPreviewAnswered = false,
    String? linkPreview,
  }) {
    return (update(messages)..where((m) => m.clientKey.equals(clientKey)))
        .write(MessagesCompanion(
      serverMessageId: Value(serverMessageId),
      serverSeq: Value(serverSeq),
      serverCreatedAt: Value(serverCreatedAt),
      state: const Value(MessageState.sent),
      serverStatus: const Value('sent'),
      linkPreviewJson: linkPreviewAnswered ? Value(linkPreview) : const Value.absent(),
    ));
  }

  Future<void> updateState(String clientKey, MessageState state) {
    return (update(messages)..where((m) => m.clientKey.equals(clientKey)))
        .write(MessagesCompanion(state: Value(state)));
  }

  Future<void> requeueForRetry(String clientKey, int createdAtClient) {
    return (update(messages)..where((m) => m.clientKey.equals(clientKey)))
        .write(MessagesCompanion(
      state: const Value(MessageState.pending),
      createdAtClient: Value(createdAtClient),
    ));
  }

  Future<void> markFailed(String clientKey) =>
      updateState(clientKey, MessageState.failed);

  Future<void> setDeleteState(
    String clientKey,
    MessageDeleteState deleteState,
  ) {
    return (update(messages)..where((m) => m.clientKey.equals(clientKey)))
        .write(MessagesCompanion(deleteState: Value(deleteState)));
  }

  Future<int?> maxServerSeq(int roomId) async {
    final maxExp = messages.serverSeq.max();
    final query = selectOnly(messages)
      ..addColumns([maxExp])
      ..where(messages.roomId.equals(roomId));
    final row = await query.getSingleOrNull();
    return row?.read(maxExp);
  }

  Future<int?> minServerSeq(int roomId) async {
    final minExp = messages.serverSeq.min();
    final query = selectOnly(messages)
      ..addColumns([minExp])
      ..where(messages.roomId.equals(roomId));
    final row = await query.getSingleOrNull();
    return row?.read(minExp);
  }

  Future<int> deleteByClientKey(String clientKey) {
    return (delete(messages)..where((m) => m.clientKey.equals(clientKey))).go();
  }

  Future<int> purgePhantomMessages() {
    return customUpdate(
      "DELETE FROM messages WHERE kind = 0 AND type = 0 "
      "AND (body IS NULL OR body = '') AND attachment_json IS NULL "
      "AND client_key LIKE 'srv:%'",
      updates: {messages},
      updateKind: UpdateKind.delete,
    );
  }


  /// A post whose text was changed: the new words and the time, wherever the row is (the server's answer is the truth).
  /// [linkPreviewJson] is absent when the server's answer carried no `link_preview` key (an old server): the card stays as it is.
  /// A present null means the new words have no link, so the card goes.
  Future<int> applyEditByServerId(int serverMessageId, String? body, int? editedAt, {Value<String?> linkPreviewJson = const Value.absent()}) {
    return (update(messages)
          ..where((m) =>
              m.serverMessageId.equals(serverMessageId) &
              m.deleteState.equalsValue(MessageDeleteState.deletedForAll).not() &
              (m.editedAt.isNull() | (editedAt == null ? const Constant(true) : m.editedAt.isSmallerOrEqualValue(editedAt)))))
        .write(
      MessagesCompanion(body: Value(body), editedAt: Value(editedAt), linkPreviewJson: linkPreviewJson),
    );
  }

  /// The card an edit answer carries: the key missing keeps the stored card, the key present (even null) replaces it.
  static Value<String?> linkPreviewOfEdit(Map<dynamic, dynamic> payload) =>
      payload.containsKey('link_preview') ? Value(LinkPreview.encode(payload['link_preview'])) : const Value.absent();

  /// The edit shows before the server has answered: the new words and the time of this phone, and the card only when [keepCard] (an old card never
  /// stays under other words). Returns what the row held, to put back; null when there is no such row or it was removed for everybody.
  Future<EditedWords?> applyEditNow(int serverMessageId, String body, int editedAt, {required bool keepCard}) async {
    final row = await findByServerMessageId(serverMessageId);
    if (row == null || row.deleteState == MessageDeleteState.deletedForAll) return null;
    await (update(messages)..where((m) => m.serverMessageId.equals(serverMessageId))).write(
      MessagesCompanion(body: Value(body), editedAt: Value(editedAt), linkPreviewJson: keepCard ? const Value.absent() : const Value(null)),
    );
    return EditedWords(body: row.body, editedAt: row.editedAt, linkPreviewJson: row.linkPreviewJson);
  }

  /// The server took the edit: its words, time and card replace the guess of this phone, unless another edit (the other phone of the writer) has already
  /// replaced the words that [shownBody] stands for. Not [applyEditByServerId]: the time of this phone may be ahead of the server's.
  Future<int> confirmEdit(int serverMessageId, String shownBody, String? body, int? editedAt, {Value<String?> linkPreviewJson = const Value.absent()}) {
    return (update(messages)..where((m) => m.serverMessageId.equals(serverMessageId) & m.body.equals(shownBody))).write(
      MessagesCompanion(body: Value(body), editedAt: Value(editedAt), linkPreviewJson: linkPreviewJson),
    );
  }

  /// The server refused the edit: the words, the time and the card come back as they were, unless another edit has already replaced [shownBody].
  Future<int> revertEdit(int serverMessageId, String shownBody, EditedWords before) {
    return (update(messages)..where((m) => m.serverMessageId.equals(serverMessageId) & m.body.equals(shownBody))).write(
      MessagesCompanion(body: Value(before.body), editedAt: Value(before.editedAt), linkPreviewJson: Value(before.linkPreviewJson)),
    );
  }

  Future<void> setLinkPreviewByServerId(int serverMessageId, String linkPreviewJson) {
    return (update(messages)
          ..where((m) => m.serverMessageId.equals(serverMessageId)))
        .write(MessagesCompanion(linkPreviewJson: Value(linkPreviewJson)));
  }

  Future<void> setReactsByServerId(int serverMessageId, String? reactsJson) {
    return (update(messages)
          ..where((m) => m.serverMessageId.equals(serverMessageId)))
        .write(MessagesCompanion(reactsJson: Value(reactsJson)));
  }

  Future<void> markMineSeenUpToSeq({
    required int roomId,
    required int upToSeq,
    required int myUserId,
    int? fromSeq,
  }) {
    return (update(messages)
          ..where((m) =>
              m.roomId.equals(roomId) &
              m.senderId.equals(myUserId) &
              m.serverSeq.isNotNull() &
              (fromSeq == null || fromSeq <= 0
                  ? const Constant(true)
                  : m.serverSeq.isBiggerOrEqualValue(fromSeq)) &
              m.serverSeq.isSmallerOrEqualValue(upToSeq)))
        .write(const MessagesCompanion(
      state: Value(MessageState.read),
      serverStatus: Value('seen'),
    ));
  }

  Future<void> setDeleteStateByServerIds(
    List<int> serverMessageIds,
    MessageDeleteState deleteState,
  ) {
    if (serverMessageIds.isEmpty) return Future.value();
    return (update(messages)
          ..where((m) => m.serverMessageId.isIn(serverMessageIds)))
        .write(MessagesCompanion(deleteState: Value(deleteState)));
  }
}

import 'package:drift/drift.dart';
import 'package:general/src/features/chats/common/message_content_type.dart';

export 'package:general/src/features/chats/common/message_content_type.dart'
    show MessageContentType, MessageContentTypeConverter;

enum RoomType { dm, group, channel }

enum MessageKind { user, system }


enum MessageState { pending, sent, delivered, read, failed }

enum MessageDeleteState { none, deletedForMe, deletedForAll }

enum OutboxOpType { sendMsg, edit, delete, react, markRead, groupOp }

enum MediaUploadState { queued, uploading, done, failed }

class Rooms extends Table {
  @override
  String get tableName => 'rooms';

  IntColumn get localId => integer().autoIncrement()();

  IntColumn get serverRoomId => integer().nullable().unique()();

  IntColumn get type => intEnum<RoomType>()();

  TextColumn get title => text().nullable()();
  TextColumn get avatarUrl => text().nullable()();

  IntColumn get peerUserId => integer().nullable()();

  IntColumn get groupId => integer().nullable()();

  IntColumn get memberCount => integer().withDefault(const Constant(0))();

  /// A channel that keeps its followers count from its followers says so in the sync; a count of 0 is not that.
  BoolColumn get hideMembersCount => boolean().withDefault(const Constant(false))();

  IntColumn get lastMessageLocalId => integer().nullable()();


  TextColumn get lastPreviewText => text().nullable()();

  IntColumn get lastPreviewType => integer().nullable()();

  IntColumn get lastPreviewSenderId => integer().nullable()();

  TextColumn get lastPreviewSenderName => text().nullable()();

  IntColumn get lastPreviewServerMessageId => integer().nullable()();

  TextColumn get lastPreviewStatus => text().nullable()();

  IntColumn get lastPreviewState => integer().nullable()();

  IntColumn get lastPreviewDeleteState => integer().nullable()();

  IntColumn get lastServerSeq => integer().withDefault(const Constant(0))();

  IntColumn get myLastReadSeq => integer().withDefault(const Constant(0))();

  IntColumn get unreadCount => integer().withDefault(const Constant(0))();

  IntColumn get mutedUntil => integer().nullable()();

  TextColumn get draftText => text().nullable()();

  IntColumn get pinnedAt => integer().nullable()();

  TextColumn get myRole => text().nullable()();

  IntColumn get updatedAt => integer().nullable()();

  /// Seconds (the server's clock) up to which this room's edited messages were pulled; the next sync asks for the edits from here on.
  IntColumn get editsSyncedAt => integer().nullable()();
}

class Messages extends Table {
  @override
  String get tableName => 'messages';

  IntColumn get localId => integer().autoIncrement()();

  TextColumn get clientKey => text().unique()();

  IntColumn get serverMessageId => integer().nullable().unique()();

  IntColumn get roomId =>
      integer().references(Rooms, #localId, onDelete: KeyAction.cascade)();

  IntColumn get serverSeq => integer().nullable()();

  IntColumn get senderId => integer().nullable()();

  IntColumn get kind => intEnum<MessageKind>()();

  TextColumn get systemEvent => text().nullable()();

  TextColumn get systemMetaJson => text().nullable()();

  IntColumn get type => integer().map(const MessageContentTypeConverter())();

  TextColumn get body => text().nullable()();

  TextColumn get replyToClientKey => text().nullable()();

  IntColumn get createdAtClient => integer()();

  IntColumn get serverCreatedAt => integer().nullable()();

  IntColumn get state => intEnum<MessageState>()();

  IntColumn get deleteState => intEnum<MessageDeleteState>()
      .withDefault(Constant(MessageDeleteState.none.index))();


  TextColumn get serverStatus => text().nullable()();

  TextColumn get reactsJson => text().nullable()();

  TextColumn get attachmentJson => text().nullable()();

  TextColumn get replyPreviewJson => text().nullable()();

  BoolColumn get forwarded => boolean().withDefault(const Constant(false))();

  /// When the text was last changed (epoch ms), null for a message never edited.
  IntColumn get editedAt => integer().nullable()();

  /// The card of the link in the text (title, picture, domain) as the server wrote it; null for none.
  TextColumn get linkPreviewJson => text().nullable()();

  @override
  List<Set<Column>> get uniqueKeys => [
        {clientKey},
      ];
}

class Outbox extends Table {
  @override
  String get tableName => 'outbox';

  IntColumn get localId => integer().autoIncrement()();

  IntColumn get opType => intEnum<OutboxOpType>()();

  TextColumn get clientKey => text()();

  IntColumn get roomId => integer()();

  TextColumn get payloadJson => text()();

  TextColumn get mediaLocalRef => text().nullable()();

  IntColumn get attempts => integer().withDefault(const Constant(0))();

  IntColumn get nextRetryAt => integer().nullable()();

  TextColumn get lastError => text().nullable()();

  IntColumn get createdAt => integer()();
}

class MediaUploads extends Table {
  @override
  String get tableName => 'media_uploads';

  TextColumn get clientKey => text()();

  TextColumn get localPath => text()();
  TextColumn get remoteUrl => text().nullable()();

  TextColumn get thumbLocalPath => text().nullable()();
  TextColumn get thumbRemoteUrl => text().nullable()();

  IntColumn get uploadState => intEnum<MediaUploadState>()();

  IntColumn get bytesSent => integer().withDefault(const Constant(0))();

  @override
  Set<Column> get primaryKey => {clientKey};
}

class SyncState extends Table {
  @override
  String get tableName => 'sync_state';

  IntColumn get roomId => integer()();

  IntColumn get lastKnownSeq => integer().withDefault(const Constant(0))();


  @override
  Set<Column> get primaryKey => {roomId};
}

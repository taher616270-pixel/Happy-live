// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'app_database.dart';

// ignore_for_file: type=lint
class $RoomsTable extends Rooms with TableInfo<$RoomsTable, Room> {
  @override
  final GeneratedDatabase attachedDatabase;
  final String? _alias;
  $RoomsTable(this.attachedDatabase, [this._alias]);
  static const VerificationMeta _localIdMeta =
      const VerificationMeta('localId');
  @override
  late final GeneratedColumn<int> localId = GeneratedColumn<int>(
      'local_id', aliasedName, false,
      hasAutoIncrement: true,
      type: DriftSqlType.int,
      requiredDuringInsert: false,
      defaultConstraints:
          GeneratedColumn.constraintIsAlways('PRIMARY KEY AUTOINCREMENT'));
  static const VerificationMeta _serverRoomIdMeta =
      const VerificationMeta('serverRoomId');
  @override
  late final GeneratedColumn<int> serverRoomId = GeneratedColumn<int>(
      'server_room_id', aliasedName, true,
      type: DriftSqlType.int,
      requiredDuringInsert: false,
      defaultConstraints: GeneratedColumn.constraintIsAlways('UNIQUE'));
  static const VerificationMeta _typeMeta = const VerificationMeta('type');
  @override
  late final GeneratedColumnWithTypeConverter<RoomType, int> type =
      GeneratedColumn<int>('type', aliasedName, false,
              type: DriftSqlType.int, requiredDuringInsert: true)
          .withConverter<RoomType>($RoomsTable.$convertertype);
  static const VerificationMeta _titleMeta = const VerificationMeta('title');
  @override
  late final GeneratedColumn<String> title = GeneratedColumn<String>(
      'title', aliasedName, true,
      type: DriftSqlType.string, requiredDuringInsert: false);
  static const VerificationMeta _avatarUrlMeta =
      const VerificationMeta('avatarUrl');
  @override
  late final GeneratedColumn<String> avatarUrl = GeneratedColumn<String>(
      'avatar_url', aliasedName, true,
      type: DriftSqlType.string, requiredDuringInsert: false);
  static const VerificationMeta _peerUserIdMeta =
      const VerificationMeta('peerUserId');
  @override
  late final GeneratedColumn<int> peerUserId = GeneratedColumn<int>(
      'peer_user_id', aliasedName, true,
      type: DriftSqlType.int, requiredDuringInsert: false);
  static const VerificationMeta _groupIdMeta =
      const VerificationMeta('groupId');
  @override
  late final GeneratedColumn<int> groupId = GeneratedColumn<int>(
      'group_id', aliasedName, true,
      type: DriftSqlType.int, requiredDuringInsert: false);
  static const VerificationMeta _memberCountMeta =
      const VerificationMeta('memberCount');
  @override
  late final GeneratedColumn<int> memberCount = GeneratedColumn<int>(
      'member_count', aliasedName, false,
      type: DriftSqlType.int,
      requiredDuringInsert: false,
      defaultValue: const Constant(0));
  static const VerificationMeta _hideMembersCountMeta =
      const VerificationMeta('hideMembersCount');
  @override
  late final GeneratedColumn<bool> hideMembersCount = GeneratedColumn<bool>(
      'hide_members_count', aliasedName, false,
      type: DriftSqlType.bool,
      requiredDuringInsert: false,
      defaultConstraints: GeneratedColumn.constraintIsAlways(
          'CHECK ("hide_members_count" IN (0, 1))'),
      defaultValue: const Constant(false));
  static const VerificationMeta _lastMessageLocalIdMeta =
      const VerificationMeta('lastMessageLocalId');
  @override
  late final GeneratedColumn<int> lastMessageLocalId = GeneratedColumn<int>(
      'last_message_local_id', aliasedName, true,
      type: DriftSqlType.int, requiredDuringInsert: false);
  static const VerificationMeta _lastPreviewTextMeta =
      const VerificationMeta('lastPreviewText');
  @override
  late final GeneratedColumn<String> lastPreviewText = GeneratedColumn<String>(
      'last_preview_text', aliasedName, true,
      type: DriftSqlType.string, requiredDuringInsert: false);
  static const VerificationMeta _lastPreviewTypeMeta =
      const VerificationMeta('lastPreviewType');
  @override
  late final GeneratedColumn<int> lastPreviewType = GeneratedColumn<int>(
      'last_preview_type', aliasedName, true,
      type: DriftSqlType.int, requiredDuringInsert: false);
  static const VerificationMeta _lastPreviewSenderIdMeta =
      const VerificationMeta('lastPreviewSenderId');
  @override
  late final GeneratedColumn<int> lastPreviewSenderId = GeneratedColumn<int>(
      'last_preview_sender_id', aliasedName, true,
      type: DriftSqlType.int, requiredDuringInsert: false);
  static const VerificationMeta _lastPreviewSenderNameMeta =
      const VerificationMeta('lastPreviewSenderName');
  @override
  late final GeneratedColumn<String> lastPreviewSenderName =
      GeneratedColumn<String>('last_preview_sender_name', aliasedName, true,
          type: DriftSqlType.string, requiredDuringInsert: false);
  static const VerificationMeta _lastPreviewServerMessageIdMeta =
      const VerificationMeta('lastPreviewServerMessageId');
  @override
  late final GeneratedColumn<int> lastPreviewServerMessageId =
      GeneratedColumn<int>('last_preview_server_message_id', aliasedName, true,
          type: DriftSqlType.int, requiredDuringInsert: false);
  static const VerificationMeta _lastPreviewStatusMeta =
      const VerificationMeta('lastPreviewStatus');
  @override
  late final GeneratedColumn<String> lastPreviewStatus =
      GeneratedColumn<String>('last_preview_status', aliasedName, true,
          type: DriftSqlType.string, requiredDuringInsert: false);
  static const VerificationMeta _lastPreviewStateMeta =
      const VerificationMeta('lastPreviewState');
  @override
  late final GeneratedColumn<int> lastPreviewState = GeneratedColumn<int>(
      'last_preview_state', aliasedName, true,
      type: DriftSqlType.int, requiredDuringInsert: false);
  static const VerificationMeta _lastPreviewDeleteStateMeta =
      const VerificationMeta('lastPreviewDeleteState');
  @override
  late final GeneratedColumn<int> lastPreviewDeleteState = GeneratedColumn<int>(
      'last_preview_delete_state', aliasedName, true,
      type: DriftSqlType.int, requiredDuringInsert: false);
  static const VerificationMeta _lastServerSeqMeta =
      const VerificationMeta('lastServerSeq');
  @override
  late final GeneratedColumn<int> lastServerSeq = GeneratedColumn<int>(
      'last_server_seq', aliasedName, false,
      type: DriftSqlType.int,
      requiredDuringInsert: false,
      defaultValue: const Constant(0));
  static const VerificationMeta _myLastReadSeqMeta =
      const VerificationMeta('myLastReadSeq');
  @override
  late final GeneratedColumn<int> myLastReadSeq = GeneratedColumn<int>(
      'my_last_read_seq', aliasedName, false,
      type: DriftSqlType.int,
      requiredDuringInsert: false,
      defaultValue: const Constant(0));
  static const VerificationMeta _unreadCountMeta =
      const VerificationMeta('unreadCount');
  @override
  late final GeneratedColumn<int> unreadCount = GeneratedColumn<int>(
      'unread_count', aliasedName, false,
      type: DriftSqlType.int,
      requiredDuringInsert: false,
      defaultValue: const Constant(0));
  static const VerificationMeta _mutedUntilMeta =
      const VerificationMeta('mutedUntil');
  @override
  late final GeneratedColumn<int> mutedUntil = GeneratedColumn<int>(
      'muted_until', aliasedName, true,
      type: DriftSqlType.int, requiredDuringInsert: false);
  static const VerificationMeta _draftTextMeta =
      const VerificationMeta('draftText');
  @override
  late final GeneratedColumn<String> draftText = GeneratedColumn<String>(
      'draft_text', aliasedName, true,
      type: DriftSqlType.string, requiredDuringInsert: false);
  static const VerificationMeta _pinnedAtMeta =
      const VerificationMeta('pinnedAt');
  @override
  late final GeneratedColumn<int> pinnedAt = GeneratedColumn<int>(
      'pinned_at', aliasedName, true,
      type: DriftSqlType.int, requiredDuringInsert: false);
  static const VerificationMeta _myRoleMeta = const VerificationMeta('myRole');
  @override
  late final GeneratedColumn<String> myRole = GeneratedColumn<String>(
      'my_role', aliasedName, true,
      type: DriftSqlType.string, requiredDuringInsert: false);
  static const VerificationMeta _updatedAtMeta =
      const VerificationMeta('updatedAt');
  @override
  late final GeneratedColumn<int> updatedAt = GeneratedColumn<int>(
      'updated_at', aliasedName, true,
      type: DriftSqlType.int, requiredDuringInsert: false);
  static const VerificationMeta _editsSyncedAtMeta =
      const VerificationMeta('editsSyncedAt');
  @override
  late final GeneratedColumn<int> editsSyncedAt = GeneratedColumn<int>(
      'edits_synced_at', aliasedName, true,
      type: DriftSqlType.int, requiredDuringInsert: false);
  @override
  List<GeneratedColumn> get $columns => [
        localId,
        serverRoomId,
        type,
        title,
        avatarUrl,
        peerUserId,
        groupId,
        memberCount,
        hideMembersCount,
        lastMessageLocalId,
        lastPreviewText,
        lastPreviewType,
        lastPreviewSenderId,
        lastPreviewSenderName,
        lastPreviewServerMessageId,
        lastPreviewStatus,
        lastPreviewState,
        lastPreviewDeleteState,
        lastServerSeq,
        myLastReadSeq,
        unreadCount,
        mutedUntil,
        draftText,
        pinnedAt,
        myRole,
        updatedAt,
        editsSyncedAt
      ];
  @override
  String get aliasedName => _alias ?? actualTableName;
  @override
  String get actualTableName => $name;
  static const String $name = 'rooms';
  @override
  VerificationContext validateIntegrity(Insertable<Room> instance,
      {bool isInserting = false}) {
    final context = VerificationContext();
    final data = instance.toColumns(true);
    if (data.containsKey('local_id')) {
      context.handle(_localIdMeta,
          localId.isAcceptableOrUnknown(data['local_id']!, _localIdMeta));
    }
    if (data.containsKey('server_room_id')) {
      context.handle(
          _serverRoomIdMeta,
          serverRoomId.isAcceptableOrUnknown(
              data['server_room_id']!, _serverRoomIdMeta));
    }
    context.handle(_typeMeta, const VerificationResult.success());
    if (data.containsKey('title')) {
      context.handle(
          _titleMeta, title.isAcceptableOrUnknown(data['title']!, _titleMeta));
    }
    if (data.containsKey('avatar_url')) {
      context.handle(_avatarUrlMeta,
          avatarUrl.isAcceptableOrUnknown(data['avatar_url']!, _avatarUrlMeta));
    }
    if (data.containsKey('peer_user_id')) {
      context.handle(
          _peerUserIdMeta,
          peerUserId.isAcceptableOrUnknown(
              data['peer_user_id']!, _peerUserIdMeta));
    }
    if (data.containsKey('group_id')) {
      context.handle(_groupIdMeta,
          groupId.isAcceptableOrUnknown(data['group_id']!, _groupIdMeta));
    }
    if (data.containsKey('member_count')) {
      context.handle(
          _memberCountMeta,
          memberCount.isAcceptableOrUnknown(
              data['member_count']!, _memberCountMeta));
    }
    if (data.containsKey('hide_members_count')) {
      context.handle(
          _hideMembersCountMeta,
          hideMembersCount.isAcceptableOrUnknown(
              data['hide_members_count']!, _hideMembersCountMeta));
    }
    if (data.containsKey('last_message_local_id')) {
      context.handle(
          _lastMessageLocalIdMeta,
          lastMessageLocalId.isAcceptableOrUnknown(
              data['last_message_local_id']!, _lastMessageLocalIdMeta));
    }
    if (data.containsKey('last_preview_text')) {
      context.handle(
          _lastPreviewTextMeta,
          lastPreviewText.isAcceptableOrUnknown(
              data['last_preview_text']!, _lastPreviewTextMeta));
    }
    if (data.containsKey('last_preview_type')) {
      context.handle(
          _lastPreviewTypeMeta,
          lastPreviewType.isAcceptableOrUnknown(
              data['last_preview_type']!, _lastPreviewTypeMeta));
    }
    if (data.containsKey('last_preview_sender_id')) {
      context.handle(
          _lastPreviewSenderIdMeta,
          lastPreviewSenderId.isAcceptableOrUnknown(
              data['last_preview_sender_id']!, _lastPreviewSenderIdMeta));
    }
    if (data.containsKey('last_preview_sender_name')) {
      context.handle(
          _lastPreviewSenderNameMeta,
          lastPreviewSenderName.isAcceptableOrUnknown(
              data['last_preview_sender_name']!, _lastPreviewSenderNameMeta));
    }
    if (data.containsKey('last_preview_server_message_id')) {
      context.handle(
          _lastPreviewServerMessageIdMeta,
          lastPreviewServerMessageId.isAcceptableOrUnknown(
              data['last_preview_server_message_id']!,
              _lastPreviewServerMessageIdMeta));
    }
    if (data.containsKey('last_preview_status')) {
      context.handle(
          _lastPreviewStatusMeta,
          lastPreviewStatus.isAcceptableOrUnknown(
              data['last_preview_status']!, _lastPreviewStatusMeta));
    }
    if (data.containsKey('last_preview_state')) {
      context.handle(
          _lastPreviewStateMeta,
          lastPreviewState.isAcceptableOrUnknown(
              data['last_preview_state']!, _lastPreviewStateMeta));
    }
    if (data.containsKey('last_preview_delete_state')) {
      context.handle(
          _lastPreviewDeleteStateMeta,
          lastPreviewDeleteState.isAcceptableOrUnknown(
              data['last_preview_delete_state']!, _lastPreviewDeleteStateMeta));
    }
    if (data.containsKey('last_server_seq')) {
      context.handle(
          _lastServerSeqMeta,
          lastServerSeq.isAcceptableOrUnknown(
              data['last_server_seq']!, _lastServerSeqMeta));
    }
    if (data.containsKey('my_last_read_seq')) {
      context.handle(
          _myLastReadSeqMeta,
          myLastReadSeq.isAcceptableOrUnknown(
              data['my_last_read_seq']!, _myLastReadSeqMeta));
    }
    if (data.containsKey('unread_count')) {
      context.handle(
          _unreadCountMeta,
          unreadCount.isAcceptableOrUnknown(
              data['unread_count']!, _unreadCountMeta));
    }
    if (data.containsKey('muted_until')) {
      context.handle(
          _mutedUntilMeta,
          mutedUntil.isAcceptableOrUnknown(
              data['muted_until']!, _mutedUntilMeta));
    }
    if (data.containsKey('draft_text')) {
      context.handle(_draftTextMeta,
          draftText.isAcceptableOrUnknown(data['draft_text']!, _draftTextMeta));
    }
    if (data.containsKey('pinned_at')) {
      context.handle(_pinnedAtMeta,
          pinnedAt.isAcceptableOrUnknown(data['pinned_at']!, _pinnedAtMeta));
    }
    if (data.containsKey('my_role')) {
      context.handle(_myRoleMeta,
          myRole.isAcceptableOrUnknown(data['my_role']!, _myRoleMeta));
    }
    if (data.containsKey('updated_at')) {
      context.handle(_updatedAtMeta,
          updatedAt.isAcceptableOrUnknown(data['updated_at']!, _updatedAtMeta));
    }
    if (data.containsKey('edits_synced_at')) {
      context.handle(
          _editsSyncedAtMeta,
          editsSyncedAt.isAcceptableOrUnknown(
              data['edits_synced_at']!, _editsSyncedAtMeta));
    }
    return context;
  }

  @override
  Set<GeneratedColumn> get $primaryKey => {localId};
  @override
  Room map(Map<String, dynamic> data, {String? tablePrefix}) {
    final effectivePrefix = tablePrefix != null ? '$tablePrefix.' : '';
    return Room(
      localId: attachedDatabase.typeMapping
          .read(DriftSqlType.int, data['${effectivePrefix}local_id'])!,
      serverRoomId: attachedDatabase.typeMapping
          .read(DriftSqlType.int, data['${effectivePrefix}server_room_id']),
      type: $RoomsTable.$convertertype.fromSql(attachedDatabase.typeMapping
          .read(DriftSqlType.int, data['${effectivePrefix}type'])!),
      title: attachedDatabase.typeMapping
          .read(DriftSqlType.string, data['${effectivePrefix}title']),
      avatarUrl: attachedDatabase.typeMapping
          .read(DriftSqlType.string, data['${effectivePrefix}avatar_url']),
      peerUserId: attachedDatabase.typeMapping
          .read(DriftSqlType.int, data['${effectivePrefix}peer_user_id']),
      groupId: attachedDatabase.typeMapping
          .read(DriftSqlType.int, data['${effectivePrefix}group_id']),
      memberCount: attachedDatabase.typeMapping
          .read(DriftSqlType.int, data['${effectivePrefix}member_count'])!,
      hideMembersCount: attachedDatabase.typeMapping.read(
          DriftSqlType.bool, data['${effectivePrefix}hide_members_count'])!,
      lastMessageLocalId: attachedDatabase.typeMapping.read(
          DriftSqlType.int, data['${effectivePrefix}last_message_local_id']),
      lastPreviewText: attachedDatabase.typeMapping.read(
          DriftSqlType.string, data['${effectivePrefix}last_preview_text']),
      lastPreviewType: attachedDatabase.typeMapping
          .read(DriftSqlType.int, data['${effectivePrefix}last_preview_type']),
      lastPreviewSenderId: attachedDatabase.typeMapping.read(
          DriftSqlType.int, data['${effectivePrefix}last_preview_sender_id']),
      lastPreviewSenderName: attachedDatabase.typeMapping.read(
          DriftSqlType.string,
          data['${effectivePrefix}last_preview_sender_name']),
      lastPreviewServerMessageId: attachedDatabase.typeMapping.read(
          DriftSqlType.int,
          data['${effectivePrefix}last_preview_server_message_id']),
      lastPreviewStatus: attachedDatabase.typeMapping.read(
          DriftSqlType.string, data['${effectivePrefix}last_preview_status']),
      lastPreviewState: attachedDatabase.typeMapping
          .read(DriftSqlType.int, data['${effectivePrefix}last_preview_state']),
      lastPreviewDeleteState: attachedDatabase.typeMapping.read(
          DriftSqlType.int,
          data['${effectivePrefix}last_preview_delete_state']),
      lastServerSeq: attachedDatabase.typeMapping
          .read(DriftSqlType.int, data['${effectivePrefix}last_server_seq'])!,
      myLastReadSeq: attachedDatabase.typeMapping
          .read(DriftSqlType.int, data['${effectivePrefix}my_last_read_seq'])!,
      unreadCount: attachedDatabase.typeMapping
          .read(DriftSqlType.int, data['${effectivePrefix}unread_count'])!,
      mutedUntil: attachedDatabase.typeMapping
          .read(DriftSqlType.int, data['${effectivePrefix}muted_until']),
      draftText: attachedDatabase.typeMapping
          .read(DriftSqlType.string, data['${effectivePrefix}draft_text']),
      pinnedAt: attachedDatabase.typeMapping
          .read(DriftSqlType.int, data['${effectivePrefix}pinned_at']),
      myRole: attachedDatabase.typeMapping
          .read(DriftSqlType.string, data['${effectivePrefix}my_role']),
      updatedAt: attachedDatabase.typeMapping
          .read(DriftSqlType.int, data['${effectivePrefix}updated_at']),
      editsSyncedAt: attachedDatabase.typeMapping
          .read(DriftSqlType.int, data['${effectivePrefix}edits_synced_at']),
    );
  }

  @override
  $RoomsTable createAlias(String alias) {
    return $RoomsTable(attachedDatabase, alias);
  }

  static JsonTypeConverter2<RoomType, int, int> $convertertype =
      const EnumIndexConverter<RoomType>(RoomType.values);
}

class Room extends DataClass implements Insertable<Room> {
  final int localId;
  final int? serverRoomId;
  final RoomType type;
  final String? title;
  final String? avatarUrl;
  final int? peerUserId;
  final int? groupId;
  final int memberCount;

  /// A channel that keeps its followers count from its followers says so in the sync; a count of 0 is not that.
  final bool hideMembersCount;
  final int? lastMessageLocalId;
  final String? lastPreviewText;
  final int? lastPreviewType;
  final int? lastPreviewSenderId;
  final String? lastPreviewSenderName;
  final int? lastPreviewServerMessageId;
  final String? lastPreviewStatus;
  final int? lastPreviewState;
  final int? lastPreviewDeleteState;
  final int lastServerSeq;
  final int myLastReadSeq;
  final int unreadCount;
  final int? mutedUntil;
  final String? draftText;
  final int? pinnedAt;
  final String? myRole;
  final int? updatedAt;

  /// Seconds (the server's clock) up to which this room's edited messages were pulled; the next sync asks for the edits from here on.
  final int? editsSyncedAt;
  const Room(
      {required this.localId,
      this.serverRoomId,
      required this.type,
      this.title,
      this.avatarUrl,
      this.peerUserId,
      this.groupId,
      required this.memberCount,
      required this.hideMembersCount,
      this.lastMessageLocalId,
      this.lastPreviewText,
      this.lastPreviewType,
      this.lastPreviewSenderId,
      this.lastPreviewSenderName,
      this.lastPreviewServerMessageId,
      this.lastPreviewStatus,
      this.lastPreviewState,
      this.lastPreviewDeleteState,
      required this.lastServerSeq,
      required this.myLastReadSeq,
      required this.unreadCount,
      this.mutedUntil,
      this.draftText,
      this.pinnedAt,
      this.myRole,
      this.updatedAt,
      this.editsSyncedAt});
  @override
  Map<String, Expression> toColumns(bool nullToAbsent) {
    final map = <String, Expression>{};
    map['local_id'] = Variable<int>(localId);
    if (!nullToAbsent || serverRoomId != null) {
      map['server_room_id'] = Variable<int>(serverRoomId);
    }
    {
      map['type'] = Variable<int>($RoomsTable.$convertertype.toSql(type));
    }
    if (!nullToAbsent || title != null) {
      map['title'] = Variable<String>(title);
    }
    if (!nullToAbsent || avatarUrl != null) {
      map['avatar_url'] = Variable<String>(avatarUrl);
    }
    if (!nullToAbsent || peerUserId != null) {
      map['peer_user_id'] = Variable<int>(peerUserId);
    }
    if (!nullToAbsent || groupId != null) {
      map['group_id'] = Variable<int>(groupId);
    }
    map['member_count'] = Variable<int>(memberCount);
    map['hide_members_count'] = Variable<bool>(hideMembersCount);
    if (!nullToAbsent || lastMessageLocalId != null) {
      map['last_message_local_id'] = Variable<int>(lastMessageLocalId);
    }
    if (!nullToAbsent || lastPreviewText != null) {
      map['last_preview_text'] = Variable<String>(lastPreviewText);
    }
    if (!nullToAbsent || lastPreviewType != null) {
      map['last_preview_type'] = Variable<int>(lastPreviewType);
    }
    if (!nullToAbsent || lastPreviewSenderId != null) {
      map['last_preview_sender_id'] = Variable<int>(lastPreviewSenderId);
    }
    if (!nullToAbsent || lastPreviewSenderName != null) {
      map['last_preview_sender_name'] = Variable<String>(lastPreviewSenderName);
    }
    if (!nullToAbsent || lastPreviewServerMessageId != null) {
      map['last_preview_server_message_id'] =
          Variable<int>(lastPreviewServerMessageId);
    }
    if (!nullToAbsent || lastPreviewStatus != null) {
      map['last_preview_status'] = Variable<String>(lastPreviewStatus);
    }
    if (!nullToAbsent || lastPreviewState != null) {
      map['last_preview_state'] = Variable<int>(lastPreviewState);
    }
    if (!nullToAbsent || lastPreviewDeleteState != null) {
      map['last_preview_delete_state'] = Variable<int>(lastPreviewDeleteState);
    }
    map['last_server_seq'] = Variable<int>(lastServerSeq);
    map['my_last_read_seq'] = Variable<int>(myLastReadSeq);
    map['unread_count'] = Variable<int>(unreadCount);
    if (!nullToAbsent || mutedUntil != null) {
      map['muted_until'] = Variable<int>(mutedUntil);
    }
    if (!nullToAbsent || draftText != null) {
      map['draft_text'] = Variable<String>(draftText);
    }
    if (!nullToAbsent || pinnedAt != null) {
      map['pinned_at'] = Variable<int>(pinnedAt);
    }
    if (!nullToAbsent || myRole != null) {
      map['my_role'] = Variable<String>(myRole);
    }
    if (!nullToAbsent || updatedAt != null) {
      map['updated_at'] = Variable<int>(updatedAt);
    }
    if (!nullToAbsent || editsSyncedAt != null) {
      map['edits_synced_at'] = Variable<int>(editsSyncedAt);
    }
    return map;
  }

  RoomsCompanion toCompanion(bool nullToAbsent) {
    return RoomsCompanion(
      localId: Value(localId),
      serverRoomId: serverRoomId == null && nullToAbsent
          ? const Value.absent()
          : Value(serverRoomId),
      type: Value(type),
      title:
          title == null && nullToAbsent ? const Value.absent() : Value(title),
      avatarUrl: avatarUrl == null && nullToAbsent
          ? const Value.absent()
          : Value(avatarUrl),
      peerUserId: peerUserId == null && nullToAbsent
          ? const Value.absent()
          : Value(peerUserId),
      groupId: groupId == null && nullToAbsent
          ? const Value.absent()
          : Value(groupId),
      memberCount: Value(memberCount),
      hideMembersCount: Value(hideMembersCount),
      lastMessageLocalId: lastMessageLocalId == null && nullToAbsent
          ? const Value.absent()
          : Value(lastMessageLocalId),
      lastPreviewText: lastPreviewText == null && nullToAbsent
          ? const Value.absent()
          : Value(lastPreviewText),
      lastPreviewType: lastPreviewType == null && nullToAbsent
          ? const Value.absent()
          : Value(lastPreviewType),
      lastPreviewSenderId: lastPreviewSenderId == null && nullToAbsent
          ? const Value.absent()
          : Value(lastPreviewSenderId),
      lastPreviewSenderName: lastPreviewSenderName == null && nullToAbsent
          ? const Value.absent()
          : Value(lastPreviewSenderName),
      lastPreviewServerMessageId:
          lastPreviewServerMessageId == null && nullToAbsent
              ? const Value.absent()
              : Value(lastPreviewServerMessageId),
      lastPreviewStatus: lastPreviewStatus == null && nullToAbsent
          ? const Value.absent()
          : Value(lastPreviewStatus),
      lastPreviewState: lastPreviewState == null && nullToAbsent
          ? const Value.absent()
          : Value(lastPreviewState),
      lastPreviewDeleteState: lastPreviewDeleteState == null && nullToAbsent
          ? const Value.absent()
          : Value(lastPreviewDeleteState),
      lastServerSeq: Value(lastServerSeq),
      myLastReadSeq: Value(myLastReadSeq),
      unreadCount: Value(unreadCount),
      mutedUntil: mutedUntil == null && nullToAbsent
          ? const Value.absent()
          : Value(mutedUntil),
      draftText: draftText == null && nullToAbsent
          ? const Value.absent()
          : Value(draftText),
      pinnedAt: pinnedAt == null && nullToAbsent
          ? const Value.absent()
          : Value(pinnedAt),
      myRole:
          myRole == null && nullToAbsent ? const Value.absent() : Value(myRole),
      updatedAt: updatedAt == null && nullToAbsent
          ? const Value.absent()
          : Value(updatedAt),
      editsSyncedAt: editsSyncedAt == null && nullToAbsent
          ? const Value.absent()
          : Value(editsSyncedAt),
    );
  }

  factory Room.fromJson(Map<String, dynamic> json,
      {ValueSerializer? serializer}) {
    serializer ??= driftRuntimeOptions.defaultSerializer;
    return Room(
      localId: serializer.fromJson<int>(json['localId']),
      serverRoomId: serializer.fromJson<int?>(json['serverRoomId']),
      type: $RoomsTable.$convertertype
          .fromJson(serializer.fromJson<int>(json['type'])),
      title: serializer.fromJson<String?>(json['title']),
      avatarUrl: serializer.fromJson<String?>(json['avatarUrl']),
      peerUserId: serializer.fromJson<int?>(json['peerUserId']),
      groupId: serializer.fromJson<int?>(json['groupId']),
      memberCount: serializer.fromJson<int>(json['memberCount']),
      hideMembersCount: serializer.fromJson<bool>(json['hideMembersCount']),
      lastMessageLocalId: serializer.fromJson<int?>(json['lastMessageLocalId']),
      lastPreviewText: serializer.fromJson<String?>(json['lastPreviewText']),
      lastPreviewType: serializer.fromJson<int?>(json['lastPreviewType']),
      lastPreviewSenderId:
          serializer.fromJson<int?>(json['lastPreviewSenderId']),
      lastPreviewSenderName:
          serializer.fromJson<String?>(json['lastPreviewSenderName']),
      lastPreviewServerMessageId:
          serializer.fromJson<int?>(json['lastPreviewServerMessageId']),
      lastPreviewStatus:
          serializer.fromJson<String?>(json['lastPreviewStatus']),
      lastPreviewState: serializer.fromJson<int?>(json['lastPreviewState']),
      lastPreviewDeleteState:
          serializer.fromJson<int?>(json['lastPreviewDeleteState']),
      lastServerSeq: serializer.fromJson<int>(json['lastServerSeq']),
      myLastReadSeq: serializer.fromJson<int>(json['myLastReadSeq']),
      unreadCount: serializer.fromJson<int>(json['unreadCount']),
      mutedUntil: serializer.fromJson<int?>(json['mutedUntil']),
      draftText: serializer.fromJson<String?>(json['draftText']),
      pinnedAt: serializer.fromJson<int?>(json['pinnedAt']),
      myRole: serializer.fromJson<String?>(json['myRole']),
      updatedAt: serializer.fromJson<int?>(json['updatedAt']),
      editsSyncedAt: serializer.fromJson<int?>(json['editsSyncedAt']),
    );
  }
  @override
  Map<String, dynamic> toJson({ValueSerializer? serializer}) {
    serializer ??= driftRuntimeOptions.defaultSerializer;
    return <String, dynamic>{
      'localId': serializer.toJson<int>(localId),
      'serverRoomId': serializer.toJson<int?>(serverRoomId),
      'type': serializer.toJson<int>($RoomsTable.$convertertype.toJson(type)),
      'title': serializer.toJson<String?>(title),
      'avatarUrl': serializer.toJson<String?>(avatarUrl),
      'peerUserId': serializer.toJson<int?>(peerUserId),
      'groupId': serializer.toJson<int?>(groupId),
      'memberCount': serializer.toJson<int>(memberCount),
      'hideMembersCount': serializer.toJson<bool>(hideMembersCount),
      'lastMessageLocalId': serializer.toJson<int?>(lastMessageLocalId),
      'lastPreviewText': serializer.toJson<String?>(lastPreviewText),
      'lastPreviewType': serializer.toJson<int?>(lastPreviewType),
      'lastPreviewSenderId': serializer.toJson<int?>(lastPreviewSenderId),
      'lastPreviewSenderName':
          serializer.toJson<String?>(lastPreviewSenderName),
      'lastPreviewServerMessageId':
          serializer.toJson<int?>(lastPreviewServerMessageId),
      'lastPreviewStatus': serializer.toJson<String?>(lastPreviewStatus),
      'lastPreviewState': serializer.toJson<int?>(lastPreviewState),
      'lastPreviewDeleteState': serializer.toJson<int?>(lastPreviewDeleteState),
      'lastServerSeq': serializer.toJson<int>(lastServerSeq),
      'myLastReadSeq': serializer.toJson<int>(myLastReadSeq),
      'unreadCount': serializer.toJson<int>(unreadCount),
      'mutedUntil': serializer.toJson<int?>(mutedUntil),
      'draftText': serializer.toJson<String?>(draftText),
      'pinnedAt': serializer.toJson<int?>(pinnedAt),
      'myRole': serializer.toJson<String?>(myRole),
      'updatedAt': serializer.toJson<int?>(updatedAt),
      'editsSyncedAt': serializer.toJson<int?>(editsSyncedAt),
    };
  }

  Room copyWith(
          {int? localId,
          Value<int?> serverRoomId = const Value.absent(),
          RoomType? type,
          Value<String?> title = const Value.absent(),
          Value<String?> avatarUrl = const Value.absent(),
          Value<int?> peerUserId = const Value.absent(),
          Value<int?> groupId = const Value.absent(),
          int? memberCount,
          bool? hideMembersCount,
          Value<int?> lastMessageLocalId = const Value.absent(),
          Value<String?> lastPreviewText = const Value.absent(),
          Value<int?> lastPreviewType = const Value.absent(),
          Value<int?> lastPreviewSenderId = const Value.absent(),
          Value<String?> lastPreviewSenderName = const Value.absent(),
          Value<int?> lastPreviewServerMessageId = const Value.absent(),
          Value<String?> lastPreviewStatus = const Value.absent(),
          Value<int?> lastPreviewState = const Value.absent(),
          Value<int?> lastPreviewDeleteState = const Value.absent(),
          int? lastServerSeq,
          int? myLastReadSeq,
          int? unreadCount,
          Value<int?> mutedUntil = const Value.absent(),
          Value<String?> draftText = const Value.absent(),
          Value<int?> pinnedAt = const Value.absent(),
          Value<String?> myRole = const Value.absent(),
          Value<int?> updatedAt = const Value.absent(),
          Value<int?> editsSyncedAt = const Value.absent()}) =>
      Room(
        localId: localId ?? this.localId,
        serverRoomId:
            serverRoomId.present ? serverRoomId.value : this.serverRoomId,
        type: type ?? this.type,
        title: title.present ? title.value : this.title,
        avatarUrl: avatarUrl.present ? avatarUrl.value : this.avatarUrl,
        peerUserId: peerUserId.present ? peerUserId.value : this.peerUserId,
        groupId: groupId.present ? groupId.value : this.groupId,
        memberCount: memberCount ?? this.memberCount,
        hideMembersCount: hideMembersCount ?? this.hideMembersCount,
        lastMessageLocalId: lastMessageLocalId.present
            ? lastMessageLocalId.value
            : this.lastMessageLocalId,
        lastPreviewText: lastPreviewText.present
            ? lastPreviewText.value
            : this.lastPreviewText,
        lastPreviewType: lastPreviewType.present
            ? lastPreviewType.value
            : this.lastPreviewType,
        lastPreviewSenderId: lastPreviewSenderId.present
            ? lastPreviewSenderId.value
            : this.lastPreviewSenderId,
        lastPreviewSenderName: lastPreviewSenderName.present
            ? lastPreviewSenderName.value
            : this.lastPreviewSenderName,
        lastPreviewServerMessageId: lastPreviewServerMessageId.present
            ? lastPreviewServerMessageId.value
            : this.lastPreviewServerMessageId,
        lastPreviewStatus: lastPreviewStatus.present
            ? lastPreviewStatus.value
            : this.lastPreviewStatus,
        lastPreviewState: lastPreviewState.present
            ? lastPreviewState.value
            : this.lastPreviewState,
        lastPreviewDeleteState: lastPreviewDeleteState.present
            ? lastPreviewDeleteState.value
            : this.lastPreviewDeleteState,
        lastServerSeq: lastServerSeq ?? this.lastServerSeq,
        myLastReadSeq: myLastReadSeq ?? this.myLastReadSeq,
        unreadCount: unreadCount ?? this.unreadCount,
        mutedUntil: mutedUntil.present ? mutedUntil.value : this.mutedUntil,
        draftText: draftText.present ? draftText.value : this.draftText,
        pinnedAt: pinnedAt.present ? pinnedAt.value : this.pinnedAt,
        myRole: myRole.present ? myRole.value : this.myRole,
        updatedAt: updatedAt.present ? updatedAt.value : this.updatedAt,
        editsSyncedAt:
            editsSyncedAt.present ? editsSyncedAt.value : this.editsSyncedAt,
      );
  Room copyWithCompanion(RoomsCompanion data) {
    return Room(
      localId: data.localId.present ? data.localId.value : this.localId,
      serverRoomId: data.serverRoomId.present
          ? data.serverRoomId.value
          : this.serverRoomId,
      type: data.type.present ? data.type.value : this.type,
      title: data.title.present ? data.title.value : this.title,
      avatarUrl: data.avatarUrl.present ? data.avatarUrl.value : this.avatarUrl,
      peerUserId:
          data.peerUserId.present ? data.peerUserId.value : this.peerUserId,
      groupId: data.groupId.present ? data.groupId.value : this.groupId,
      memberCount:
          data.memberCount.present ? data.memberCount.value : this.memberCount,
      hideMembersCount: data.hideMembersCount.present
          ? data.hideMembersCount.value
          : this.hideMembersCount,
      lastMessageLocalId: data.lastMessageLocalId.present
          ? data.lastMessageLocalId.value
          : this.lastMessageLocalId,
      lastPreviewText: data.lastPreviewText.present
          ? data.lastPreviewText.value
          : this.lastPreviewText,
      lastPreviewType: data.lastPreviewType.present
          ? data.lastPreviewType.value
          : this.lastPreviewType,
      lastPreviewSenderId: data.lastPreviewSenderId.present
          ? data.lastPreviewSenderId.value
          : this.lastPreviewSenderId,
      lastPreviewSenderName: data.lastPreviewSenderName.present
          ? data.lastPreviewSenderName.value
          : this.lastPreviewSenderName,
      lastPreviewServerMessageId: data.lastPreviewServerMessageId.present
          ? data.lastPreviewServerMessageId.value
          : this.lastPreviewServerMessageId,
      lastPreviewStatus: data.lastPreviewStatus.present
          ? data.lastPreviewStatus.value
          : this.lastPreviewStatus,
      lastPreviewState: data.lastPreviewState.present
          ? data.lastPreviewState.value
          : this.lastPreviewState,
      lastPreviewDeleteState: data.lastPreviewDeleteState.present
          ? data.lastPreviewDeleteState.value
          : this.lastPreviewDeleteState,
      lastServerSeq: data.lastServerSeq.present
          ? data.lastServerSeq.value
          : this.lastServerSeq,
      myLastReadSeq: data.myLastReadSeq.present
          ? data.myLastReadSeq.value
          : this.myLastReadSeq,
      unreadCount:
          data.unreadCount.present ? data.unreadCount.value : this.unreadCount,
      mutedUntil:
          data.mutedUntil.present ? data.mutedUntil.value : this.mutedUntil,
      draftText: data.draftText.present ? data.draftText.value : this.draftText,
      pinnedAt: data.pinnedAt.present ? data.pinnedAt.value : this.pinnedAt,
      myRole: data.myRole.present ? data.myRole.value : this.myRole,
      updatedAt: data.updatedAt.present ? data.updatedAt.value : this.updatedAt,
      editsSyncedAt: data.editsSyncedAt.present
          ? data.editsSyncedAt.value
          : this.editsSyncedAt,
    );
  }

  @override
  String toString() {
    return (StringBuffer('Room(')
          ..write('localId: $localId, ')
          ..write('serverRoomId: $serverRoomId, ')
          ..write('type: $type, ')
          ..write('title: $title, ')
          ..write('avatarUrl: $avatarUrl, ')
          ..write('peerUserId: $peerUserId, ')
          ..write('groupId: $groupId, ')
          ..write('memberCount: $memberCount, ')
          ..write('hideMembersCount: $hideMembersCount, ')
          ..write('lastMessageLocalId: $lastMessageLocalId, ')
          ..write('lastPreviewText: $lastPreviewText, ')
          ..write('lastPreviewType: $lastPreviewType, ')
          ..write('lastPreviewSenderId: $lastPreviewSenderId, ')
          ..write('lastPreviewSenderName: $lastPreviewSenderName, ')
          ..write('lastPreviewServerMessageId: $lastPreviewServerMessageId, ')
          ..write('lastPreviewStatus: $lastPreviewStatus, ')
          ..write('lastPreviewState: $lastPreviewState, ')
          ..write('lastPreviewDeleteState: $lastPreviewDeleteState, ')
          ..write('lastServerSeq: $lastServerSeq, ')
          ..write('myLastReadSeq: $myLastReadSeq, ')
          ..write('unreadCount: $unreadCount, ')
          ..write('mutedUntil: $mutedUntil, ')
          ..write('draftText: $draftText, ')
          ..write('pinnedAt: $pinnedAt, ')
          ..write('myRole: $myRole, ')
          ..write('updatedAt: $updatedAt, ')
          ..write('editsSyncedAt: $editsSyncedAt')
          ..write(')'))
        .toString();
  }

  @override
  int get hashCode => Object.hashAll([
        localId,
        serverRoomId,
        type,
        title,
        avatarUrl,
        peerUserId,
        groupId,
        memberCount,
        hideMembersCount,
        lastMessageLocalId,
        lastPreviewText,
        lastPreviewType,
        lastPreviewSenderId,
        lastPreviewSenderName,
        lastPreviewServerMessageId,
        lastPreviewStatus,
        lastPreviewState,
        lastPreviewDeleteState,
        lastServerSeq,
        myLastReadSeq,
        unreadCount,
        mutedUntil,
        draftText,
        pinnedAt,
        myRole,
        updatedAt,
        editsSyncedAt
      ]);
  @override
  bool operator ==(Object other) =>
      identical(this, other) ||
      (other is Room &&
          other.localId == this.localId &&
          other.serverRoomId == this.serverRoomId &&
          other.type == this.type &&
          other.title == this.title &&
          other.avatarUrl == this.avatarUrl &&
          other.peerUserId == this.peerUserId &&
          other.groupId == this.groupId &&
          other.memberCount == this.memberCount &&
          other.hideMembersCount == this.hideMembersCount &&
          other.lastMessageLocalId == this.lastMessageLocalId &&
          other.lastPreviewText == this.lastPreviewText &&
          other.lastPreviewType == this.lastPreviewType &&
          other.lastPreviewSenderId == this.lastPreviewSenderId &&
          other.lastPreviewSenderName == this.lastPreviewSenderName &&
          other.lastPreviewServerMessageId == this.lastPreviewServerMessageId &&
          other.lastPreviewStatus == this.lastPreviewStatus &&
          other.lastPreviewState == this.lastPreviewState &&
          other.lastPreviewDeleteState == this.lastPreviewDeleteState &&
          other.lastServerSeq == this.lastServerSeq &&
          other.myLastReadSeq == this.myLastReadSeq &&
          other.unreadCount == this.unreadCount &&
          other.mutedUntil == this.mutedUntil &&
          other.draftText == this.draftText &&
          other.pinnedAt == this.pinnedAt &&
          other.myRole == this.myRole &&
          other.updatedAt == this.updatedAt &&
          other.editsSyncedAt == this.editsSyncedAt);
}

class RoomsCompanion extends UpdateCompanion<Room> {
  final Value<int> localId;
  final Value<int?> serverRoomId;
  final Value<RoomType> type;
  final Value<String?> title;
  final Value<String?> avatarUrl;
  final Value<int?> peerUserId;
  final Value<int?> groupId;
  final Value<int> memberCount;
  final Value<bool> hideMembersCount;
  final Value<int?> lastMessageLocalId;
  final Value<String?> lastPreviewText;
  final Value<int?> lastPreviewType;
  final Value<int?> lastPreviewSenderId;
  final Value<String?> lastPreviewSenderName;
  final Value<int?> lastPreviewServerMessageId;
  final Value<String?> lastPreviewStatus;
  final Value<int?> lastPreviewState;
  final Value<int?> lastPreviewDeleteState;
  final Value<int> lastServerSeq;
  final Value<int> myLastReadSeq;
  final Value<int> unreadCount;
  final Value<int?> mutedUntil;
  final Value<String?> draftText;
  final Value<int?> pinnedAt;
  final Value<String?> myRole;
  final Value<int?> updatedAt;
  final Value<int?> editsSyncedAt;
  const RoomsCompanion({
    this.localId = const Value.absent(),
    this.serverRoomId = const Value.absent(),
    this.type = const Value.absent(),
    this.title = const Value.absent(),
    this.avatarUrl = const Value.absent(),
    this.peerUserId = const Value.absent(),
    this.groupId = const Value.absent(),
    this.memberCount = const Value.absent(),
    this.hideMembersCount = const Value.absent(),
    this.lastMessageLocalId = const Value.absent(),
    this.lastPreviewText = const Value.absent(),
    this.lastPreviewType = const Value.absent(),
    this.lastPreviewSenderId = const Value.absent(),
    this.lastPreviewSenderName = const Value.absent(),
    this.lastPreviewServerMessageId = const Value.absent(),
    this.lastPreviewStatus = const Value.absent(),
    this.lastPreviewState = const Value.absent(),
    this.lastPreviewDeleteState = const Value.absent(),
    this.lastServerSeq = const Value.absent(),
    this.myLastReadSeq = const Value.absent(),
    this.unreadCount = const Value.absent(),
    this.mutedUntil = const Value.absent(),
    this.draftText = const Value.absent(),
    this.pinnedAt = const Value.absent(),
    this.myRole = const Value.absent(),
    this.updatedAt = const Value.absent(),
    this.editsSyncedAt = const Value.absent(),
  });
  RoomsCompanion.insert({
    this.localId = const Value.absent(),
    this.serverRoomId = const Value.absent(),
    required RoomType type,
    this.title = const Value.absent(),
    this.avatarUrl = const Value.absent(),
    this.peerUserId = const Value.absent(),
    this.groupId = const Value.absent(),
    this.memberCount = const Value.absent(),
    this.hideMembersCount = const Value.absent(),
    this.lastMessageLocalId = const Value.absent(),
    this.lastPreviewText = const Value.absent(),
    this.lastPreviewType = const Value.absent(),
    this.lastPreviewSenderId = const Value.absent(),
    this.lastPreviewSenderName = const Value.absent(),
    this.lastPreviewServerMessageId = const Value.absent(),
    this.lastPreviewStatus = const Value.absent(),
    this.lastPreviewState = const Value.absent(),
    this.lastPreviewDeleteState = const Value.absent(),
    this.lastServerSeq = const Value.absent(),
    this.myLastReadSeq = const Value.absent(),
    this.unreadCount = const Value.absent(),
    this.mutedUntil = const Value.absent(),
    this.draftText = const Value.absent(),
    this.pinnedAt = const Value.absent(),
    this.myRole = const Value.absent(),
    this.updatedAt = const Value.absent(),
    this.editsSyncedAt = const Value.absent(),
  }) : type = Value(type);
  static Insertable<Room> custom({
    Expression<int>? localId,
    Expression<int>? serverRoomId,
    Expression<int>? type,
    Expression<String>? title,
    Expression<String>? avatarUrl,
    Expression<int>? peerUserId,
    Expression<int>? groupId,
    Expression<int>? memberCount,
    Expression<bool>? hideMembersCount,
    Expression<int>? lastMessageLocalId,
    Expression<String>? lastPreviewText,
    Expression<int>? lastPreviewType,
    Expression<int>? lastPreviewSenderId,
    Expression<String>? lastPreviewSenderName,
    Expression<int>? lastPreviewServerMessageId,
    Expression<String>? lastPreviewStatus,
    Expression<int>? lastPreviewState,
    Expression<int>? lastPreviewDeleteState,
    Expression<int>? lastServerSeq,
    Expression<int>? myLastReadSeq,
    Expression<int>? unreadCount,
    Expression<int>? mutedUntil,
    Expression<String>? draftText,
    Expression<int>? pinnedAt,
    Expression<String>? myRole,
    Expression<int>? updatedAt,
    Expression<int>? editsSyncedAt,
  }) {
    return RawValuesInsertable({
      if (localId != null) 'local_id': localId,
      if (serverRoomId != null) 'server_room_id': serverRoomId,
      if (type != null) 'type': type,
      if (title != null) 'title': title,
      if (avatarUrl != null) 'avatar_url': avatarUrl,
      if (peerUserId != null) 'peer_user_id': peerUserId,
      if (groupId != null) 'group_id': groupId,
      if (memberCount != null) 'member_count': memberCount,
      if (hideMembersCount != null) 'hide_members_count': hideMembersCount,
      if (lastMessageLocalId != null)
        'last_message_local_id': lastMessageLocalId,
      if (lastPreviewText != null) 'last_preview_text': lastPreviewText,
      if (lastPreviewType != null) 'last_preview_type': lastPreviewType,
      if (lastPreviewSenderId != null)
        'last_preview_sender_id': lastPreviewSenderId,
      if (lastPreviewSenderName != null)
        'last_preview_sender_name': lastPreviewSenderName,
      if (lastPreviewServerMessageId != null)
        'last_preview_server_message_id': lastPreviewServerMessageId,
      if (lastPreviewStatus != null) 'last_preview_status': lastPreviewStatus,
      if (lastPreviewState != null) 'last_preview_state': lastPreviewState,
      if (lastPreviewDeleteState != null)
        'last_preview_delete_state': lastPreviewDeleteState,
      if (lastServerSeq != null) 'last_server_seq': lastServerSeq,
      if (myLastReadSeq != null) 'my_last_read_seq': myLastReadSeq,
      if (unreadCount != null) 'unread_count': unreadCount,
      if (mutedUntil != null) 'muted_until': mutedUntil,
      if (draftText != null) 'draft_text': draftText,
      if (pinnedAt != null) 'pinned_at': pinnedAt,
      if (myRole != null) 'my_role': myRole,
      if (updatedAt != null) 'updated_at': updatedAt,
      if (editsSyncedAt != null) 'edits_synced_at': editsSyncedAt,
    });
  }

  RoomsCompanion copyWith(
      {Value<int>? localId,
      Value<int?>? serverRoomId,
      Value<RoomType>? type,
      Value<String?>? title,
      Value<String?>? avatarUrl,
      Value<int?>? peerUserId,
      Value<int?>? groupId,
      Value<int>? memberCount,
      Value<bool>? hideMembersCount,
      Value<int?>? lastMessageLocalId,
      Value<String?>? lastPreviewText,
      Value<int?>? lastPreviewType,
      Value<int?>? lastPreviewSenderId,
      Value<String?>? lastPreviewSenderName,
      Value<int?>? lastPreviewServerMessageId,
      Value<String?>? lastPreviewStatus,
      Value<int?>? lastPreviewState,
      Value<int?>? lastPreviewDeleteState,
      Value<int>? lastServerSeq,
      Value<int>? myLastReadSeq,
      Value<int>? unreadCount,
      Value<int?>? mutedUntil,
      Value<String?>? draftText,
      Value<int?>? pinnedAt,
      Value<String?>? myRole,
      Value<int?>? updatedAt,
      Value<int?>? editsSyncedAt}) {
    return RoomsCompanion(
      localId: localId ?? this.localId,
      serverRoomId: serverRoomId ?? this.serverRoomId,
      type: type ?? this.type,
      title: title ?? this.title,
      avatarUrl: avatarUrl ?? this.avatarUrl,
      peerUserId: peerUserId ?? this.peerUserId,
      groupId: groupId ?? this.groupId,
      memberCount: memberCount ?? this.memberCount,
      hideMembersCount: hideMembersCount ?? this.hideMembersCount,
      lastMessageLocalId: lastMessageLocalId ?? this.lastMessageLocalId,
      lastPreviewText: lastPreviewText ?? this.lastPreviewText,
      lastPreviewType: lastPreviewType ?? this.lastPreviewType,
      lastPreviewSenderId: lastPreviewSenderId ?? this.lastPreviewSenderId,
      lastPreviewSenderName:
          lastPreviewSenderName ?? this.lastPreviewSenderName,
      lastPreviewServerMessageId:
          lastPreviewServerMessageId ?? this.lastPreviewServerMessageId,
      lastPreviewStatus: lastPreviewStatus ?? this.lastPreviewStatus,
      lastPreviewState: lastPreviewState ?? this.lastPreviewState,
      lastPreviewDeleteState:
          lastPreviewDeleteState ?? this.lastPreviewDeleteState,
      lastServerSeq: lastServerSeq ?? this.lastServerSeq,
      myLastReadSeq: myLastReadSeq ?? this.myLastReadSeq,
      unreadCount: unreadCount ?? this.unreadCount,
      mutedUntil: mutedUntil ?? this.mutedUntil,
      draftText: draftText ?? this.draftText,
      pinnedAt: pinnedAt ?? this.pinnedAt,
      myRole: myRole ?? this.myRole,
      updatedAt: updatedAt ?? this.updatedAt,
      editsSyncedAt: editsSyncedAt ?? this.editsSyncedAt,
    );
  }

  @override
  Map<String, Expression> toColumns(bool nullToAbsent) {
    final map = <String, Expression>{};
    if (localId.present) {
      map['local_id'] = Variable<int>(localId.value);
    }
    if (serverRoomId.present) {
      map['server_room_id'] = Variable<int>(serverRoomId.value);
    }
    if (type.present) {
      map['type'] = Variable<int>($RoomsTable.$convertertype.toSql(type.value));
    }
    if (title.present) {
      map['title'] = Variable<String>(title.value);
    }
    if (avatarUrl.present) {
      map['avatar_url'] = Variable<String>(avatarUrl.value);
    }
    if (peerUserId.present) {
      map['peer_user_id'] = Variable<int>(peerUserId.value);
    }
    if (groupId.present) {
      map['group_id'] = Variable<int>(groupId.value);
    }
    if (memberCount.present) {
      map['member_count'] = Variable<int>(memberCount.value);
    }
    if (hideMembersCount.present) {
      map['hide_members_count'] = Variable<bool>(hideMembersCount.value);
    }
    if (lastMessageLocalId.present) {
      map['last_message_local_id'] = Variable<int>(lastMessageLocalId.value);
    }
    if (lastPreviewText.present) {
      map['last_preview_text'] = Variable<String>(lastPreviewText.value);
    }
    if (lastPreviewType.present) {
      map['last_preview_type'] = Variable<int>(lastPreviewType.value);
    }
    if (lastPreviewSenderId.present) {
      map['last_preview_sender_id'] = Variable<int>(lastPreviewSenderId.value);
    }
    if (lastPreviewSenderName.present) {
      map['last_preview_sender_name'] =
          Variable<String>(lastPreviewSenderName.value);
    }
    if (lastPreviewServerMessageId.present) {
      map['last_preview_server_message_id'] =
          Variable<int>(lastPreviewServerMessageId.value);
    }
    if (lastPreviewStatus.present) {
      map['last_preview_status'] = Variable<String>(lastPreviewStatus.value);
    }
    if (lastPreviewState.present) {
      map['last_preview_state'] = Variable<int>(lastPreviewState.value);
    }
    if (lastPreviewDeleteState.present) {
      map['last_preview_delete_state'] =
          Variable<int>(lastPreviewDeleteState.value);
    }
    if (lastServerSeq.present) {
      map['last_server_seq'] = Variable<int>(lastServerSeq.value);
    }
    if (myLastReadSeq.present) {
      map['my_last_read_seq'] = Variable<int>(myLastReadSeq.value);
    }
    if (unreadCount.present) {
      map['unread_count'] = Variable<int>(unreadCount.value);
    }
    if (mutedUntil.present) {
      map['muted_until'] = Variable<int>(mutedUntil.value);
    }
    if (draftText.present) {
      map['draft_text'] = Variable<String>(draftText.value);
    }
    if (pinnedAt.present) {
      map['pinned_at'] = Variable<int>(pinnedAt.value);
    }
    if (myRole.present) {
      map['my_role'] = Variable<String>(myRole.value);
    }
    if (updatedAt.present) {
      map['updated_at'] = Variable<int>(updatedAt.value);
    }
    if (editsSyncedAt.present) {
      map['edits_synced_at'] = Variable<int>(editsSyncedAt.value);
    }
    return map;
  }

  @override
  String toString() {
    return (StringBuffer('RoomsCompanion(')
          ..write('localId: $localId, ')
          ..write('serverRoomId: $serverRoomId, ')
          ..write('type: $type, ')
          ..write('title: $title, ')
          ..write('avatarUrl: $avatarUrl, ')
          ..write('peerUserId: $peerUserId, ')
          ..write('groupId: $groupId, ')
          ..write('memberCount: $memberCount, ')
          ..write('hideMembersCount: $hideMembersCount, ')
          ..write('lastMessageLocalId: $lastMessageLocalId, ')
          ..write('lastPreviewText: $lastPreviewText, ')
          ..write('lastPreviewType: $lastPreviewType, ')
          ..write('lastPreviewSenderId: $lastPreviewSenderId, ')
          ..write('lastPreviewSenderName: $lastPreviewSenderName, ')
          ..write('lastPreviewServerMessageId: $lastPreviewServerMessageId, ')
          ..write('lastPreviewStatus: $lastPreviewStatus, ')
          ..write('lastPreviewState: $lastPreviewState, ')
          ..write('lastPreviewDeleteState: $lastPreviewDeleteState, ')
          ..write('lastServerSeq: $lastServerSeq, ')
          ..write('myLastReadSeq: $myLastReadSeq, ')
          ..write('unreadCount: $unreadCount, ')
          ..write('mutedUntil: $mutedUntil, ')
          ..write('draftText: $draftText, ')
          ..write('pinnedAt: $pinnedAt, ')
          ..write('myRole: $myRole, ')
          ..write('updatedAt: $updatedAt, ')
          ..write('editsSyncedAt: $editsSyncedAt')
          ..write(')'))
        .toString();
  }
}

class $MessagesTable extends Messages with TableInfo<$MessagesTable, Message> {
  @override
  final GeneratedDatabase attachedDatabase;
  final String? _alias;
  $MessagesTable(this.attachedDatabase, [this._alias]);
  static const VerificationMeta _localIdMeta =
      const VerificationMeta('localId');
  @override
  late final GeneratedColumn<int> localId = GeneratedColumn<int>(
      'local_id', aliasedName, false,
      hasAutoIncrement: true,
      type: DriftSqlType.int,
      requiredDuringInsert: false,
      defaultConstraints:
          GeneratedColumn.constraintIsAlways('PRIMARY KEY AUTOINCREMENT'));
  static const VerificationMeta _clientKeyMeta =
      const VerificationMeta('clientKey');
  @override
  late final GeneratedColumn<String> clientKey = GeneratedColumn<String>(
      'client_key', aliasedName, false,
      type: DriftSqlType.string,
      requiredDuringInsert: true,
      defaultConstraints: GeneratedColumn.constraintIsAlways('UNIQUE'));
  static const VerificationMeta _serverMessageIdMeta =
      const VerificationMeta('serverMessageId');
  @override
  late final GeneratedColumn<int> serverMessageId = GeneratedColumn<int>(
      'server_message_id', aliasedName, true,
      type: DriftSqlType.int,
      requiredDuringInsert: false,
      defaultConstraints: GeneratedColumn.constraintIsAlways('UNIQUE'));
  static const VerificationMeta _roomIdMeta = const VerificationMeta('roomId');
  @override
  late final GeneratedColumn<int> roomId = GeneratedColumn<int>(
      'room_id', aliasedName, false,
      type: DriftSqlType.int,
      requiredDuringInsert: true,
      defaultConstraints: GeneratedColumn.constraintIsAlways(
          'REFERENCES rooms (local_id) ON DELETE CASCADE'));
  static const VerificationMeta _serverSeqMeta =
      const VerificationMeta('serverSeq');
  @override
  late final GeneratedColumn<int> serverSeq = GeneratedColumn<int>(
      'server_seq', aliasedName, true,
      type: DriftSqlType.int, requiredDuringInsert: false);
  static const VerificationMeta _senderIdMeta =
      const VerificationMeta('senderId');
  @override
  late final GeneratedColumn<int> senderId = GeneratedColumn<int>(
      'sender_id', aliasedName, true,
      type: DriftSqlType.int, requiredDuringInsert: false);
  static const VerificationMeta _kindMeta = const VerificationMeta('kind');
  @override
  late final GeneratedColumnWithTypeConverter<MessageKind, int> kind =
      GeneratedColumn<int>('kind', aliasedName, false,
              type: DriftSqlType.int, requiredDuringInsert: true)
          .withConverter<MessageKind>($MessagesTable.$converterkind);
  static const VerificationMeta _systemEventMeta =
      const VerificationMeta('systemEvent');
  @override
  late final GeneratedColumn<String> systemEvent = GeneratedColumn<String>(
      'system_event', aliasedName, true,
      type: DriftSqlType.string, requiredDuringInsert: false);
  static const VerificationMeta _systemMetaJsonMeta =
      const VerificationMeta('systemMetaJson');
  @override
  late final GeneratedColumn<String> systemMetaJson = GeneratedColumn<String>(
      'system_meta_json', aliasedName, true,
      type: DriftSqlType.string, requiredDuringInsert: false);
  static const VerificationMeta _typeMeta = const VerificationMeta('type');
  @override
  late final GeneratedColumnWithTypeConverter<MessageContentType, int> type =
      GeneratedColumn<int>('type', aliasedName, false,
              type: DriftSqlType.int, requiredDuringInsert: true)
          .withConverter<MessageContentType>($MessagesTable.$convertertype);
  static const VerificationMeta _bodyMeta = const VerificationMeta('body');
  @override
  late final GeneratedColumn<String> body = GeneratedColumn<String>(
      'body', aliasedName, true,
      type: DriftSqlType.string, requiredDuringInsert: false);
  static const VerificationMeta _replyToClientKeyMeta =
      const VerificationMeta('replyToClientKey');
  @override
  late final GeneratedColumn<String> replyToClientKey = GeneratedColumn<String>(
      'reply_to_client_key', aliasedName, true,
      type: DriftSqlType.string, requiredDuringInsert: false);
  static const VerificationMeta _createdAtClientMeta =
      const VerificationMeta('createdAtClient');
  @override
  late final GeneratedColumn<int> createdAtClient = GeneratedColumn<int>(
      'created_at_client', aliasedName, false,
      type: DriftSqlType.int, requiredDuringInsert: true);
  static const VerificationMeta _serverCreatedAtMeta =
      const VerificationMeta('serverCreatedAt');
  @override
  late final GeneratedColumn<int> serverCreatedAt = GeneratedColumn<int>(
      'server_created_at', aliasedName, true,
      type: DriftSqlType.int, requiredDuringInsert: false);
  static const VerificationMeta _stateMeta = const VerificationMeta('state');
  @override
  late final GeneratedColumnWithTypeConverter<MessageState, int> state =
      GeneratedColumn<int>('state', aliasedName, false,
              type: DriftSqlType.int, requiredDuringInsert: true)
          .withConverter<MessageState>($MessagesTable.$converterstate);
  static const VerificationMeta _deleteStateMeta =
      const VerificationMeta('deleteState');
  @override
  late final GeneratedColumnWithTypeConverter<MessageDeleteState, int>
      deleteState = GeneratedColumn<int>('delete_state', aliasedName, false,
              type: DriftSqlType.int,
              requiredDuringInsert: false,
              defaultValue: Constant(MessageDeleteState.none.index))
          .withConverter<MessageDeleteState>(
              $MessagesTable.$converterdeleteState);
  static const VerificationMeta _serverStatusMeta =
      const VerificationMeta('serverStatus');
  @override
  late final GeneratedColumn<String> serverStatus = GeneratedColumn<String>(
      'server_status', aliasedName, true,
      type: DriftSqlType.string, requiredDuringInsert: false);
  static const VerificationMeta _reactsJsonMeta =
      const VerificationMeta('reactsJson');
  @override
  late final GeneratedColumn<String> reactsJson = GeneratedColumn<String>(
      'reacts_json', aliasedName, true,
      type: DriftSqlType.string, requiredDuringInsert: false);
  static const VerificationMeta _attachmentJsonMeta =
      const VerificationMeta('attachmentJson');
  @override
  late final GeneratedColumn<String> attachmentJson = GeneratedColumn<String>(
      'attachment_json', aliasedName, true,
      type: DriftSqlType.string, requiredDuringInsert: false);
  static const VerificationMeta _replyPreviewJsonMeta =
      const VerificationMeta('replyPreviewJson');
  @override
  late final GeneratedColumn<String> replyPreviewJson = GeneratedColumn<String>(
      'reply_preview_json', aliasedName, true,
      type: DriftSqlType.string, requiredDuringInsert: false);
  static const VerificationMeta _forwardedMeta =
      const VerificationMeta('forwarded');
  @override
  late final GeneratedColumn<bool> forwarded = GeneratedColumn<bool>(
      'forwarded', aliasedName, false,
      type: DriftSqlType.bool,
      requiredDuringInsert: false,
      defaultConstraints:
          GeneratedColumn.constraintIsAlways('CHECK ("forwarded" IN (0, 1))'),
      defaultValue: const Constant(false));
  static const VerificationMeta _editedAtMeta =
      const VerificationMeta('editedAt');
  @override
  late final GeneratedColumn<int> editedAt = GeneratedColumn<int>(
      'edited_at', aliasedName, true,
      type: DriftSqlType.int, requiredDuringInsert: false);
  static const VerificationMeta _linkPreviewJsonMeta =
      const VerificationMeta('linkPreviewJson');
  @override
  late final GeneratedColumn<String> linkPreviewJson = GeneratedColumn<String>(
      'link_preview_json', aliasedName, true,
      type: DriftSqlType.string, requiredDuringInsert: false);
  @override
  List<GeneratedColumn> get $columns => [
        localId,
        clientKey,
        serverMessageId,
        roomId,
        serverSeq,
        senderId,
        kind,
        systemEvent,
        systemMetaJson,
        type,
        body,
        replyToClientKey,
        createdAtClient,
        serverCreatedAt,
        state,
        deleteState,
        serverStatus,
        reactsJson,
        attachmentJson,
        replyPreviewJson,
        forwarded,
        editedAt,
        linkPreviewJson
      ];
  @override
  String get aliasedName => _alias ?? actualTableName;
  @override
  String get actualTableName => $name;
  static const String $name = 'messages';
  @override
  VerificationContext validateIntegrity(Insertable<Message> instance,
      {bool isInserting = false}) {
    final context = VerificationContext();
    final data = instance.toColumns(true);
    if (data.containsKey('local_id')) {
      context.handle(_localIdMeta,
          localId.isAcceptableOrUnknown(data['local_id']!, _localIdMeta));
    }
    if (data.containsKey('client_key')) {
      context.handle(_clientKeyMeta,
          clientKey.isAcceptableOrUnknown(data['client_key']!, _clientKeyMeta));
    } else if (isInserting) {
      context.missing(_clientKeyMeta);
    }
    if (data.containsKey('server_message_id')) {
      context.handle(
          _serverMessageIdMeta,
          serverMessageId.isAcceptableOrUnknown(
              data['server_message_id']!, _serverMessageIdMeta));
    }
    if (data.containsKey('room_id')) {
      context.handle(_roomIdMeta,
          roomId.isAcceptableOrUnknown(data['room_id']!, _roomIdMeta));
    } else if (isInserting) {
      context.missing(_roomIdMeta);
    }
    if (data.containsKey('server_seq')) {
      context.handle(_serverSeqMeta,
          serverSeq.isAcceptableOrUnknown(data['server_seq']!, _serverSeqMeta));
    }
    if (data.containsKey('sender_id')) {
      context.handle(_senderIdMeta,
          senderId.isAcceptableOrUnknown(data['sender_id']!, _senderIdMeta));
    }
    context.handle(_kindMeta, const VerificationResult.success());
    if (data.containsKey('system_event')) {
      context.handle(
          _systemEventMeta,
          systemEvent.isAcceptableOrUnknown(
              data['system_event']!, _systemEventMeta));
    }
    if (data.containsKey('system_meta_json')) {
      context.handle(
          _systemMetaJsonMeta,
          systemMetaJson.isAcceptableOrUnknown(
              data['system_meta_json']!, _systemMetaJsonMeta));
    }
    context.handle(_typeMeta, const VerificationResult.success());
    if (data.containsKey('body')) {
      context.handle(
          _bodyMeta, body.isAcceptableOrUnknown(data['body']!, _bodyMeta));
    }
    if (data.containsKey('reply_to_client_key')) {
      context.handle(
          _replyToClientKeyMeta,
          replyToClientKey.isAcceptableOrUnknown(
              data['reply_to_client_key']!, _replyToClientKeyMeta));
    }
    if (data.containsKey('created_at_client')) {
      context.handle(
          _createdAtClientMeta,
          createdAtClient.isAcceptableOrUnknown(
              data['created_at_client']!, _createdAtClientMeta));
    } else if (isInserting) {
      context.missing(_createdAtClientMeta);
    }
    if (data.containsKey('server_created_at')) {
      context.handle(
          _serverCreatedAtMeta,
          serverCreatedAt.isAcceptableOrUnknown(
              data['server_created_at']!, _serverCreatedAtMeta));
    }
    context.handle(_stateMeta, const VerificationResult.success());
    context.handle(_deleteStateMeta, const VerificationResult.success());
    if (data.containsKey('server_status')) {
      context.handle(
          _serverStatusMeta,
          serverStatus.isAcceptableOrUnknown(
              data['server_status']!, _serverStatusMeta));
    }
    if (data.containsKey('reacts_json')) {
      context.handle(
          _reactsJsonMeta,
          reactsJson.isAcceptableOrUnknown(
              data['reacts_json']!, _reactsJsonMeta));
    }
    if (data.containsKey('attachment_json')) {
      context.handle(
          _attachmentJsonMeta,
          attachmentJson.isAcceptableOrUnknown(
              data['attachment_json']!, _attachmentJsonMeta));
    }
    if (data.containsKey('reply_preview_json')) {
      context.handle(
          _replyPreviewJsonMeta,
          replyPreviewJson.isAcceptableOrUnknown(
              data['reply_preview_json']!, _replyPreviewJsonMeta));
    }
    if (data.containsKey('forwarded')) {
      context.handle(_forwardedMeta,
          forwarded.isAcceptableOrUnknown(data['forwarded']!, _forwardedMeta));
    }
    if (data.containsKey('edited_at')) {
      context.handle(_editedAtMeta,
          editedAt.isAcceptableOrUnknown(data['edited_at']!, _editedAtMeta));
    }
    if (data.containsKey('link_preview_json')) {
      context.handle(
          _linkPreviewJsonMeta,
          linkPreviewJson.isAcceptableOrUnknown(
              data['link_preview_json']!, _linkPreviewJsonMeta));
    }
    return context;
  }

  @override
  Set<GeneratedColumn> get $primaryKey => {localId};
  @override
  List<Set<GeneratedColumn>> get uniqueKeys => [
        {clientKey},
      ];
  @override
  Message map(Map<String, dynamic> data, {String? tablePrefix}) {
    final effectivePrefix = tablePrefix != null ? '$tablePrefix.' : '';
    return Message(
      localId: attachedDatabase.typeMapping
          .read(DriftSqlType.int, data['${effectivePrefix}local_id'])!,
      clientKey: attachedDatabase.typeMapping
          .read(DriftSqlType.string, data['${effectivePrefix}client_key'])!,
      serverMessageId: attachedDatabase.typeMapping
          .read(DriftSqlType.int, data['${effectivePrefix}server_message_id']),
      roomId: attachedDatabase.typeMapping
          .read(DriftSqlType.int, data['${effectivePrefix}room_id'])!,
      serverSeq: attachedDatabase.typeMapping
          .read(DriftSqlType.int, data['${effectivePrefix}server_seq']),
      senderId: attachedDatabase.typeMapping
          .read(DriftSqlType.int, data['${effectivePrefix}sender_id']),
      kind: $MessagesTable.$converterkind.fromSql(attachedDatabase.typeMapping
          .read(DriftSqlType.int, data['${effectivePrefix}kind'])!),
      systemEvent: attachedDatabase.typeMapping
          .read(DriftSqlType.string, data['${effectivePrefix}system_event']),
      systemMetaJson: attachedDatabase.typeMapping.read(
          DriftSqlType.string, data['${effectivePrefix}system_meta_json']),
      type: $MessagesTable.$convertertype.fromSql(attachedDatabase.typeMapping
          .read(DriftSqlType.int, data['${effectivePrefix}type'])!),
      body: attachedDatabase.typeMapping
          .read(DriftSqlType.string, data['${effectivePrefix}body']),
      replyToClientKey: attachedDatabase.typeMapping.read(
          DriftSqlType.string, data['${effectivePrefix}reply_to_client_key']),
      createdAtClient: attachedDatabase.typeMapping
          .read(DriftSqlType.int, data['${effectivePrefix}created_at_client'])!,
      serverCreatedAt: attachedDatabase.typeMapping
          .read(DriftSqlType.int, data['${effectivePrefix}server_created_at']),
      state: $MessagesTable.$converterstate.fromSql(attachedDatabase.typeMapping
          .read(DriftSqlType.int, data['${effectivePrefix}state'])!),
      deleteState: $MessagesTable.$converterdeleteState.fromSql(attachedDatabase
          .typeMapping
          .read(DriftSqlType.int, data['${effectivePrefix}delete_state'])!),
      serverStatus: attachedDatabase.typeMapping
          .read(DriftSqlType.string, data['${effectivePrefix}server_status']),
      reactsJson: attachedDatabase.typeMapping
          .read(DriftSqlType.string, data['${effectivePrefix}reacts_json']),
      attachmentJson: attachedDatabase.typeMapping
          .read(DriftSqlType.string, data['${effectivePrefix}attachment_json']),
      replyPreviewJson: attachedDatabase.typeMapping.read(
          DriftSqlType.string, data['${effectivePrefix}reply_preview_json']),
      forwarded: attachedDatabase.typeMapping
          .read(DriftSqlType.bool, data['${effectivePrefix}forwarded'])!,
      editedAt: attachedDatabase.typeMapping
          .read(DriftSqlType.int, data['${effectivePrefix}edited_at']),
      linkPreviewJson: attachedDatabase.typeMapping.read(
          DriftSqlType.string, data['${effectivePrefix}link_preview_json']),
    );
  }

  @override
  $MessagesTable createAlias(String alias) {
    return $MessagesTable(attachedDatabase, alias);
  }

  static JsonTypeConverter2<MessageKind, int, int> $converterkind =
      const EnumIndexConverter<MessageKind>(MessageKind.values);
  static JsonTypeConverter2<MessageContentType, int, int> $convertertype =
      const MessageContentTypeConverter();
  static JsonTypeConverter2<MessageState, int, int> $converterstate =
      const EnumIndexConverter<MessageState>(MessageState.values);
  static JsonTypeConverter2<MessageDeleteState, int, int>
      $converterdeleteState =
      const EnumIndexConverter<MessageDeleteState>(MessageDeleteState.values);
}

class Message extends DataClass implements Insertable<Message> {
  final int localId;
  final String clientKey;
  final int? serverMessageId;
  final int roomId;
  final int? serverSeq;
  final int? senderId;
  final MessageKind kind;
  final String? systemEvent;
  final String? systemMetaJson;
  final MessageContentType type;
  final String? body;
  final String? replyToClientKey;
  final int createdAtClient;
  final int? serverCreatedAt;
  final MessageState state;
  final MessageDeleteState deleteState;
  final String? serverStatus;
  final String? reactsJson;
  final String? attachmentJson;
  final String? replyPreviewJson;
  final bool forwarded;

  /// When the text was last changed (epoch ms), null for a message never edited.
  final int? editedAt;

  /// The card of the link in the text (title, picture, domain) as the server wrote it; null for none.
  final String? linkPreviewJson;
  const Message(
      {required this.localId,
      required this.clientKey,
      this.serverMessageId,
      required this.roomId,
      this.serverSeq,
      this.senderId,
      required this.kind,
      this.systemEvent,
      this.systemMetaJson,
      required this.type,
      this.body,
      this.replyToClientKey,
      required this.createdAtClient,
      this.serverCreatedAt,
      required this.state,
      required this.deleteState,
      this.serverStatus,
      this.reactsJson,
      this.attachmentJson,
      this.replyPreviewJson,
      required this.forwarded,
      this.editedAt,
      this.linkPreviewJson});
  @override
  Map<String, Expression> toColumns(bool nullToAbsent) {
    final map = <String, Expression>{};
    map['local_id'] = Variable<int>(localId);
    map['client_key'] = Variable<String>(clientKey);
    if (!nullToAbsent || serverMessageId != null) {
      map['server_message_id'] = Variable<int>(serverMessageId);
    }
    map['room_id'] = Variable<int>(roomId);
    if (!nullToAbsent || serverSeq != null) {
      map['server_seq'] = Variable<int>(serverSeq);
    }
    if (!nullToAbsent || senderId != null) {
      map['sender_id'] = Variable<int>(senderId);
    }
    {
      map['kind'] = Variable<int>($MessagesTable.$converterkind.toSql(kind));
    }
    if (!nullToAbsent || systemEvent != null) {
      map['system_event'] = Variable<String>(systemEvent);
    }
    if (!nullToAbsent || systemMetaJson != null) {
      map['system_meta_json'] = Variable<String>(systemMetaJson);
    }
    {
      map['type'] = Variable<int>($MessagesTable.$convertertype.toSql(type));
    }
    if (!nullToAbsent || body != null) {
      map['body'] = Variable<String>(body);
    }
    if (!nullToAbsent || replyToClientKey != null) {
      map['reply_to_client_key'] = Variable<String>(replyToClientKey);
    }
    map['created_at_client'] = Variable<int>(createdAtClient);
    if (!nullToAbsent || serverCreatedAt != null) {
      map['server_created_at'] = Variable<int>(serverCreatedAt);
    }
    {
      map['state'] = Variable<int>($MessagesTable.$converterstate.toSql(state));
    }
    {
      map['delete_state'] = Variable<int>(
          $MessagesTable.$converterdeleteState.toSql(deleteState));
    }
    if (!nullToAbsent || serverStatus != null) {
      map['server_status'] = Variable<String>(serverStatus);
    }
    if (!nullToAbsent || reactsJson != null) {
      map['reacts_json'] = Variable<String>(reactsJson);
    }
    if (!nullToAbsent || attachmentJson != null) {
      map['attachment_json'] = Variable<String>(attachmentJson);
    }
    if (!nullToAbsent || replyPreviewJson != null) {
      map['reply_preview_json'] = Variable<String>(replyPreviewJson);
    }
    map['forwarded'] = Variable<bool>(forwarded);
    if (!nullToAbsent || editedAt != null) {
      map['edited_at'] = Variable<int>(editedAt);
    }
    if (!nullToAbsent || linkPreviewJson != null) {
      map['link_preview_json'] = Variable<String>(linkPreviewJson);
    }
    return map;
  }

  MessagesCompanion toCompanion(bool nullToAbsent) {
    return MessagesCompanion(
      localId: Value(localId),
      clientKey: Value(clientKey),
      serverMessageId: serverMessageId == null && nullToAbsent
          ? const Value.absent()
          : Value(serverMessageId),
      roomId: Value(roomId),
      serverSeq: serverSeq == null && nullToAbsent
          ? const Value.absent()
          : Value(serverSeq),
      senderId: senderId == null && nullToAbsent
          ? const Value.absent()
          : Value(senderId),
      kind: Value(kind),
      systemEvent: systemEvent == null && nullToAbsent
          ? const Value.absent()
          : Value(systemEvent),
      systemMetaJson: systemMetaJson == null && nullToAbsent
          ? const Value.absent()
          : Value(systemMetaJson),
      type: Value(type),
      body: body == null && nullToAbsent ? const Value.absent() : Value(body),
      replyToClientKey: replyToClientKey == null && nullToAbsent
          ? const Value.absent()
          : Value(replyToClientKey),
      createdAtClient: Value(createdAtClient),
      serverCreatedAt: serverCreatedAt == null && nullToAbsent
          ? const Value.absent()
          : Value(serverCreatedAt),
      state: Value(state),
      deleteState: Value(deleteState),
      serverStatus: serverStatus == null && nullToAbsent
          ? const Value.absent()
          : Value(serverStatus),
      reactsJson: reactsJson == null && nullToAbsent
          ? const Value.absent()
          : Value(reactsJson),
      attachmentJson: attachmentJson == null && nullToAbsent
          ? const Value.absent()
          : Value(attachmentJson),
      replyPreviewJson: replyPreviewJson == null && nullToAbsent
          ? const Value.absent()
          : Value(replyPreviewJson),
      forwarded: Value(forwarded),
      editedAt: editedAt == null && nullToAbsent
          ? const Value.absent()
          : Value(editedAt),
      linkPreviewJson: linkPreviewJson == null && nullToAbsent
          ? const Value.absent()
          : Value(linkPreviewJson),
    );
  }

  factory Message.fromJson(Map<String, dynamic> json,
      {ValueSerializer? serializer}) {
    serializer ??= driftRuntimeOptions.defaultSerializer;
    return Message(
      localId: serializer.fromJson<int>(json['localId']),
      clientKey: serializer.fromJson<String>(json['clientKey']),
      serverMessageId: serializer.fromJson<int?>(json['serverMessageId']),
      roomId: serializer.fromJson<int>(json['roomId']),
      serverSeq: serializer.fromJson<int?>(json['serverSeq']),
      senderId: serializer.fromJson<int?>(json['senderId']),
      kind: $MessagesTable.$converterkind
          .fromJson(serializer.fromJson<int>(json['kind'])),
      systemEvent: serializer.fromJson<String?>(json['systemEvent']),
      systemMetaJson: serializer.fromJson<String?>(json['systemMetaJson']),
      type: $MessagesTable.$convertertype
          .fromJson(serializer.fromJson<int>(json['type'])),
      body: serializer.fromJson<String?>(json['body']),
      replyToClientKey: serializer.fromJson<String?>(json['replyToClientKey']),
      createdAtClient: serializer.fromJson<int>(json['createdAtClient']),
      serverCreatedAt: serializer.fromJson<int?>(json['serverCreatedAt']),
      state: $MessagesTable.$converterstate
          .fromJson(serializer.fromJson<int>(json['state'])),
      deleteState: $MessagesTable.$converterdeleteState
          .fromJson(serializer.fromJson<int>(json['deleteState'])),
      serverStatus: serializer.fromJson<String?>(json['serverStatus']),
      reactsJson: serializer.fromJson<String?>(json['reactsJson']),
      attachmentJson: serializer.fromJson<String?>(json['attachmentJson']),
      replyPreviewJson: serializer.fromJson<String?>(json['replyPreviewJson']),
      forwarded: serializer.fromJson<bool>(json['forwarded']),
      editedAt: serializer.fromJson<int?>(json['editedAt']),
      linkPreviewJson: serializer.fromJson<String?>(json['linkPreviewJson']),
    );
  }
  @override
  Map<String, dynamic> toJson({ValueSerializer? serializer}) {
    serializer ??= driftRuntimeOptions.defaultSerializer;
    return <String, dynamic>{
      'localId': serializer.toJson<int>(localId),
      'clientKey': serializer.toJson<String>(clientKey),
      'serverMessageId': serializer.toJson<int?>(serverMessageId),
      'roomId': serializer.toJson<int>(roomId),
      'serverSeq': serializer.toJson<int?>(serverSeq),
      'senderId': serializer.toJson<int?>(senderId),
      'kind':
          serializer.toJson<int>($MessagesTable.$converterkind.toJson(kind)),
      'systemEvent': serializer.toJson<String?>(systemEvent),
      'systemMetaJson': serializer.toJson<String?>(systemMetaJson),
      'type':
          serializer.toJson<int>($MessagesTable.$convertertype.toJson(type)),
      'body': serializer.toJson<String?>(body),
      'replyToClientKey': serializer.toJson<String?>(replyToClientKey),
      'createdAtClient': serializer.toJson<int>(createdAtClient),
      'serverCreatedAt': serializer.toJson<int?>(serverCreatedAt),
      'state':
          serializer.toJson<int>($MessagesTable.$converterstate.toJson(state)),
      'deleteState': serializer.toJson<int>(
          $MessagesTable.$converterdeleteState.toJson(deleteState)),
      'serverStatus': serializer.toJson<String?>(serverStatus),
      'reactsJson': serializer.toJson<String?>(reactsJson),
      'attachmentJson': serializer.toJson<String?>(attachmentJson),
      'replyPreviewJson': serializer.toJson<String?>(replyPreviewJson),
      'forwarded': serializer.toJson<bool>(forwarded),
      'editedAt': serializer.toJson<int?>(editedAt),
      'linkPreviewJson': serializer.toJson<String?>(linkPreviewJson),
    };
  }

  Message copyWith(
          {int? localId,
          String? clientKey,
          Value<int?> serverMessageId = const Value.absent(),
          int? roomId,
          Value<int?> serverSeq = const Value.absent(),
          Value<int?> senderId = const Value.absent(),
          MessageKind? kind,
          Value<String?> systemEvent = const Value.absent(),
          Value<String?> systemMetaJson = const Value.absent(),
          MessageContentType? type,
          Value<String?> body = const Value.absent(),
          Value<String?> replyToClientKey = const Value.absent(),
          int? createdAtClient,
          Value<int?> serverCreatedAt = const Value.absent(),
          MessageState? state,
          MessageDeleteState? deleteState,
          Value<String?> serverStatus = const Value.absent(),
          Value<String?> reactsJson = const Value.absent(),
          Value<String?> attachmentJson = const Value.absent(),
          Value<String?> replyPreviewJson = const Value.absent(),
          bool? forwarded,
          Value<int?> editedAt = const Value.absent(),
          Value<String?> linkPreviewJson = const Value.absent()}) =>
      Message(
        localId: localId ?? this.localId,
        clientKey: clientKey ?? this.clientKey,
        serverMessageId: serverMessageId.present
            ? serverMessageId.value
            : this.serverMessageId,
        roomId: roomId ?? this.roomId,
        serverSeq: serverSeq.present ? serverSeq.value : this.serverSeq,
        senderId: senderId.present ? senderId.value : this.senderId,
        kind: kind ?? this.kind,
        systemEvent: systemEvent.present ? systemEvent.value : this.systemEvent,
        systemMetaJson:
            systemMetaJson.present ? systemMetaJson.value : this.systemMetaJson,
        type: type ?? this.type,
        body: body.present ? body.value : this.body,
        replyToClientKey: replyToClientKey.present
            ? replyToClientKey.value
            : this.replyToClientKey,
        createdAtClient: createdAtClient ?? this.createdAtClient,
        serverCreatedAt: serverCreatedAt.present
            ? serverCreatedAt.value
            : this.serverCreatedAt,
        state: state ?? this.state,
        deleteState: deleteState ?? this.deleteState,
        serverStatus:
            serverStatus.present ? serverStatus.value : this.serverStatus,
        reactsJson: reactsJson.present ? reactsJson.value : this.reactsJson,
        attachmentJson:
            attachmentJson.present ? attachmentJson.value : this.attachmentJson,
        replyPreviewJson: replyPreviewJson.present
            ? replyPreviewJson.value
            : this.replyPreviewJson,
        forwarded: forwarded ?? this.forwarded,
        editedAt: editedAt.present ? editedAt.value : this.editedAt,
        linkPreviewJson: linkPreviewJson.present
            ? linkPreviewJson.value
            : this.linkPreviewJson,
      );
  Message copyWithCompanion(MessagesCompanion data) {
    return Message(
      localId: data.localId.present ? data.localId.value : this.localId,
      clientKey: data.clientKey.present ? data.clientKey.value : this.clientKey,
      serverMessageId: data.serverMessageId.present
          ? data.serverMessageId.value
          : this.serverMessageId,
      roomId: data.roomId.present ? data.roomId.value : this.roomId,
      serverSeq: data.serverSeq.present ? data.serverSeq.value : this.serverSeq,
      senderId: data.senderId.present ? data.senderId.value : this.senderId,
      kind: data.kind.present ? data.kind.value : this.kind,
      systemEvent:
          data.systemEvent.present ? data.systemEvent.value : this.systemEvent,
      systemMetaJson: data.systemMetaJson.present
          ? data.systemMetaJson.value
          : this.systemMetaJson,
      type: data.type.present ? data.type.value : this.type,
      body: data.body.present ? data.body.value : this.body,
      replyToClientKey: data.replyToClientKey.present
          ? data.replyToClientKey.value
          : this.replyToClientKey,
      createdAtClient: data.createdAtClient.present
          ? data.createdAtClient.value
          : this.createdAtClient,
      serverCreatedAt: data.serverCreatedAt.present
          ? data.serverCreatedAt.value
          : this.serverCreatedAt,
      state: data.state.present ? data.state.value : this.state,
      deleteState:
          data.deleteState.present ? data.deleteState.value : this.deleteState,
      serverStatus: data.serverStatus.present
          ? data.serverStatus.value
          : this.serverStatus,
      reactsJson:
          data.reactsJson.present ? data.reactsJson.value : this.reactsJson,
      attachmentJson: data.attachmentJson.present
          ? data.attachmentJson.value
          : this.attachmentJson,
      replyPreviewJson: data.replyPreviewJson.present
          ? data.replyPreviewJson.value
          : this.replyPreviewJson,
      forwarded: data.forwarded.present ? data.forwarded.value : this.forwarded,
      editedAt: data.editedAt.present ? data.editedAt.value : this.editedAt,
      linkPreviewJson: data.linkPreviewJson.present
          ? data.linkPreviewJson.value
          : this.linkPreviewJson,
    );
  }

  @override
  String toString() {
    return (StringBuffer('Message(')
          ..write('localId: $localId, ')
          ..write('clientKey: $clientKey, ')
          ..write('serverMessageId: $serverMessageId, ')
          ..write('roomId: $roomId, ')
          ..write('serverSeq: $serverSeq, ')
          ..write('senderId: $senderId, ')
          ..write('kind: $kind, ')
          ..write('systemEvent: $systemEvent, ')
          ..write('systemMetaJson: $systemMetaJson, ')
          ..write('type: $type, ')
          ..write('body: $body, ')
          ..write('replyToClientKey: $replyToClientKey, ')
          ..write('createdAtClient: $createdAtClient, ')
          ..write('serverCreatedAt: $serverCreatedAt, ')
          ..write('state: $state, ')
          ..write('deleteState: $deleteState, ')
          ..write('serverStatus: $serverStatus, ')
          ..write('reactsJson: $reactsJson, ')
          ..write('attachmentJson: $attachmentJson, ')
          ..write('replyPreviewJson: $replyPreviewJson, ')
          ..write('forwarded: $forwarded, ')
          ..write('editedAt: $editedAt, ')
          ..write('linkPreviewJson: $linkPreviewJson')
          ..write(')'))
        .toString();
  }

  @override
  int get hashCode => Object.hashAll([
        localId,
        clientKey,
        serverMessageId,
        roomId,
        serverSeq,
        senderId,
        kind,
        systemEvent,
        systemMetaJson,
        type,
        body,
        replyToClientKey,
        createdAtClient,
        serverCreatedAt,
        state,
        deleteState,
        serverStatus,
        reactsJson,
        attachmentJson,
        replyPreviewJson,
        forwarded,
        editedAt,
        linkPreviewJson
      ]);
  @override
  bool operator ==(Object other) =>
      identical(this, other) ||
      (other is Message &&
          other.localId == this.localId &&
          other.clientKey == this.clientKey &&
          other.serverMessageId == this.serverMessageId &&
          other.roomId == this.roomId &&
          other.serverSeq == this.serverSeq &&
          other.senderId == this.senderId &&
          other.kind == this.kind &&
          other.systemEvent == this.systemEvent &&
          other.systemMetaJson == this.systemMetaJson &&
          other.type == this.type &&
          other.body == this.body &&
          other.replyToClientKey == this.replyToClientKey &&
          other.createdAtClient == this.createdAtClient &&
          other.serverCreatedAt == this.serverCreatedAt &&
          other.state == this.state &&
          other.deleteState == this.deleteState &&
          other.serverStatus == this.serverStatus &&
          other.reactsJson == this.reactsJson &&
          other.attachmentJson == this.attachmentJson &&
          other.replyPreviewJson == this.replyPreviewJson &&
          other.forwarded == this.forwarded &&
          other.editedAt == this.editedAt &&
          other.linkPreviewJson == this.linkPreviewJson);
}

class MessagesCompanion extends UpdateCompanion<Message> {
  final Value<int> localId;
  final Value<String> clientKey;
  final Value<int?> serverMessageId;
  final Value<int> roomId;
  final Value<int?> serverSeq;
  final Value<int?> senderId;
  final Value<MessageKind> kind;
  final Value<String?> systemEvent;
  final Value<String?> systemMetaJson;
  final Value<MessageContentType> type;
  final Value<String?> body;
  final Value<String?> replyToClientKey;
  final Value<int> createdAtClient;
  final Value<int?> serverCreatedAt;
  final Value<MessageState> state;
  final Value<MessageDeleteState> deleteState;
  final Value<String?> serverStatus;
  final Value<String?> reactsJson;
  final Value<String?> attachmentJson;
  final Value<String?> replyPreviewJson;
  final Value<bool> forwarded;
  final Value<int?> editedAt;
  final Value<String?> linkPreviewJson;
  const MessagesCompanion({
    this.localId = const Value.absent(),
    this.clientKey = const Value.absent(),
    this.serverMessageId = const Value.absent(),
    this.roomId = const Value.absent(),
    this.serverSeq = const Value.absent(),
    this.senderId = const Value.absent(),
    this.kind = const Value.absent(),
    this.systemEvent = const Value.absent(),
    this.systemMetaJson = const Value.absent(),
    this.type = const Value.absent(),
    this.body = const Value.absent(),
    this.replyToClientKey = const Value.absent(),
    this.createdAtClient = const Value.absent(),
    this.serverCreatedAt = const Value.absent(),
    this.state = const Value.absent(),
    this.deleteState = const Value.absent(),
    this.serverStatus = const Value.absent(),
    this.reactsJson = const Value.absent(),
    this.attachmentJson = const Value.absent(),
    this.replyPreviewJson = const Value.absent(),
    this.forwarded = const Value.absent(),
    this.editedAt = const Value.absent(),
    this.linkPreviewJson = const Value.absent(),
  });
  MessagesCompanion.insert({
    this.localId = const Value.absent(),
    required String clientKey,
    this.serverMessageId = const Value.absent(),
    required int roomId,
    this.serverSeq = const Value.absent(),
    this.senderId = const Value.absent(),
    required MessageKind kind,
    this.systemEvent = const Value.absent(),
    this.systemMetaJson = const Value.absent(),
    required MessageContentType type,
    this.body = const Value.absent(),
    this.replyToClientKey = const Value.absent(),
    required int createdAtClient,
    this.serverCreatedAt = const Value.absent(),
    required MessageState state,
    this.deleteState = const Value.absent(),
    this.serverStatus = const Value.absent(),
    this.reactsJson = const Value.absent(),
    this.attachmentJson = const Value.absent(),
    this.replyPreviewJson = const Value.absent(),
    this.forwarded = const Value.absent(),
    this.editedAt = const Value.absent(),
    this.linkPreviewJson = const Value.absent(),
  })  : clientKey = Value(clientKey),
        roomId = Value(roomId),
        kind = Value(kind),
        type = Value(type),
        createdAtClient = Value(createdAtClient),
        state = Value(state);
  static Insertable<Message> custom({
    Expression<int>? localId,
    Expression<String>? clientKey,
    Expression<int>? serverMessageId,
    Expression<int>? roomId,
    Expression<int>? serverSeq,
    Expression<int>? senderId,
    Expression<int>? kind,
    Expression<String>? systemEvent,
    Expression<String>? systemMetaJson,
    Expression<int>? type,
    Expression<String>? body,
    Expression<String>? replyToClientKey,
    Expression<int>? createdAtClient,
    Expression<int>? serverCreatedAt,
    Expression<int>? state,
    Expression<int>? deleteState,
    Expression<String>? serverStatus,
    Expression<String>? reactsJson,
    Expression<String>? attachmentJson,
    Expression<String>? replyPreviewJson,
    Expression<bool>? forwarded,
    Expression<int>? editedAt,
    Expression<String>? linkPreviewJson,
  }) {
    return RawValuesInsertable({
      if (localId != null) 'local_id': localId,
      if (clientKey != null) 'client_key': clientKey,
      if (serverMessageId != null) 'server_message_id': serverMessageId,
      if (roomId != null) 'room_id': roomId,
      if (serverSeq != null) 'server_seq': serverSeq,
      if (senderId != null) 'sender_id': senderId,
      if (kind != null) 'kind': kind,
      if (systemEvent != null) 'system_event': systemEvent,
      if (systemMetaJson != null) 'system_meta_json': systemMetaJson,
      if (type != null) 'type': type,
      if (body != null) 'body': body,
      if (replyToClientKey != null) 'reply_to_client_key': replyToClientKey,
      if (createdAtClient != null) 'created_at_client': createdAtClient,
      if (serverCreatedAt != null) 'server_created_at': serverCreatedAt,
      if (state != null) 'state': state,
      if (deleteState != null) 'delete_state': deleteState,
      if (serverStatus != null) 'server_status': serverStatus,
      if (reactsJson != null) 'reacts_json': reactsJson,
      if (attachmentJson != null) 'attachment_json': attachmentJson,
      if (replyPreviewJson != null) 'reply_preview_json': replyPreviewJson,
      if (forwarded != null) 'forwarded': forwarded,
      if (editedAt != null) 'edited_at': editedAt,
      if (linkPreviewJson != null) 'link_preview_json': linkPreviewJson,
    });
  }

  MessagesCompanion copyWith(
      {Value<int>? localId,
      Value<String>? clientKey,
      Value<int?>? serverMessageId,
      Value<int>? roomId,
      Value<int?>? serverSeq,
      Value<int?>? senderId,
      Value<MessageKind>? kind,
      Value<String?>? systemEvent,
      Value<String?>? systemMetaJson,
      Value<MessageContentType>? type,
      Value<String?>? body,
      Value<String?>? replyToClientKey,
      Value<int>? createdAtClient,
      Value<int?>? serverCreatedAt,
      Value<MessageState>? state,
      Value<MessageDeleteState>? deleteState,
      Value<String?>? serverStatus,
      Value<String?>? reactsJson,
      Value<String?>? attachmentJson,
      Value<String?>? replyPreviewJson,
      Value<bool>? forwarded,
      Value<int?>? editedAt,
      Value<String?>? linkPreviewJson}) {
    return MessagesCompanion(
      localId: localId ?? this.localId,
      clientKey: clientKey ?? this.clientKey,
      serverMessageId: serverMessageId ?? this.serverMessageId,
      roomId: roomId ?? this.roomId,
      serverSeq: serverSeq ?? this.serverSeq,
      senderId: senderId ?? this.senderId,
      kind: kind ?? this.kind,
      systemEvent: systemEvent ?? this.systemEvent,
      systemMetaJson: systemMetaJson ?? this.systemMetaJson,
      type: type ?? this.type,
      body: body ?? this.body,
      replyToClientKey: replyToClientKey ?? this.replyToClientKey,
      createdAtClient: createdAtClient ?? this.createdAtClient,
      serverCreatedAt: serverCreatedAt ?? this.serverCreatedAt,
      state: state ?? this.state,
      deleteState: deleteState ?? this.deleteState,
      serverStatus: serverStatus ?? this.serverStatus,
      reactsJson: reactsJson ?? this.reactsJson,
      attachmentJson: attachmentJson ?? this.attachmentJson,
      replyPreviewJson: replyPreviewJson ?? this.replyPreviewJson,
      forwarded: forwarded ?? this.forwarded,
      editedAt: editedAt ?? this.editedAt,
      linkPreviewJson: linkPreviewJson ?? this.linkPreviewJson,
    );
  }

  @override
  Map<String, Expression> toColumns(bool nullToAbsent) {
    final map = <String, Expression>{};
    if (localId.present) {
      map['local_id'] = Variable<int>(localId.value);
    }
    if (clientKey.present) {
      map['client_key'] = Variable<String>(clientKey.value);
    }
    if (serverMessageId.present) {
      map['server_message_id'] = Variable<int>(serverMessageId.value);
    }
    if (roomId.present) {
      map['room_id'] = Variable<int>(roomId.value);
    }
    if (serverSeq.present) {
      map['server_seq'] = Variable<int>(serverSeq.value);
    }
    if (senderId.present) {
      map['sender_id'] = Variable<int>(senderId.value);
    }
    if (kind.present) {
      map['kind'] =
          Variable<int>($MessagesTable.$converterkind.toSql(kind.value));
    }
    if (systemEvent.present) {
      map['system_event'] = Variable<String>(systemEvent.value);
    }
    if (systemMetaJson.present) {
      map['system_meta_json'] = Variable<String>(systemMetaJson.value);
    }
    if (type.present) {
      map['type'] =
          Variable<int>($MessagesTable.$convertertype.toSql(type.value));
    }
    if (body.present) {
      map['body'] = Variable<String>(body.value);
    }
    if (replyToClientKey.present) {
      map['reply_to_client_key'] = Variable<String>(replyToClientKey.value);
    }
    if (createdAtClient.present) {
      map['created_at_client'] = Variable<int>(createdAtClient.value);
    }
    if (serverCreatedAt.present) {
      map['server_created_at'] = Variable<int>(serverCreatedAt.value);
    }
    if (state.present) {
      map['state'] =
          Variable<int>($MessagesTable.$converterstate.toSql(state.value));
    }
    if (deleteState.present) {
      map['delete_state'] = Variable<int>(
          $MessagesTable.$converterdeleteState.toSql(deleteState.value));
    }
    if (serverStatus.present) {
      map['server_status'] = Variable<String>(serverStatus.value);
    }
    if (reactsJson.present) {
      map['reacts_json'] = Variable<String>(reactsJson.value);
    }
    if (attachmentJson.present) {
      map['attachment_json'] = Variable<String>(attachmentJson.value);
    }
    if (replyPreviewJson.present) {
      map['reply_preview_json'] = Variable<String>(replyPreviewJson.value);
    }
    if (forwarded.present) {
      map['forwarded'] = Variable<bool>(forwarded.value);
    }
    if (editedAt.present) {
      map['edited_at'] = Variable<int>(editedAt.value);
    }
    if (linkPreviewJson.present) {
      map['link_preview_json'] = Variable<String>(linkPreviewJson.value);
    }
    return map;
  }

  @override
  String toString() {
    return (StringBuffer('MessagesCompanion(')
          ..write('localId: $localId, ')
          ..write('clientKey: $clientKey, ')
          ..write('serverMessageId: $serverMessageId, ')
          ..write('roomId: $roomId, ')
          ..write('serverSeq: $serverSeq, ')
          ..write('senderId: $senderId, ')
          ..write('kind: $kind, ')
          ..write('systemEvent: $systemEvent, ')
          ..write('systemMetaJson: $systemMetaJson, ')
          ..write('type: $type, ')
          ..write('body: $body, ')
          ..write('replyToClientKey: $replyToClientKey, ')
          ..write('createdAtClient: $createdAtClient, ')
          ..write('serverCreatedAt: $serverCreatedAt, ')
          ..write('state: $state, ')
          ..write('deleteState: $deleteState, ')
          ..write('serverStatus: $serverStatus, ')
          ..write('reactsJson: $reactsJson, ')
          ..write('attachmentJson: $attachmentJson, ')
          ..write('replyPreviewJson: $replyPreviewJson, ')
          ..write('forwarded: $forwarded, ')
          ..write('editedAt: $editedAt, ')
          ..write('linkPreviewJson: $linkPreviewJson')
          ..write(')'))
        .toString();
  }
}

class $OutboxTable extends Outbox with TableInfo<$OutboxTable, OutboxData> {
  @override
  final GeneratedDatabase attachedDatabase;
  final String? _alias;
  $OutboxTable(this.attachedDatabase, [this._alias]);
  static const VerificationMeta _localIdMeta =
      const VerificationMeta('localId');
  @override
  late final GeneratedColumn<int> localId = GeneratedColumn<int>(
      'local_id', aliasedName, false,
      hasAutoIncrement: true,
      type: DriftSqlType.int,
      requiredDuringInsert: false,
      defaultConstraints:
          GeneratedColumn.constraintIsAlways('PRIMARY KEY AUTOINCREMENT'));
  static const VerificationMeta _opTypeMeta = const VerificationMeta('opType');
  @override
  late final GeneratedColumnWithTypeConverter<OutboxOpType, int> opType =
      GeneratedColumn<int>('op_type', aliasedName, false,
              type: DriftSqlType.int, requiredDuringInsert: true)
          .withConverter<OutboxOpType>($OutboxTable.$converteropType);
  static const VerificationMeta _clientKeyMeta =
      const VerificationMeta('clientKey');
  @override
  late final GeneratedColumn<String> clientKey = GeneratedColumn<String>(
      'client_key', aliasedName, false,
      type: DriftSqlType.string, requiredDuringInsert: true);
  static const VerificationMeta _roomIdMeta = const VerificationMeta('roomId');
  @override
  late final GeneratedColumn<int> roomId = GeneratedColumn<int>(
      'room_id', aliasedName, false,
      type: DriftSqlType.int, requiredDuringInsert: true);
  static const VerificationMeta _payloadJsonMeta =
      const VerificationMeta('payloadJson');
  @override
  late final GeneratedColumn<String> payloadJson = GeneratedColumn<String>(
      'payload_json', aliasedName, false,
      type: DriftSqlType.string, requiredDuringInsert: true);
  static const VerificationMeta _mediaLocalRefMeta =
      const VerificationMeta('mediaLocalRef');
  @override
  late final GeneratedColumn<String> mediaLocalRef = GeneratedColumn<String>(
      'media_local_ref', aliasedName, true,
      type: DriftSqlType.string, requiredDuringInsert: false);
  static const VerificationMeta _attemptsMeta =
      const VerificationMeta('attempts');
  @override
  late final GeneratedColumn<int> attempts = GeneratedColumn<int>(
      'attempts', aliasedName, false,
      type: DriftSqlType.int,
      requiredDuringInsert: false,
      defaultValue: const Constant(0));
  static const VerificationMeta _nextRetryAtMeta =
      const VerificationMeta('nextRetryAt');
  @override
  late final GeneratedColumn<int> nextRetryAt = GeneratedColumn<int>(
      'next_retry_at', aliasedName, true,
      type: DriftSqlType.int, requiredDuringInsert: false);
  static const VerificationMeta _lastErrorMeta =
      const VerificationMeta('lastError');
  @override
  late final GeneratedColumn<String> lastError = GeneratedColumn<String>(
      'last_error', aliasedName, true,
      type: DriftSqlType.string, requiredDuringInsert: false);
  static const VerificationMeta _createdAtMeta =
      const VerificationMeta('createdAt');
  @override
  late final GeneratedColumn<int> createdAt = GeneratedColumn<int>(
      'created_at', aliasedName, false,
      type: DriftSqlType.int, requiredDuringInsert: true);
  @override
  List<GeneratedColumn> get $columns => [
        localId,
        opType,
        clientKey,
        roomId,
        payloadJson,
        mediaLocalRef,
        attempts,
        nextRetryAt,
        lastError,
        createdAt
      ];
  @override
  String get aliasedName => _alias ?? actualTableName;
  @override
  String get actualTableName => $name;
  static const String $name = 'outbox';
  @override
  VerificationContext validateIntegrity(Insertable<OutboxData> instance,
      {bool isInserting = false}) {
    final context = VerificationContext();
    final data = instance.toColumns(true);
    if (data.containsKey('local_id')) {
      context.handle(_localIdMeta,
          localId.isAcceptableOrUnknown(data['local_id']!, _localIdMeta));
    }
    context.handle(_opTypeMeta, const VerificationResult.success());
    if (data.containsKey('client_key')) {
      context.handle(_clientKeyMeta,
          clientKey.isAcceptableOrUnknown(data['client_key']!, _clientKeyMeta));
    } else if (isInserting) {
      context.missing(_clientKeyMeta);
    }
    if (data.containsKey('room_id')) {
      context.handle(_roomIdMeta,
          roomId.isAcceptableOrUnknown(data['room_id']!, _roomIdMeta));
    } else if (isInserting) {
      context.missing(_roomIdMeta);
    }
    if (data.containsKey('payload_json')) {
      context.handle(
          _payloadJsonMeta,
          payloadJson.isAcceptableOrUnknown(
              data['payload_json']!, _payloadJsonMeta));
    } else if (isInserting) {
      context.missing(_payloadJsonMeta);
    }
    if (data.containsKey('media_local_ref')) {
      context.handle(
          _mediaLocalRefMeta,
          mediaLocalRef.isAcceptableOrUnknown(
              data['media_local_ref']!, _mediaLocalRefMeta));
    }
    if (data.containsKey('attempts')) {
      context.handle(_attemptsMeta,
          attempts.isAcceptableOrUnknown(data['attempts']!, _attemptsMeta));
    }
    if (data.containsKey('next_retry_at')) {
      context.handle(
          _nextRetryAtMeta,
          nextRetryAt.isAcceptableOrUnknown(
              data['next_retry_at']!, _nextRetryAtMeta));
    }
    if (data.containsKey('last_error')) {
      context.handle(_lastErrorMeta,
          lastError.isAcceptableOrUnknown(data['last_error']!, _lastErrorMeta));
    }
    if (data.containsKey('created_at')) {
      context.handle(_createdAtMeta,
          createdAt.isAcceptableOrUnknown(data['created_at']!, _createdAtMeta));
    } else if (isInserting) {
      context.missing(_createdAtMeta);
    }
    return context;
  }

  @override
  Set<GeneratedColumn> get $primaryKey => {localId};
  @override
  OutboxData map(Map<String, dynamic> data, {String? tablePrefix}) {
    final effectivePrefix = tablePrefix != null ? '$tablePrefix.' : '';
    return OutboxData(
      localId: attachedDatabase.typeMapping
          .read(DriftSqlType.int, data['${effectivePrefix}local_id'])!,
      opType: $OutboxTable.$converteropType.fromSql(attachedDatabase.typeMapping
          .read(DriftSqlType.int, data['${effectivePrefix}op_type'])!),
      clientKey: attachedDatabase.typeMapping
          .read(DriftSqlType.string, data['${effectivePrefix}client_key'])!,
      roomId: attachedDatabase.typeMapping
          .read(DriftSqlType.int, data['${effectivePrefix}room_id'])!,
      payloadJson: attachedDatabase.typeMapping
          .read(DriftSqlType.string, data['${effectivePrefix}payload_json'])!,
      mediaLocalRef: attachedDatabase.typeMapping
          .read(DriftSqlType.string, data['${effectivePrefix}media_local_ref']),
      attempts: attachedDatabase.typeMapping
          .read(DriftSqlType.int, data['${effectivePrefix}attempts'])!,
      nextRetryAt: attachedDatabase.typeMapping
          .read(DriftSqlType.int, data['${effectivePrefix}next_retry_at']),
      lastError: attachedDatabase.typeMapping
          .read(DriftSqlType.string, data['${effectivePrefix}last_error']),
      createdAt: attachedDatabase.typeMapping
          .read(DriftSqlType.int, data['${effectivePrefix}created_at'])!,
    );
  }

  @override
  $OutboxTable createAlias(String alias) {
    return $OutboxTable(attachedDatabase, alias);
  }

  static JsonTypeConverter2<OutboxOpType, int, int> $converteropType =
      const EnumIndexConverter<OutboxOpType>(OutboxOpType.values);
}

class OutboxData extends DataClass implements Insertable<OutboxData> {
  final int localId;
  final OutboxOpType opType;
  final String clientKey;
  final int roomId;
  final String payloadJson;
  final String? mediaLocalRef;
  final int attempts;
  final int? nextRetryAt;
  final String? lastError;
  final int createdAt;
  const OutboxData(
      {required this.localId,
      required this.opType,
      required this.clientKey,
      required this.roomId,
      required this.payloadJson,
      this.mediaLocalRef,
      required this.attempts,
      this.nextRetryAt,
      this.lastError,
      required this.createdAt});
  @override
  Map<String, Expression> toColumns(bool nullToAbsent) {
    final map = <String, Expression>{};
    map['local_id'] = Variable<int>(localId);
    {
      map['op_type'] =
          Variable<int>($OutboxTable.$converteropType.toSql(opType));
    }
    map['client_key'] = Variable<String>(clientKey);
    map['room_id'] = Variable<int>(roomId);
    map['payload_json'] = Variable<String>(payloadJson);
    if (!nullToAbsent || mediaLocalRef != null) {
      map['media_local_ref'] = Variable<String>(mediaLocalRef);
    }
    map['attempts'] = Variable<int>(attempts);
    if (!nullToAbsent || nextRetryAt != null) {
      map['next_retry_at'] = Variable<int>(nextRetryAt);
    }
    if (!nullToAbsent || lastError != null) {
      map['last_error'] = Variable<String>(lastError);
    }
    map['created_at'] = Variable<int>(createdAt);
    return map;
  }

  OutboxCompanion toCompanion(bool nullToAbsent) {
    return OutboxCompanion(
      localId: Value(localId),
      opType: Value(opType),
      clientKey: Value(clientKey),
      roomId: Value(roomId),
      payloadJson: Value(payloadJson),
      mediaLocalRef: mediaLocalRef == null && nullToAbsent
          ? const Value.absent()
          : Value(mediaLocalRef),
      attempts: Value(attempts),
      nextRetryAt: nextRetryAt == null && nullToAbsent
          ? const Value.absent()
          : Value(nextRetryAt),
      lastError: lastError == null && nullToAbsent
          ? const Value.absent()
          : Value(lastError),
      createdAt: Value(createdAt),
    );
  }

  factory OutboxData.fromJson(Map<String, dynamic> json,
      {ValueSerializer? serializer}) {
    serializer ??= driftRuntimeOptions.defaultSerializer;
    return OutboxData(
      localId: serializer.fromJson<int>(json['localId']),
      opType: $OutboxTable.$converteropType
          .fromJson(serializer.fromJson<int>(json['opType'])),
      clientKey: serializer.fromJson<String>(json['clientKey']),
      roomId: serializer.fromJson<int>(json['roomId']),
      payloadJson: serializer.fromJson<String>(json['payloadJson']),
      mediaLocalRef: serializer.fromJson<String?>(json['mediaLocalRef']),
      attempts: serializer.fromJson<int>(json['attempts']),
      nextRetryAt: serializer.fromJson<int?>(json['nextRetryAt']),
      lastError: serializer.fromJson<String?>(json['lastError']),
      createdAt: serializer.fromJson<int>(json['createdAt']),
    );
  }
  @override
  Map<String, dynamic> toJson({ValueSerializer? serializer}) {
    serializer ??= driftRuntimeOptions.defaultSerializer;
    return <String, dynamic>{
      'localId': serializer.toJson<int>(localId),
      'opType':
          serializer.toJson<int>($OutboxTable.$converteropType.toJson(opType)),
      'clientKey': serializer.toJson<String>(clientKey),
      'roomId': serializer.toJson<int>(roomId),
      'payloadJson': serializer.toJson<String>(payloadJson),
      'mediaLocalRef': serializer.toJson<String?>(mediaLocalRef),
      'attempts': serializer.toJson<int>(attempts),
      'nextRetryAt': serializer.toJson<int?>(nextRetryAt),
      'lastError': serializer.toJson<String?>(lastError),
      'createdAt': serializer.toJson<int>(createdAt),
    };
  }

  OutboxData copyWith(
          {int? localId,
          OutboxOpType? opType,
          String? clientKey,
          int? roomId,
          String? payloadJson,
          Value<String?> mediaLocalRef = const Value.absent(),
          int? attempts,
          Value<int?> nextRetryAt = const Value.absent(),
          Value<String?> lastError = const Value.absent(),
          int? createdAt}) =>
      OutboxData(
        localId: localId ?? this.localId,
        opType: opType ?? this.opType,
        clientKey: clientKey ?? this.clientKey,
        roomId: roomId ?? this.roomId,
        payloadJson: payloadJson ?? this.payloadJson,
        mediaLocalRef:
            mediaLocalRef.present ? mediaLocalRef.value : this.mediaLocalRef,
        attempts: attempts ?? this.attempts,
        nextRetryAt: nextRetryAt.present ? nextRetryAt.value : this.nextRetryAt,
        lastError: lastError.present ? lastError.value : this.lastError,
        createdAt: createdAt ?? this.createdAt,
      );
  OutboxData copyWithCompanion(OutboxCompanion data) {
    return OutboxData(
      localId: data.localId.present ? data.localId.value : this.localId,
      opType: data.opType.present ? data.opType.value : this.opType,
      clientKey: data.clientKey.present ? data.clientKey.value : this.clientKey,
      roomId: data.roomId.present ? data.roomId.value : this.roomId,
      payloadJson:
          data.payloadJson.present ? data.payloadJson.value : this.payloadJson,
      mediaLocalRef: data.mediaLocalRef.present
          ? data.mediaLocalRef.value
          : this.mediaLocalRef,
      attempts: data.attempts.present ? data.attempts.value : this.attempts,
      nextRetryAt:
          data.nextRetryAt.present ? data.nextRetryAt.value : this.nextRetryAt,
      lastError: data.lastError.present ? data.lastError.value : this.lastError,
      createdAt: data.createdAt.present ? data.createdAt.value : this.createdAt,
    );
  }

  @override
  String toString() {
    return (StringBuffer('OutboxData(')
          ..write('localId: $localId, ')
          ..write('opType: $opType, ')
          ..write('clientKey: $clientKey, ')
          ..write('roomId: $roomId, ')
          ..write('payloadJson: $payloadJson, ')
          ..write('mediaLocalRef: $mediaLocalRef, ')
          ..write('attempts: $attempts, ')
          ..write('nextRetryAt: $nextRetryAt, ')
          ..write('lastError: $lastError, ')
          ..write('createdAt: $createdAt')
          ..write(')'))
        .toString();
  }

  @override
  int get hashCode => Object.hash(localId, opType, clientKey, roomId,
      payloadJson, mediaLocalRef, attempts, nextRetryAt, lastError, createdAt);
  @override
  bool operator ==(Object other) =>
      identical(this, other) ||
      (other is OutboxData &&
          other.localId == this.localId &&
          other.opType == this.opType &&
          other.clientKey == this.clientKey &&
          other.roomId == this.roomId &&
          other.payloadJson == this.payloadJson &&
          other.mediaLocalRef == this.mediaLocalRef &&
          other.attempts == this.attempts &&
          other.nextRetryAt == this.nextRetryAt &&
          other.lastError == this.lastError &&
          other.createdAt == this.createdAt);
}

class OutboxCompanion extends UpdateCompanion<OutboxData> {
  final Value<int> localId;
  final Value<OutboxOpType> opType;
  final Value<String> clientKey;
  final Value<int> roomId;
  final Value<String> payloadJson;
  final Value<String?> mediaLocalRef;
  final Value<int> attempts;
  final Value<int?> nextRetryAt;
  final Value<String?> lastError;
  final Value<int> createdAt;
  const OutboxCompanion({
    this.localId = const Value.absent(),
    this.opType = const Value.absent(),
    this.clientKey = const Value.absent(),
    this.roomId = const Value.absent(),
    this.payloadJson = const Value.absent(),
    this.mediaLocalRef = const Value.absent(),
    this.attempts = const Value.absent(),
    this.nextRetryAt = const Value.absent(),
    this.lastError = const Value.absent(),
    this.createdAt = const Value.absent(),
  });
  OutboxCompanion.insert({
    this.localId = const Value.absent(),
    required OutboxOpType opType,
    required String clientKey,
    required int roomId,
    required String payloadJson,
    this.mediaLocalRef = const Value.absent(),
    this.attempts = const Value.absent(),
    this.nextRetryAt = const Value.absent(),
    this.lastError = const Value.absent(),
    required int createdAt,
  })  : opType = Value(opType),
        clientKey = Value(clientKey),
        roomId = Value(roomId),
        payloadJson = Value(payloadJson),
        createdAt = Value(createdAt);
  static Insertable<OutboxData> custom({
    Expression<int>? localId,
    Expression<int>? opType,
    Expression<String>? clientKey,
    Expression<int>? roomId,
    Expression<String>? payloadJson,
    Expression<String>? mediaLocalRef,
    Expression<int>? attempts,
    Expression<int>? nextRetryAt,
    Expression<String>? lastError,
    Expression<int>? createdAt,
  }) {
    return RawValuesInsertable({
      if (localId != null) 'local_id': localId,
      if (opType != null) 'op_type': opType,
      if (clientKey != null) 'client_key': clientKey,
      if (roomId != null) 'room_id': roomId,
      if (payloadJson != null) 'payload_json': payloadJson,
      if (mediaLocalRef != null) 'media_local_ref': mediaLocalRef,
      if (attempts != null) 'attempts': attempts,
      if (nextRetryAt != null) 'next_retry_at': nextRetryAt,
      if (lastError != null) 'last_error': lastError,
      if (createdAt != null) 'created_at': createdAt,
    });
  }

  OutboxCompanion copyWith(
      {Value<int>? localId,
      Value<OutboxOpType>? opType,
      Value<String>? clientKey,
      Value<int>? roomId,
      Value<String>? payloadJson,
      Value<String?>? mediaLocalRef,
      Value<int>? attempts,
      Value<int?>? nextRetryAt,
      Value<String?>? lastError,
      Value<int>? createdAt}) {
    return OutboxCompanion(
      localId: localId ?? this.localId,
      opType: opType ?? this.opType,
      clientKey: clientKey ?? this.clientKey,
      roomId: roomId ?? this.roomId,
      payloadJson: payloadJson ?? this.payloadJson,
      mediaLocalRef: mediaLocalRef ?? this.mediaLocalRef,
      attempts: attempts ?? this.attempts,
      nextRetryAt: nextRetryAt ?? this.nextRetryAt,
      lastError: lastError ?? this.lastError,
      createdAt: createdAt ?? this.createdAt,
    );
  }

  @override
  Map<String, Expression> toColumns(bool nullToAbsent) {
    final map = <String, Expression>{};
    if (localId.present) {
      map['local_id'] = Variable<int>(localId.value);
    }
    if (opType.present) {
      map['op_type'] =
          Variable<int>($OutboxTable.$converteropType.toSql(opType.value));
    }
    if (clientKey.present) {
      map['client_key'] = Variable<String>(clientKey.value);
    }
    if (roomId.present) {
      map['room_id'] = Variable<int>(roomId.value);
    }
    if (payloadJson.present) {
      map['payload_json'] = Variable<String>(payloadJson.value);
    }
    if (mediaLocalRef.present) {
      map['media_local_ref'] = Variable<String>(mediaLocalRef.value);
    }
    if (attempts.present) {
      map['attempts'] = Variable<int>(attempts.value);
    }
    if (nextRetryAt.present) {
      map['next_retry_at'] = Variable<int>(nextRetryAt.value);
    }
    if (lastError.present) {
      map['last_error'] = Variable<String>(lastError.value);
    }
    if (createdAt.present) {
      map['created_at'] = Variable<int>(createdAt.value);
    }
    return map;
  }

  @override
  String toString() {
    return (StringBuffer('OutboxCompanion(')
          ..write('localId: $localId, ')
          ..write('opType: $opType, ')
          ..write('clientKey: $clientKey, ')
          ..write('roomId: $roomId, ')
          ..write('payloadJson: $payloadJson, ')
          ..write('mediaLocalRef: $mediaLocalRef, ')
          ..write('attempts: $attempts, ')
          ..write('nextRetryAt: $nextRetryAt, ')
          ..write('lastError: $lastError, ')
          ..write('createdAt: $createdAt')
          ..write(')'))
        .toString();
  }
}

class $MediaUploadsTable extends MediaUploads
    with TableInfo<$MediaUploadsTable, MediaUpload> {
  @override
  final GeneratedDatabase attachedDatabase;
  final String? _alias;
  $MediaUploadsTable(this.attachedDatabase, [this._alias]);
  static const VerificationMeta _clientKeyMeta =
      const VerificationMeta('clientKey');
  @override
  late final GeneratedColumn<String> clientKey = GeneratedColumn<String>(
      'client_key', aliasedName, false,
      type: DriftSqlType.string, requiredDuringInsert: true);
  static const VerificationMeta _localPathMeta =
      const VerificationMeta('localPath');
  @override
  late final GeneratedColumn<String> localPath = GeneratedColumn<String>(
      'local_path', aliasedName, false,
      type: DriftSqlType.string, requiredDuringInsert: true);
  static const VerificationMeta _remoteUrlMeta =
      const VerificationMeta('remoteUrl');
  @override
  late final GeneratedColumn<String> remoteUrl = GeneratedColumn<String>(
      'remote_url', aliasedName, true,
      type: DriftSqlType.string, requiredDuringInsert: false);
  static const VerificationMeta _thumbLocalPathMeta =
      const VerificationMeta('thumbLocalPath');
  @override
  late final GeneratedColumn<String> thumbLocalPath = GeneratedColumn<String>(
      'thumb_local_path', aliasedName, true,
      type: DriftSqlType.string, requiredDuringInsert: false);
  static const VerificationMeta _thumbRemoteUrlMeta =
      const VerificationMeta('thumbRemoteUrl');
  @override
  late final GeneratedColumn<String> thumbRemoteUrl = GeneratedColumn<String>(
      'thumb_remote_url', aliasedName, true,
      type: DriftSqlType.string, requiredDuringInsert: false);
  static const VerificationMeta _uploadStateMeta =
      const VerificationMeta('uploadState');
  @override
  late final GeneratedColumnWithTypeConverter<MediaUploadState, int>
      uploadState = GeneratedColumn<int>('upload_state', aliasedName, false,
              type: DriftSqlType.int, requiredDuringInsert: true)
          .withConverter<MediaUploadState>(
              $MediaUploadsTable.$converteruploadState);
  static const VerificationMeta _bytesSentMeta =
      const VerificationMeta('bytesSent');
  @override
  late final GeneratedColumn<int> bytesSent = GeneratedColumn<int>(
      'bytes_sent', aliasedName, false,
      type: DriftSqlType.int,
      requiredDuringInsert: false,
      defaultValue: const Constant(0));
  @override
  List<GeneratedColumn> get $columns => [
        clientKey,
        localPath,
        remoteUrl,
        thumbLocalPath,
        thumbRemoteUrl,
        uploadState,
        bytesSent
      ];
  @override
  String get aliasedName => _alias ?? actualTableName;
  @override
  String get actualTableName => $name;
  static const String $name = 'media_uploads';
  @override
  VerificationContext validateIntegrity(Insertable<MediaUpload> instance,
      {bool isInserting = false}) {
    final context = VerificationContext();
    final data = instance.toColumns(true);
    if (data.containsKey('client_key')) {
      context.handle(_clientKeyMeta,
          clientKey.isAcceptableOrUnknown(data['client_key']!, _clientKeyMeta));
    } else if (isInserting) {
      context.missing(_clientKeyMeta);
    }
    if (data.containsKey('local_path')) {
      context.handle(_localPathMeta,
          localPath.isAcceptableOrUnknown(data['local_path']!, _localPathMeta));
    } else if (isInserting) {
      context.missing(_localPathMeta);
    }
    if (data.containsKey('remote_url')) {
      context.handle(_remoteUrlMeta,
          remoteUrl.isAcceptableOrUnknown(data['remote_url']!, _remoteUrlMeta));
    }
    if (data.containsKey('thumb_local_path')) {
      context.handle(
          _thumbLocalPathMeta,
          thumbLocalPath.isAcceptableOrUnknown(
              data['thumb_local_path']!, _thumbLocalPathMeta));
    }
    if (data.containsKey('thumb_remote_url')) {
      context.handle(
          _thumbRemoteUrlMeta,
          thumbRemoteUrl.isAcceptableOrUnknown(
              data['thumb_remote_url']!, _thumbRemoteUrlMeta));
    }
    context.handle(_uploadStateMeta, const VerificationResult.success());
    if (data.containsKey('bytes_sent')) {
      context.handle(_bytesSentMeta,
          bytesSent.isAcceptableOrUnknown(data['bytes_sent']!, _bytesSentMeta));
    }
    return context;
  }

  @override
  Set<GeneratedColumn> get $primaryKey => {clientKey};
  @override
  MediaUpload map(Map<String, dynamic> data, {String? tablePrefix}) {
    final effectivePrefix = tablePrefix != null ? '$tablePrefix.' : '';
    return MediaUpload(
      clientKey: attachedDatabase.typeMapping
          .read(DriftSqlType.string, data['${effectivePrefix}client_key'])!,
      localPath: attachedDatabase.typeMapping
          .read(DriftSqlType.string, data['${effectivePrefix}local_path'])!,
      remoteUrl: attachedDatabase.typeMapping
          .read(DriftSqlType.string, data['${effectivePrefix}remote_url']),
      thumbLocalPath: attachedDatabase.typeMapping.read(
          DriftSqlType.string, data['${effectivePrefix}thumb_local_path']),
      thumbRemoteUrl: attachedDatabase.typeMapping.read(
          DriftSqlType.string, data['${effectivePrefix}thumb_remote_url']),
      uploadState: $MediaUploadsTable.$converteruploadState.fromSql(
          attachedDatabase.typeMapping
              .read(DriftSqlType.int, data['${effectivePrefix}upload_state'])!),
      bytesSent: attachedDatabase.typeMapping
          .read(DriftSqlType.int, data['${effectivePrefix}bytes_sent'])!,
    );
  }

  @override
  $MediaUploadsTable createAlias(String alias) {
    return $MediaUploadsTable(attachedDatabase, alias);
  }

  static JsonTypeConverter2<MediaUploadState, int, int> $converteruploadState =
      const EnumIndexConverter<MediaUploadState>(MediaUploadState.values);
}

class MediaUpload extends DataClass implements Insertable<MediaUpload> {
  final String clientKey;
  final String localPath;
  final String? remoteUrl;
  final String? thumbLocalPath;
  final String? thumbRemoteUrl;
  final MediaUploadState uploadState;
  final int bytesSent;
  const MediaUpload(
      {required this.clientKey,
      required this.localPath,
      this.remoteUrl,
      this.thumbLocalPath,
      this.thumbRemoteUrl,
      required this.uploadState,
      required this.bytesSent});
  @override
  Map<String, Expression> toColumns(bool nullToAbsent) {
    final map = <String, Expression>{};
    map['client_key'] = Variable<String>(clientKey);
    map['local_path'] = Variable<String>(localPath);
    if (!nullToAbsent || remoteUrl != null) {
      map['remote_url'] = Variable<String>(remoteUrl);
    }
    if (!nullToAbsent || thumbLocalPath != null) {
      map['thumb_local_path'] = Variable<String>(thumbLocalPath);
    }
    if (!nullToAbsent || thumbRemoteUrl != null) {
      map['thumb_remote_url'] = Variable<String>(thumbRemoteUrl);
    }
    {
      map['upload_state'] = Variable<int>(
          $MediaUploadsTable.$converteruploadState.toSql(uploadState));
    }
    map['bytes_sent'] = Variable<int>(bytesSent);
    return map;
  }

  MediaUploadsCompanion toCompanion(bool nullToAbsent) {
    return MediaUploadsCompanion(
      clientKey: Value(clientKey),
      localPath: Value(localPath),
      remoteUrl: remoteUrl == null && nullToAbsent
          ? const Value.absent()
          : Value(remoteUrl),
      thumbLocalPath: thumbLocalPath == null && nullToAbsent
          ? const Value.absent()
          : Value(thumbLocalPath),
      thumbRemoteUrl: thumbRemoteUrl == null && nullToAbsent
          ? const Value.absent()
          : Value(thumbRemoteUrl),
      uploadState: Value(uploadState),
      bytesSent: Value(bytesSent),
    );
  }

  factory MediaUpload.fromJson(Map<String, dynamic> json,
      {ValueSerializer? serializer}) {
    serializer ??= driftRuntimeOptions.defaultSerializer;
    return MediaUpload(
      clientKey: serializer.fromJson<String>(json['clientKey']),
      localPath: serializer.fromJson<String>(json['localPath']),
      remoteUrl: serializer.fromJson<String?>(json['remoteUrl']),
      thumbLocalPath: serializer.fromJson<String?>(json['thumbLocalPath']),
      thumbRemoteUrl: serializer.fromJson<String?>(json['thumbRemoteUrl']),
      uploadState: $MediaUploadsTable.$converteruploadState
          .fromJson(serializer.fromJson<int>(json['uploadState'])),
      bytesSent: serializer.fromJson<int>(json['bytesSent']),
    );
  }
  @override
  Map<String, dynamic> toJson({ValueSerializer? serializer}) {
    serializer ??= driftRuntimeOptions.defaultSerializer;
    return <String, dynamic>{
      'clientKey': serializer.toJson<String>(clientKey),
      'localPath': serializer.toJson<String>(localPath),
      'remoteUrl': serializer.toJson<String?>(remoteUrl),
      'thumbLocalPath': serializer.toJson<String?>(thumbLocalPath),
      'thumbRemoteUrl': serializer.toJson<String?>(thumbRemoteUrl),
      'uploadState': serializer.toJson<int>(
          $MediaUploadsTable.$converteruploadState.toJson(uploadState)),
      'bytesSent': serializer.toJson<int>(bytesSent),
    };
  }

  MediaUpload copyWith(
          {String? clientKey,
          String? localPath,
          Value<String?> remoteUrl = const Value.absent(),
          Value<String?> thumbLocalPath = const Value.absent(),
          Value<String?> thumbRemoteUrl = const Value.absent(),
          MediaUploadState? uploadState,
          int? bytesSent}) =>
      MediaUpload(
        clientKey: clientKey ?? this.clientKey,
        localPath: localPath ?? this.localPath,
        remoteUrl: remoteUrl.present ? remoteUrl.value : this.remoteUrl,
        thumbLocalPath:
            thumbLocalPath.present ? thumbLocalPath.value : this.thumbLocalPath,
        thumbRemoteUrl:
            thumbRemoteUrl.present ? thumbRemoteUrl.value : this.thumbRemoteUrl,
        uploadState: uploadState ?? this.uploadState,
        bytesSent: bytesSent ?? this.bytesSent,
      );
  MediaUpload copyWithCompanion(MediaUploadsCompanion data) {
    return MediaUpload(
      clientKey: data.clientKey.present ? data.clientKey.value : this.clientKey,
      localPath: data.localPath.present ? data.localPath.value : this.localPath,
      remoteUrl: data.remoteUrl.present ? data.remoteUrl.value : this.remoteUrl,
      thumbLocalPath: data.thumbLocalPath.present
          ? data.thumbLocalPath.value
          : this.thumbLocalPath,
      thumbRemoteUrl: data.thumbRemoteUrl.present
          ? data.thumbRemoteUrl.value
          : this.thumbRemoteUrl,
      uploadState:
          data.uploadState.present ? data.uploadState.value : this.uploadState,
      bytesSent: data.bytesSent.present ? data.bytesSent.value : this.bytesSent,
    );
  }

  @override
  String toString() {
    return (StringBuffer('MediaUpload(')
          ..write('clientKey: $clientKey, ')
          ..write('localPath: $localPath, ')
          ..write('remoteUrl: $remoteUrl, ')
          ..write('thumbLocalPath: $thumbLocalPath, ')
          ..write('thumbRemoteUrl: $thumbRemoteUrl, ')
          ..write('uploadState: $uploadState, ')
          ..write('bytesSent: $bytesSent')
          ..write(')'))
        .toString();
  }

  @override
  int get hashCode => Object.hash(clientKey, localPath, remoteUrl,
      thumbLocalPath, thumbRemoteUrl, uploadState, bytesSent);
  @override
  bool operator ==(Object other) =>
      identical(this, other) ||
      (other is MediaUpload &&
          other.clientKey == this.clientKey &&
          other.localPath == this.localPath &&
          other.remoteUrl == this.remoteUrl &&
          other.thumbLocalPath == this.thumbLocalPath &&
          other.thumbRemoteUrl == this.thumbRemoteUrl &&
          other.uploadState == this.uploadState &&
          other.bytesSent == this.bytesSent);
}

class MediaUploadsCompanion extends UpdateCompanion<MediaUpload> {
  final Value<String> clientKey;
  final Value<String> localPath;
  final Value<String?> remoteUrl;
  final Value<String?> thumbLocalPath;
  final Value<String?> thumbRemoteUrl;
  final Value<MediaUploadState> uploadState;
  final Value<int> bytesSent;
  final Value<int> rowid;
  const MediaUploadsCompanion({
    this.clientKey = const Value.absent(),
    this.localPath = const Value.absent(),
    this.remoteUrl = const Value.absent(),
    this.thumbLocalPath = const Value.absent(),
    this.thumbRemoteUrl = const Value.absent(),
    this.uploadState = const Value.absent(),
    this.bytesSent = const Value.absent(),
    this.rowid = const Value.absent(),
  });
  MediaUploadsCompanion.insert({
    required String clientKey,
    required String localPath,
    this.remoteUrl = const Value.absent(),
    this.thumbLocalPath = const Value.absent(),
    this.thumbRemoteUrl = const Value.absent(),
    required MediaUploadState uploadState,
    this.bytesSent = const Value.absent(),
    this.rowid = const Value.absent(),
  })  : clientKey = Value(clientKey),
        localPath = Value(localPath),
        uploadState = Value(uploadState);
  static Insertable<MediaUpload> custom({
    Expression<String>? clientKey,
    Expression<String>? localPath,
    Expression<String>? remoteUrl,
    Expression<String>? thumbLocalPath,
    Expression<String>? thumbRemoteUrl,
    Expression<int>? uploadState,
    Expression<int>? bytesSent,
    Expression<int>? rowid,
  }) {
    return RawValuesInsertable({
      if (clientKey != null) 'client_key': clientKey,
      if (localPath != null) 'local_path': localPath,
      if (remoteUrl != null) 'remote_url': remoteUrl,
      if (thumbLocalPath != null) 'thumb_local_path': thumbLocalPath,
      if (thumbRemoteUrl != null) 'thumb_remote_url': thumbRemoteUrl,
      if (uploadState != null) 'upload_state': uploadState,
      if (bytesSent != null) 'bytes_sent': bytesSent,
      if (rowid != null) 'rowid': rowid,
    });
  }

  MediaUploadsCompanion copyWith(
      {Value<String>? clientKey,
      Value<String>? localPath,
      Value<String?>? remoteUrl,
      Value<String?>? thumbLocalPath,
      Value<String?>? thumbRemoteUrl,
      Value<MediaUploadState>? uploadState,
      Value<int>? bytesSent,
      Value<int>? rowid}) {
    return MediaUploadsCompanion(
      clientKey: clientKey ?? this.clientKey,
      localPath: localPath ?? this.localPath,
      remoteUrl: remoteUrl ?? this.remoteUrl,
      thumbLocalPath: thumbLocalPath ?? this.thumbLocalPath,
      thumbRemoteUrl: thumbRemoteUrl ?? this.thumbRemoteUrl,
      uploadState: uploadState ?? this.uploadState,
      bytesSent: bytesSent ?? this.bytesSent,
      rowid: rowid ?? this.rowid,
    );
  }

  @override
  Map<String, Expression> toColumns(bool nullToAbsent) {
    final map = <String, Expression>{};
    if (clientKey.present) {
      map['client_key'] = Variable<String>(clientKey.value);
    }
    if (localPath.present) {
      map['local_path'] = Variable<String>(localPath.value);
    }
    if (remoteUrl.present) {
      map['remote_url'] = Variable<String>(remoteUrl.value);
    }
    if (thumbLocalPath.present) {
      map['thumb_local_path'] = Variable<String>(thumbLocalPath.value);
    }
    if (thumbRemoteUrl.present) {
      map['thumb_remote_url'] = Variable<String>(thumbRemoteUrl.value);
    }
    if (uploadState.present) {
      map['upload_state'] = Variable<int>(
          $MediaUploadsTable.$converteruploadState.toSql(uploadState.value));
    }
    if (bytesSent.present) {
      map['bytes_sent'] = Variable<int>(bytesSent.value);
    }
    if (rowid.present) {
      map['rowid'] = Variable<int>(rowid.value);
    }
    return map;
  }

  @override
  String toString() {
    return (StringBuffer('MediaUploadsCompanion(')
          ..write('clientKey: $clientKey, ')
          ..write('localPath: $localPath, ')
          ..write('remoteUrl: $remoteUrl, ')
          ..write('thumbLocalPath: $thumbLocalPath, ')
          ..write('thumbRemoteUrl: $thumbRemoteUrl, ')
          ..write('uploadState: $uploadState, ')
          ..write('bytesSent: $bytesSent, ')
          ..write('rowid: $rowid')
          ..write(')'))
        .toString();
  }
}

class $SyncStateTable extends SyncState
    with TableInfo<$SyncStateTable, SyncStateData> {
  @override
  final GeneratedDatabase attachedDatabase;
  final String? _alias;
  $SyncStateTable(this.attachedDatabase, [this._alias]);
  static const VerificationMeta _roomIdMeta = const VerificationMeta('roomId');
  @override
  late final GeneratedColumn<int> roomId = GeneratedColumn<int>(
      'room_id', aliasedName, false,
      type: DriftSqlType.int, requiredDuringInsert: false);
  static const VerificationMeta _lastKnownSeqMeta =
      const VerificationMeta('lastKnownSeq');
  @override
  late final GeneratedColumn<int> lastKnownSeq = GeneratedColumn<int>(
      'last_known_seq', aliasedName, false,
      type: DriftSqlType.int,
      requiredDuringInsert: false,
      defaultValue: const Constant(0));
  @override
  List<GeneratedColumn> get $columns => [roomId, lastKnownSeq];
  @override
  String get aliasedName => _alias ?? actualTableName;
  @override
  String get actualTableName => $name;
  static const String $name = 'sync_state';
  @override
  VerificationContext validateIntegrity(Insertable<SyncStateData> instance,
      {bool isInserting = false}) {
    final context = VerificationContext();
    final data = instance.toColumns(true);
    if (data.containsKey('room_id')) {
      context.handle(_roomIdMeta,
          roomId.isAcceptableOrUnknown(data['room_id']!, _roomIdMeta));
    }
    if (data.containsKey('last_known_seq')) {
      context.handle(
          _lastKnownSeqMeta,
          lastKnownSeq.isAcceptableOrUnknown(
              data['last_known_seq']!, _lastKnownSeqMeta));
    }
    return context;
  }

  @override
  Set<GeneratedColumn> get $primaryKey => {roomId};
  @override
  SyncStateData map(Map<String, dynamic> data, {String? tablePrefix}) {
    final effectivePrefix = tablePrefix != null ? '$tablePrefix.' : '';
    return SyncStateData(
      roomId: attachedDatabase.typeMapping
          .read(DriftSqlType.int, data['${effectivePrefix}room_id'])!,
      lastKnownSeq: attachedDatabase.typeMapping
          .read(DriftSqlType.int, data['${effectivePrefix}last_known_seq'])!,
    );
  }

  @override
  $SyncStateTable createAlias(String alias) {
    return $SyncStateTable(attachedDatabase, alias);
  }
}

class SyncStateData extends DataClass implements Insertable<SyncStateData> {
  final int roomId;
  final int lastKnownSeq;
  const SyncStateData({required this.roomId, required this.lastKnownSeq});
  @override
  Map<String, Expression> toColumns(bool nullToAbsent) {
    final map = <String, Expression>{};
    map['room_id'] = Variable<int>(roomId);
    map['last_known_seq'] = Variable<int>(lastKnownSeq);
    return map;
  }

  SyncStateCompanion toCompanion(bool nullToAbsent) {
    return SyncStateCompanion(
      roomId: Value(roomId),
      lastKnownSeq: Value(lastKnownSeq),
    );
  }

  factory SyncStateData.fromJson(Map<String, dynamic> json,
      {ValueSerializer? serializer}) {
    serializer ??= driftRuntimeOptions.defaultSerializer;
    return SyncStateData(
      roomId: serializer.fromJson<int>(json['roomId']),
      lastKnownSeq: serializer.fromJson<int>(json['lastKnownSeq']),
    );
  }
  @override
  Map<String, dynamic> toJson({ValueSerializer? serializer}) {
    serializer ??= driftRuntimeOptions.defaultSerializer;
    return <String, dynamic>{
      'roomId': serializer.toJson<int>(roomId),
      'lastKnownSeq': serializer.toJson<int>(lastKnownSeq),
    };
  }

  SyncStateData copyWith({int? roomId, int? lastKnownSeq}) => SyncStateData(
        roomId: roomId ?? this.roomId,
        lastKnownSeq: lastKnownSeq ?? this.lastKnownSeq,
      );
  SyncStateData copyWithCompanion(SyncStateCompanion data) {
    return SyncStateData(
      roomId: data.roomId.present ? data.roomId.value : this.roomId,
      lastKnownSeq: data.lastKnownSeq.present
          ? data.lastKnownSeq.value
          : this.lastKnownSeq,
    );
  }

  @override
  String toString() {
    return (StringBuffer('SyncStateData(')
          ..write('roomId: $roomId, ')
          ..write('lastKnownSeq: $lastKnownSeq')
          ..write(')'))
        .toString();
  }

  @override
  int get hashCode => Object.hash(roomId, lastKnownSeq);
  @override
  bool operator ==(Object other) =>
      identical(this, other) ||
      (other is SyncStateData &&
          other.roomId == this.roomId &&
          other.lastKnownSeq == this.lastKnownSeq);
}

class SyncStateCompanion extends UpdateCompanion<SyncStateData> {
  final Value<int> roomId;
  final Value<int> lastKnownSeq;
  const SyncStateCompanion({
    this.roomId = const Value.absent(),
    this.lastKnownSeq = const Value.absent(),
  });
  SyncStateCompanion.insert({
    this.roomId = const Value.absent(),
    this.lastKnownSeq = const Value.absent(),
  });
  static Insertable<SyncStateData> custom({
    Expression<int>? roomId,
    Expression<int>? lastKnownSeq,
  }) {
    return RawValuesInsertable({
      if (roomId != null) 'room_id': roomId,
      if (lastKnownSeq != null) 'last_known_seq': lastKnownSeq,
    });
  }

  SyncStateCompanion copyWith({Value<int>? roomId, Value<int>? lastKnownSeq}) {
    return SyncStateCompanion(
      roomId: roomId ?? this.roomId,
      lastKnownSeq: lastKnownSeq ?? this.lastKnownSeq,
    );
  }

  @override
  Map<String, Expression> toColumns(bool nullToAbsent) {
    final map = <String, Expression>{};
    if (roomId.present) {
      map['room_id'] = Variable<int>(roomId.value);
    }
    if (lastKnownSeq.present) {
      map['last_known_seq'] = Variable<int>(lastKnownSeq.value);
    }
    return map;
  }

  @override
  String toString() {
    return (StringBuffer('SyncStateCompanion(')
          ..write('roomId: $roomId, ')
          ..write('lastKnownSeq: $lastKnownSeq')
          ..write(')'))
        .toString();
  }
}

abstract class _$AppDatabase extends GeneratedDatabase {
  _$AppDatabase(QueryExecutor e) : super(e);
  $AppDatabaseManager get managers => $AppDatabaseManager(this);
  late final $RoomsTable rooms = $RoomsTable(this);
  late final $MessagesTable messages = $MessagesTable(this);
  late final $OutboxTable outbox = $OutboxTable(this);
  late final $MediaUploadsTable mediaUploads = $MediaUploadsTable(this);
  late final $SyncStateTable syncState = $SyncStateTable(this);
  late final RoomsDao roomsDao = RoomsDao(this as AppDatabase);
  late final MessagesDao messagesDao = MessagesDao(this as AppDatabase);
  late final OutboxDao outboxDao = OutboxDao(this as AppDatabase);
  late final MediaUploadsDao mediaUploadsDao =
      MediaUploadsDao(this as AppDatabase);
  late final SyncStateDao syncStateDao = SyncStateDao(this as AppDatabase);
  @override
  Iterable<TableInfo<Table, Object?>> get allTables =>
      allSchemaEntities.whereType<TableInfo<Table, Object?>>();
  @override
  List<DatabaseSchemaEntity> get allSchemaEntities =>
      [rooms, messages, outbox, mediaUploads, syncState];
  @override
  StreamQueryUpdateRules get streamUpdateRules => const StreamQueryUpdateRules(
        [
          WritePropagation(
            on: TableUpdateQuery.onTableName('rooms',
                limitUpdateKind: UpdateKind.delete),
            result: [
              TableUpdate('messages', kind: UpdateKind.delete),
            ],
          ),
        ],
      );
}

typedef $$RoomsTableCreateCompanionBuilder = RoomsCompanion Function({
  Value<int> localId,
  Value<int?> serverRoomId,
  required RoomType type,
  Value<String?> title,
  Value<String?> avatarUrl,
  Value<int?> peerUserId,
  Value<int?> groupId,
  Value<int> memberCount,
  Value<bool> hideMembersCount,
  Value<int?> lastMessageLocalId,
  Value<String?> lastPreviewText,
  Value<int?> lastPreviewType,
  Value<int?> lastPreviewSenderId,
  Value<String?> lastPreviewSenderName,
  Value<int?> lastPreviewServerMessageId,
  Value<String?> lastPreviewStatus,
  Value<int?> lastPreviewState,
  Value<int?> lastPreviewDeleteState,
  Value<int> lastServerSeq,
  Value<int> myLastReadSeq,
  Value<int> unreadCount,
  Value<int?> mutedUntil,
  Value<String?> draftText,
  Value<int?> pinnedAt,
  Value<String?> myRole,
  Value<int?> updatedAt,
  Value<int?> editsSyncedAt,
});
typedef $$RoomsTableUpdateCompanionBuilder = RoomsCompanion Function({
  Value<int> localId,
  Value<int?> serverRoomId,
  Value<RoomType> type,
  Value<String?> title,
  Value<String?> avatarUrl,
  Value<int?> peerUserId,
  Value<int?> groupId,
  Value<int> memberCount,
  Value<bool> hideMembersCount,
  Value<int?> lastMessageLocalId,
  Value<String?> lastPreviewText,
  Value<int?> lastPreviewType,
  Value<int?> lastPreviewSenderId,
  Value<String?> lastPreviewSenderName,
  Value<int?> lastPreviewServerMessageId,
  Value<String?> lastPreviewStatus,
  Value<int?> lastPreviewState,
  Value<int?> lastPreviewDeleteState,
  Value<int> lastServerSeq,
  Value<int> myLastReadSeq,
  Value<int> unreadCount,
  Value<int?> mutedUntil,
  Value<String?> draftText,
  Value<int?> pinnedAt,
  Value<String?> myRole,
  Value<int?> updatedAt,
  Value<int?> editsSyncedAt,
});

final class $$RoomsTableReferences
    extends BaseReferences<_$AppDatabase, $RoomsTable, Room> {
  $$RoomsTableReferences(super.$_db, super.$_table, super.$_typedResult);

  static MultiTypedResultKey<$MessagesTable, List<Message>> _messagesRefsTable(
          _$AppDatabase db) =>
      MultiTypedResultKey.fromTable(db.messages,
          aliasName:
              $_aliasNameGenerator(db.rooms.localId, db.messages.roomId));

  $$MessagesTableProcessedTableManager get messagesRefs {
    final manager = $$MessagesTableTableManager($_db, $_db.messages)
        .filter((f) => f.roomId.localId($_item.localId));

    final cache = $_typedResult.readTableOrNull(_messagesRefsTable($_db));
    return ProcessedTableManager(
        manager.$state.copyWith(prefetchedData: cache));
  }
}

class $$RoomsTableFilterComposer extends Composer<_$AppDatabase, $RoomsTable> {
  $$RoomsTableFilterComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  ColumnFilters<int> get localId => $composableBuilder(
      column: $table.localId, builder: (column) => ColumnFilters(column));

  ColumnFilters<int> get serverRoomId => $composableBuilder(
      column: $table.serverRoomId, builder: (column) => ColumnFilters(column));

  ColumnWithTypeConverterFilters<RoomType, RoomType, int> get type =>
      $composableBuilder(
          column: $table.type,
          builder: (column) => ColumnWithTypeConverterFilters(column));

  ColumnFilters<String> get title => $composableBuilder(
      column: $table.title, builder: (column) => ColumnFilters(column));

  ColumnFilters<String> get avatarUrl => $composableBuilder(
      column: $table.avatarUrl, builder: (column) => ColumnFilters(column));

  ColumnFilters<int> get peerUserId => $composableBuilder(
      column: $table.peerUserId, builder: (column) => ColumnFilters(column));

  ColumnFilters<int> get groupId => $composableBuilder(
      column: $table.groupId, builder: (column) => ColumnFilters(column));

  ColumnFilters<int> get memberCount => $composableBuilder(
      column: $table.memberCount, builder: (column) => ColumnFilters(column));

  ColumnFilters<bool> get hideMembersCount => $composableBuilder(
      column: $table.hideMembersCount,
      builder: (column) => ColumnFilters(column));

  ColumnFilters<int> get lastMessageLocalId => $composableBuilder(
      column: $table.lastMessageLocalId,
      builder: (column) => ColumnFilters(column));

  ColumnFilters<String> get lastPreviewText => $composableBuilder(
      column: $table.lastPreviewText,
      builder: (column) => ColumnFilters(column));

  ColumnFilters<int> get lastPreviewType => $composableBuilder(
      column: $table.lastPreviewType,
      builder: (column) => ColumnFilters(column));

  ColumnFilters<int> get lastPreviewSenderId => $composableBuilder(
      column: $table.lastPreviewSenderId,
      builder: (column) => ColumnFilters(column));

  ColumnFilters<String> get lastPreviewSenderName => $composableBuilder(
      column: $table.lastPreviewSenderName,
      builder: (column) => ColumnFilters(column));

  ColumnFilters<int> get lastPreviewServerMessageId => $composableBuilder(
      column: $table.lastPreviewServerMessageId,
      builder: (column) => ColumnFilters(column));

  ColumnFilters<String> get lastPreviewStatus => $composableBuilder(
      column: $table.lastPreviewStatus,
      builder: (column) => ColumnFilters(column));

  ColumnFilters<int> get lastPreviewState => $composableBuilder(
      column: $table.lastPreviewState,
      builder: (column) => ColumnFilters(column));

  ColumnFilters<int> get lastPreviewDeleteState => $composableBuilder(
      column: $table.lastPreviewDeleteState,
      builder: (column) => ColumnFilters(column));

  ColumnFilters<int> get lastServerSeq => $composableBuilder(
      column: $table.lastServerSeq, builder: (column) => ColumnFilters(column));

  ColumnFilters<int> get myLastReadSeq => $composableBuilder(
      column: $table.myLastReadSeq, builder: (column) => ColumnFilters(column));

  ColumnFilters<int> get unreadCount => $composableBuilder(
      column: $table.unreadCount, builder: (column) => ColumnFilters(column));

  ColumnFilters<int> get mutedUntil => $composableBuilder(
      column: $table.mutedUntil, builder: (column) => ColumnFilters(column));

  ColumnFilters<String> get draftText => $composableBuilder(
      column: $table.draftText, builder: (column) => ColumnFilters(column));

  ColumnFilters<int> get pinnedAt => $composableBuilder(
      column: $table.pinnedAt, builder: (column) => ColumnFilters(column));

  ColumnFilters<String> get myRole => $composableBuilder(
      column: $table.myRole, builder: (column) => ColumnFilters(column));

  ColumnFilters<int> get updatedAt => $composableBuilder(
      column: $table.updatedAt, builder: (column) => ColumnFilters(column));

  ColumnFilters<int> get editsSyncedAt => $composableBuilder(
      column: $table.editsSyncedAt, builder: (column) => ColumnFilters(column));

  Expression<bool> messagesRefs(
      Expression<bool> Function($$MessagesTableFilterComposer f) f) {
    final $$MessagesTableFilterComposer composer = $composerBuilder(
        composer: this,
        getCurrentColumn: (t) => t.localId,
        referencedTable: $db.messages,
        getReferencedColumn: (t) => t.roomId,
        builder: (joinBuilder,
                {$addJoinBuilderToRootComposer,
                $removeJoinBuilderFromRootComposer}) =>
            $$MessagesTableFilterComposer(
              $db: $db,
              $table: $db.messages,
              $addJoinBuilderToRootComposer: $addJoinBuilderToRootComposer,
              joinBuilder: joinBuilder,
              $removeJoinBuilderFromRootComposer:
                  $removeJoinBuilderFromRootComposer,
            ));
    return f(composer);
  }
}

class $$RoomsTableOrderingComposer
    extends Composer<_$AppDatabase, $RoomsTable> {
  $$RoomsTableOrderingComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  ColumnOrderings<int> get localId => $composableBuilder(
      column: $table.localId, builder: (column) => ColumnOrderings(column));

  ColumnOrderings<int> get serverRoomId => $composableBuilder(
      column: $table.serverRoomId,
      builder: (column) => ColumnOrderings(column));

  ColumnOrderings<int> get type => $composableBuilder(
      column: $table.type, builder: (column) => ColumnOrderings(column));

  ColumnOrderings<String> get title => $composableBuilder(
      column: $table.title, builder: (column) => ColumnOrderings(column));

  ColumnOrderings<String> get avatarUrl => $composableBuilder(
      column: $table.avatarUrl, builder: (column) => ColumnOrderings(column));

  ColumnOrderings<int> get peerUserId => $composableBuilder(
      column: $table.peerUserId, builder: (column) => ColumnOrderings(column));

  ColumnOrderings<int> get groupId => $composableBuilder(
      column: $table.groupId, builder: (column) => ColumnOrderings(column));

  ColumnOrderings<int> get memberCount => $composableBuilder(
      column: $table.memberCount, builder: (column) => ColumnOrderings(column));

  ColumnOrderings<bool> get hideMembersCount => $composableBuilder(
      column: $table.hideMembersCount,
      builder: (column) => ColumnOrderings(column));

  ColumnOrderings<int> get lastMessageLocalId => $composableBuilder(
      column: $table.lastMessageLocalId,
      builder: (column) => ColumnOrderings(column));

  ColumnOrderings<String> get lastPreviewText => $composableBuilder(
      column: $table.lastPreviewText,
      builder: (column) => ColumnOrderings(column));

  ColumnOrderings<int> get lastPreviewType => $composableBuilder(
      column: $table.lastPreviewType,
      builder: (column) => ColumnOrderings(column));

  ColumnOrderings<int> get lastPreviewSenderId => $composableBuilder(
      column: $table.lastPreviewSenderId,
      builder: (column) => ColumnOrderings(column));

  ColumnOrderings<String> get lastPreviewSenderName => $composableBuilder(
      column: $table.lastPreviewSenderName,
      builder: (column) => ColumnOrderings(column));

  ColumnOrderings<int> get lastPreviewServerMessageId => $composableBuilder(
      column: $table.lastPreviewServerMessageId,
      builder: (column) => ColumnOrderings(column));

  ColumnOrderings<String> get lastPreviewStatus => $composableBuilder(
      column: $table.lastPreviewStatus,
      builder: (column) => ColumnOrderings(column));

  ColumnOrderings<int> get lastPreviewState => $composableBuilder(
      column: $table.lastPreviewState,
      builder: (column) => ColumnOrderings(column));

  ColumnOrderings<int> get lastPreviewDeleteState => $composableBuilder(
      column: $table.lastPreviewDeleteState,
      builder: (column) => ColumnOrderings(column));

  ColumnOrderings<int> get lastServerSeq => $composableBuilder(
      column: $table.lastServerSeq,
      builder: (column) => ColumnOrderings(column));

  ColumnOrderings<int> get myLastReadSeq => $composableBuilder(
      column: $table.myLastReadSeq,
      builder: (column) => ColumnOrderings(column));

  ColumnOrderings<int> get unreadCount => $composableBuilder(
      column: $table.unreadCount, builder: (column) => ColumnOrderings(column));

  ColumnOrderings<int> get mutedUntil => $composableBuilder(
      column: $table.mutedUntil, builder: (column) => ColumnOrderings(column));

  ColumnOrderings<String> get draftText => $composableBuilder(
      column: $table.draftText, builder: (column) => ColumnOrderings(column));

  ColumnOrderings<int> get pinnedAt => $composableBuilder(
      column: $table.pinnedAt, builder: (column) => ColumnOrderings(column));

  ColumnOrderings<String> get myRole => $composableBuilder(
      column: $table.myRole, builder: (column) => ColumnOrderings(column));

  ColumnOrderings<int> get updatedAt => $composableBuilder(
      column: $table.updatedAt, builder: (column) => ColumnOrderings(column));

  ColumnOrderings<int> get editsSyncedAt => $composableBuilder(
      column: $table.editsSyncedAt,
      builder: (column) => ColumnOrderings(column));
}

class $$RoomsTableAnnotationComposer
    extends Composer<_$AppDatabase, $RoomsTable> {
  $$RoomsTableAnnotationComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  GeneratedColumn<int> get localId =>
      $composableBuilder(column: $table.localId, builder: (column) => column);

  GeneratedColumn<int> get serverRoomId => $composableBuilder(
      column: $table.serverRoomId, builder: (column) => column);

  GeneratedColumnWithTypeConverter<RoomType, int> get type =>
      $composableBuilder(column: $table.type, builder: (column) => column);

  GeneratedColumn<String> get title =>
      $composableBuilder(column: $table.title, builder: (column) => column);

  GeneratedColumn<String> get avatarUrl =>
      $composableBuilder(column: $table.avatarUrl, builder: (column) => column);

  GeneratedColumn<int> get peerUserId => $composableBuilder(
      column: $table.peerUserId, builder: (column) => column);

  GeneratedColumn<int> get groupId =>
      $composableBuilder(column: $table.groupId, builder: (column) => column);

  GeneratedColumn<int> get memberCount => $composableBuilder(
      column: $table.memberCount, builder: (column) => column);

  GeneratedColumn<bool> get hideMembersCount => $composableBuilder(
      column: $table.hideMembersCount, builder: (column) => column);

  GeneratedColumn<int> get lastMessageLocalId => $composableBuilder(
      column: $table.lastMessageLocalId, builder: (column) => column);

  GeneratedColumn<String> get lastPreviewText => $composableBuilder(
      column: $table.lastPreviewText, builder: (column) => column);

  GeneratedColumn<int> get lastPreviewType => $composableBuilder(
      column: $table.lastPreviewType, builder: (column) => column);

  GeneratedColumn<int> get lastPreviewSenderId => $composableBuilder(
      column: $table.lastPreviewSenderId, builder: (column) => column);

  GeneratedColumn<String> get lastPreviewSenderName => $composableBuilder(
      column: $table.lastPreviewSenderName, builder: (column) => column);

  GeneratedColumn<int> get lastPreviewServerMessageId => $composableBuilder(
      column: $table.lastPreviewServerMessageId, builder: (column) => column);

  GeneratedColumn<String> get lastPreviewStatus => $composableBuilder(
      column: $table.lastPreviewStatus, builder: (column) => column);

  GeneratedColumn<int> get lastPreviewState => $composableBuilder(
      column: $table.lastPreviewState, builder: (column) => column);

  GeneratedColumn<int> get lastPreviewDeleteState => $composableBuilder(
      column: $table.lastPreviewDeleteState, builder: (column) => column);

  GeneratedColumn<int> get lastServerSeq => $composableBuilder(
      column: $table.lastServerSeq, builder: (column) => column);

  GeneratedColumn<int> get myLastReadSeq => $composableBuilder(
      column: $table.myLastReadSeq, builder: (column) => column);

  GeneratedColumn<int> get unreadCount => $composableBuilder(
      column: $table.unreadCount, builder: (column) => column);

  GeneratedColumn<int> get mutedUntil => $composableBuilder(
      column: $table.mutedUntil, builder: (column) => column);

  GeneratedColumn<String> get draftText =>
      $composableBuilder(column: $table.draftText, builder: (column) => column);

  GeneratedColumn<int> get pinnedAt =>
      $composableBuilder(column: $table.pinnedAt, builder: (column) => column);

  GeneratedColumn<String> get myRole =>
      $composableBuilder(column: $table.myRole, builder: (column) => column);

  GeneratedColumn<int> get updatedAt =>
      $composableBuilder(column: $table.updatedAt, builder: (column) => column);

  GeneratedColumn<int> get editsSyncedAt => $composableBuilder(
      column: $table.editsSyncedAt, builder: (column) => column);

  Expression<T> messagesRefs<T extends Object>(
      Expression<T> Function($$MessagesTableAnnotationComposer a) f) {
    final $$MessagesTableAnnotationComposer composer = $composerBuilder(
        composer: this,
        getCurrentColumn: (t) => t.localId,
        referencedTable: $db.messages,
        getReferencedColumn: (t) => t.roomId,
        builder: (joinBuilder,
                {$addJoinBuilderToRootComposer,
                $removeJoinBuilderFromRootComposer}) =>
            $$MessagesTableAnnotationComposer(
              $db: $db,
              $table: $db.messages,
              $addJoinBuilderToRootComposer: $addJoinBuilderToRootComposer,
              joinBuilder: joinBuilder,
              $removeJoinBuilderFromRootComposer:
                  $removeJoinBuilderFromRootComposer,
            ));
    return f(composer);
  }
}

class $$RoomsTableTableManager extends RootTableManager<
    _$AppDatabase,
    $RoomsTable,
    Room,
    $$RoomsTableFilterComposer,
    $$RoomsTableOrderingComposer,
    $$RoomsTableAnnotationComposer,
    $$RoomsTableCreateCompanionBuilder,
    $$RoomsTableUpdateCompanionBuilder,
    (Room, $$RoomsTableReferences),
    Room,
    PrefetchHooks Function({bool messagesRefs})> {
  $$RoomsTableTableManager(_$AppDatabase db, $RoomsTable table)
      : super(TableManagerState(
          db: db,
          table: table,
          createFilteringComposer: () =>
              $$RoomsTableFilterComposer($db: db, $table: table),
          createOrderingComposer: () =>
              $$RoomsTableOrderingComposer($db: db, $table: table),
          createComputedFieldComposer: () =>
              $$RoomsTableAnnotationComposer($db: db, $table: table),
          updateCompanionCallback: ({
            Value<int> localId = const Value.absent(),
            Value<int?> serverRoomId = const Value.absent(),
            Value<RoomType> type = const Value.absent(),
            Value<String?> title = const Value.absent(),
            Value<String?> avatarUrl = const Value.absent(),
            Value<int?> peerUserId = const Value.absent(),
            Value<int?> groupId = const Value.absent(),
            Value<int> memberCount = const Value.absent(),
            Value<bool> hideMembersCount = const Value.absent(),
            Value<int?> lastMessageLocalId = const Value.absent(),
            Value<String?> lastPreviewText = const Value.absent(),
            Value<int?> lastPreviewType = const Value.absent(),
            Value<int?> lastPreviewSenderId = const Value.absent(),
            Value<String?> lastPreviewSenderName = const Value.absent(),
            Value<int?> lastPreviewServerMessageId = const Value.absent(),
            Value<String?> lastPreviewStatus = const Value.absent(),
            Value<int?> lastPreviewState = const Value.absent(),
            Value<int?> lastPreviewDeleteState = const Value.absent(),
            Value<int> lastServerSeq = const Value.absent(),
            Value<int> myLastReadSeq = const Value.absent(),
            Value<int> unreadCount = const Value.absent(),
            Value<int?> mutedUntil = const Value.absent(),
            Value<String?> draftText = const Value.absent(),
            Value<int?> pinnedAt = const Value.absent(),
            Value<String?> myRole = const Value.absent(),
            Value<int?> updatedAt = const Value.absent(),
            Value<int?> editsSyncedAt = const Value.absent(),
          }) =>
              RoomsCompanion(
            localId: localId,
            serverRoomId: serverRoomId,
            type: type,
            title: title,
            avatarUrl: avatarUrl,
            peerUserId: peerUserId,
            groupId: groupId,
            memberCount: memberCount,
            hideMembersCount: hideMembersCount,
            lastMessageLocalId: lastMessageLocalId,
            lastPreviewText: lastPreviewText,
            lastPreviewType: lastPreviewType,
            lastPreviewSenderId: lastPreviewSenderId,
            lastPreviewSenderName: lastPreviewSenderName,
            lastPreviewServerMessageId: lastPreviewServerMessageId,
            lastPreviewStatus: lastPreviewStatus,
            lastPreviewState: lastPreviewState,
            lastPreviewDeleteState: lastPreviewDeleteState,
            lastServerSeq: lastServerSeq,
            myLastReadSeq: myLastReadSeq,
            unreadCount: unreadCount,
            mutedUntil: mutedUntil,
            draftText: draftText,
            pinnedAt: pinnedAt,
            myRole: myRole,
            updatedAt: updatedAt,
            editsSyncedAt: editsSyncedAt,
          ),
          createCompanionCallback: ({
            Value<int> localId = const Value.absent(),
            Value<int?> serverRoomId = const Value.absent(),
            required RoomType type,
            Value<String?> title = const Value.absent(),
            Value<String?> avatarUrl = const Value.absent(),
            Value<int?> peerUserId = const Value.absent(),
            Value<int?> groupId = const Value.absent(),
            Value<int> memberCount = const Value.absent(),
            Value<bool> hideMembersCount = const Value.absent(),
            Value<int?> lastMessageLocalId = const Value.absent(),
            Value<String?> lastPreviewText = const Value.absent(),
            Value<int?> lastPreviewType = const Value.absent(),
            Value<int?> lastPreviewSenderId = const Value.absent(),
            Value<String?> lastPreviewSenderName = const Value.absent(),
            Value<int?> lastPreviewServerMessageId = const Value.absent(),
            Value<String?> lastPreviewStatus = const Value.absent(),
            Value<int?> lastPreviewState = const Value.absent(),
            Value<int?> lastPreviewDeleteState = const Value.absent(),
            Value<int> lastServerSeq = const Value.absent(),
            Value<int> myLastReadSeq = const Value.absent(),
            Value<int> unreadCount = const Value.absent(),
            Value<int?> mutedUntil = const Value.absent(),
            Value<String?> draftText = const Value.absent(),
            Value<int?> pinnedAt = const Value.absent(),
            Value<String?> myRole = const Value.absent(),
            Value<int?> updatedAt = const Value.absent(),
            Value<int?> editsSyncedAt = const Value.absent(),
          }) =>
              RoomsCompanion.insert(
            localId: localId,
            serverRoomId: serverRoomId,
            type: type,
            title: title,
            avatarUrl: avatarUrl,
            peerUserId: peerUserId,
            groupId: groupId,
            memberCount: memberCount,
            hideMembersCount: hideMembersCount,
            lastMessageLocalId: lastMessageLocalId,
            lastPreviewText: lastPreviewText,
            lastPreviewType: lastPreviewType,
            lastPreviewSenderId: lastPreviewSenderId,
            lastPreviewSenderName: lastPreviewSenderName,
            lastPreviewServerMessageId: lastPreviewServerMessageId,
            lastPreviewStatus: lastPreviewStatus,
            lastPreviewState: lastPreviewState,
            lastPreviewDeleteState: lastPreviewDeleteState,
            lastServerSeq: lastServerSeq,
            myLastReadSeq: myLastReadSeq,
            unreadCount: unreadCount,
            mutedUntil: mutedUntil,
            draftText: draftText,
            pinnedAt: pinnedAt,
            myRole: myRole,
            updatedAt: updatedAt,
            editsSyncedAt: editsSyncedAt,
          ),
          withReferenceMapper: (p0) => p0
              .map((e) =>
                  (e.readTable(table), $$RoomsTableReferences(db, table, e)))
              .toList(),
          prefetchHooksCallback: ({messagesRefs = false}) {
            return PrefetchHooks(
              db: db,
              explicitlyWatchedTables: [if (messagesRefs) db.messages],
              addJoins: null,
              getPrefetchedDataCallback: (items) async {
                return [
                  if (messagesRefs)
                    await $_getPrefetchedData(
                        currentTable: table,
                        referencedTable:
                            $$RoomsTableReferences._messagesRefsTable(db),
                        managerFromTypedResult: (p0) =>
                            $$RoomsTableReferences(db, table, p0).messagesRefs,
                        referencedItemsForCurrentItem:
                            (item, referencedItems) => referencedItems
                                .where((e) => e.roomId == item.localId),
                        typedResults: items)
                ];
              },
            );
          },
        ));
}

typedef $$RoomsTableProcessedTableManager = ProcessedTableManager<
    _$AppDatabase,
    $RoomsTable,
    Room,
    $$RoomsTableFilterComposer,
    $$RoomsTableOrderingComposer,
    $$RoomsTableAnnotationComposer,
    $$RoomsTableCreateCompanionBuilder,
    $$RoomsTableUpdateCompanionBuilder,
    (Room, $$RoomsTableReferences),
    Room,
    PrefetchHooks Function({bool messagesRefs})>;
typedef $$MessagesTableCreateCompanionBuilder = MessagesCompanion Function({
  Value<int> localId,
  required String clientKey,
  Value<int?> serverMessageId,
  required int roomId,
  Value<int?> serverSeq,
  Value<int?> senderId,
  required MessageKind kind,
  Value<String?> systemEvent,
  Value<String?> systemMetaJson,
  required MessageContentType type,
  Value<String?> body,
  Value<String?> replyToClientKey,
  required int createdAtClient,
  Value<int?> serverCreatedAt,
  required MessageState state,
  Value<MessageDeleteState> deleteState,
  Value<String?> serverStatus,
  Value<String?> reactsJson,
  Value<String?> attachmentJson,
  Value<String?> replyPreviewJson,
  Value<bool> forwarded,
  Value<int?> editedAt,
  Value<String?> linkPreviewJson,
});
typedef $$MessagesTableUpdateCompanionBuilder = MessagesCompanion Function({
  Value<int> localId,
  Value<String> clientKey,
  Value<int?> serverMessageId,
  Value<int> roomId,
  Value<int?> serverSeq,
  Value<int?> senderId,
  Value<MessageKind> kind,
  Value<String?> systemEvent,
  Value<String?> systemMetaJson,
  Value<MessageContentType> type,
  Value<String?> body,
  Value<String?> replyToClientKey,
  Value<int> createdAtClient,
  Value<int?> serverCreatedAt,
  Value<MessageState> state,
  Value<MessageDeleteState> deleteState,
  Value<String?> serverStatus,
  Value<String?> reactsJson,
  Value<String?> attachmentJson,
  Value<String?> replyPreviewJson,
  Value<bool> forwarded,
  Value<int?> editedAt,
  Value<String?> linkPreviewJson,
});

final class $$MessagesTableReferences
    extends BaseReferences<_$AppDatabase, $MessagesTable, Message> {
  $$MessagesTableReferences(super.$_db, super.$_table, super.$_typedResult);

  static $RoomsTable _roomIdTable(_$AppDatabase db) => db.rooms
      .createAlias($_aliasNameGenerator(db.messages.roomId, db.rooms.localId));

  $$RoomsTableProcessedTableManager? get roomId {
    if ($_item.roomId == null) return null;
    final manager = $$RoomsTableTableManager($_db, $_db.rooms)
        .filter((f) => f.localId($_item.roomId!));
    final item = $_typedResult.readTableOrNull(_roomIdTable($_db));
    if (item == null) return manager;
    return ProcessedTableManager(
        manager.$state.copyWith(prefetchedData: [item]));
  }
}

class $$MessagesTableFilterComposer
    extends Composer<_$AppDatabase, $MessagesTable> {
  $$MessagesTableFilterComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  ColumnFilters<int> get localId => $composableBuilder(
      column: $table.localId, builder: (column) => ColumnFilters(column));

  ColumnFilters<String> get clientKey => $composableBuilder(
      column: $table.clientKey, builder: (column) => ColumnFilters(column));

  ColumnFilters<int> get serverMessageId => $composableBuilder(
      column: $table.serverMessageId,
      builder: (column) => ColumnFilters(column));

  ColumnFilters<int> get serverSeq => $composableBuilder(
      column: $table.serverSeq, builder: (column) => ColumnFilters(column));

  ColumnFilters<int> get senderId => $composableBuilder(
      column: $table.senderId, builder: (column) => ColumnFilters(column));

  ColumnWithTypeConverterFilters<MessageKind, MessageKind, int> get kind =>
      $composableBuilder(
          column: $table.kind,
          builder: (column) => ColumnWithTypeConverterFilters(column));

  ColumnFilters<String> get systemEvent => $composableBuilder(
      column: $table.systemEvent, builder: (column) => ColumnFilters(column));

  ColumnFilters<String> get systemMetaJson => $composableBuilder(
      column: $table.systemMetaJson,
      builder: (column) => ColumnFilters(column));

  ColumnWithTypeConverterFilters<MessageContentType, MessageContentType, int>
      get type => $composableBuilder(
          column: $table.type,
          builder: (column) => ColumnWithTypeConverterFilters(column));

  ColumnFilters<String> get body => $composableBuilder(
      column: $table.body, builder: (column) => ColumnFilters(column));

  ColumnFilters<String> get replyToClientKey => $composableBuilder(
      column: $table.replyToClientKey,
      builder: (column) => ColumnFilters(column));

  ColumnFilters<int> get createdAtClient => $composableBuilder(
      column: $table.createdAtClient,
      builder: (column) => ColumnFilters(column));

  ColumnFilters<int> get serverCreatedAt => $composableBuilder(
      column: $table.serverCreatedAt,
      builder: (column) => ColumnFilters(column));

  ColumnWithTypeConverterFilters<MessageState, MessageState, int> get state =>
      $composableBuilder(
          column: $table.state,
          builder: (column) => ColumnWithTypeConverterFilters(column));

  ColumnWithTypeConverterFilters<MessageDeleteState, MessageDeleteState, int>
      get deleteState => $composableBuilder(
          column: $table.deleteState,
          builder: (column) => ColumnWithTypeConverterFilters(column));

  ColumnFilters<String> get serverStatus => $composableBuilder(
      column: $table.serverStatus, builder: (column) => ColumnFilters(column));

  ColumnFilters<String> get reactsJson => $composableBuilder(
      column: $table.reactsJson, builder: (column) => ColumnFilters(column));

  ColumnFilters<String> get attachmentJson => $composableBuilder(
      column: $table.attachmentJson,
      builder: (column) => ColumnFilters(column));

  ColumnFilters<String> get replyPreviewJson => $composableBuilder(
      column: $table.replyPreviewJson,
      builder: (column) => ColumnFilters(column));

  ColumnFilters<bool> get forwarded => $composableBuilder(
      column: $table.forwarded, builder: (column) => ColumnFilters(column));

  ColumnFilters<int> get editedAt => $composableBuilder(
      column: $table.editedAt, builder: (column) => ColumnFilters(column));

  ColumnFilters<String> get linkPreviewJson => $composableBuilder(
      column: $table.linkPreviewJson,
      builder: (column) => ColumnFilters(column));

  $$RoomsTableFilterComposer get roomId {
    final $$RoomsTableFilterComposer composer = $composerBuilder(
        composer: this,
        getCurrentColumn: (t) => t.roomId,
        referencedTable: $db.rooms,
        getReferencedColumn: (t) => t.localId,
        builder: (joinBuilder,
                {$addJoinBuilderToRootComposer,
                $removeJoinBuilderFromRootComposer}) =>
            $$RoomsTableFilterComposer(
              $db: $db,
              $table: $db.rooms,
              $addJoinBuilderToRootComposer: $addJoinBuilderToRootComposer,
              joinBuilder: joinBuilder,
              $removeJoinBuilderFromRootComposer:
                  $removeJoinBuilderFromRootComposer,
            ));
    return composer;
  }
}

class $$MessagesTableOrderingComposer
    extends Composer<_$AppDatabase, $MessagesTable> {
  $$MessagesTableOrderingComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  ColumnOrderings<int> get localId => $composableBuilder(
      column: $table.localId, builder: (column) => ColumnOrderings(column));

  ColumnOrderings<String> get clientKey => $composableBuilder(
      column: $table.clientKey, builder: (column) => ColumnOrderings(column));

  ColumnOrderings<int> get serverMessageId => $composableBuilder(
      column: $table.serverMessageId,
      builder: (column) => ColumnOrderings(column));

  ColumnOrderings<int> get serverSeq => $composableBuilder(
      column: $table.serverSeq, builder: (column) => ColumnOrderings(column));

  ColumnOrderings<int> get senderId => $composableBuilder(
      column: $table.senderId, builder: (column) => ColumnOrderings(column));

  ColumnOrderings<int> get kind => $composableBuilder(
      column: $table.kind, builder: (column) => ColumnOrderings(column));

  ColumnOrderings<String> get systemEvent => $composableBuilder(
      column: $table.systemEvent, builder: (column) => ColumnOrderings(column));

  ColumnOrderings<String> get systemMetaJson => $composableBuilder(
      column: $table.systemMetaJson,
      builder: (column) => ColumnOrderings(column));

  ColumnOrderings<int> get type => $composableBuilder(
      column: $table.type, builder: (column) => ColumnOrderings(column));

  ColumnOrderings<String> get body => $composableBuilder(
      column: $table.body, builder: (column) => ColumnOrderings(column));

  ColumnOrderings<String> get replyToClientKey => $composableBuilder(
      column: $table.replyToClientKey,
      builder: (column) => ColumnOrderings(column));

  ColumnOrderings<int> get createdAtClient => $composableBuilder(
      column: $table.createdAtClient,
      builder: (column) => ColumnOrderings(column));

  ColumnOrderings<int> get serverCreatedAt => $composableBuilder(
      column: $table.serverCreatedAt,
      builder: (column) => ColumnOrderings(column));

  ColumnOrderings<int> get state => $composableBuilder(
      column: $table.state, builder: (column) => ColumnOrderings(column));

  ColumnOrderings<int> get deleteState => $composableBuilder(
      column: $table.deleteState, builder: (column) => ColumnOrderings(column));

  ColumnOrderings<String> get serverStatus => $composableBuilder(
      column: $table.serverStatus,
      builder: (column) => ColumnOrderings(column));

  ColumnOrderings<String> get reactsJson => $composableBuilder(
      column: $table.reactsJson, builder: (column) => ColumnOrderings(column));

  ColumnOrderings<String> get attachmentJson => $composableBuilder(
      column: $table.attachmentJson,
      builder: (column) => ColumnOrderings(column));

  ColumnOrderings<String> get replyPreviewJson => $composableBuilder(
      column: $table.replyPreviewJson,
      builder: (column) => ColumnOrderings(column));

  ColumnOrderings<bool> get forwarded => $composableBuilder(
      column: $table.forwarded, builder: (column) => ColumnOrderings(column));

  ColumnOrderings<int> get editedAt => $composableBuilder(
      column: $table.editedAt, builder: (column) => ColumnOrderings(column));

  ColumnOrderings<String> get linkPreviewJson => $composableBuilder(
      column: $table.linkPreviewJson,
      builder: (column) => ColumnOrderings(column));

  $$RoomsTableOrderingComposer get roomId {
    final $$RoomsTableOrderingComposer composer = $composerBuilder(
        composer: this,
        getCurrentColumn: (t) => t.roomId,
        referencedTable: $db.rooms,
        getReferencedColumn: (t) => t.localId,
        builder: (joinBuilder,
                {$addJoinBuilderToRootComposer,
                $removeJoinBuilderFromRootComposer}) =>
            $$RoomsTableOrderingComposer(
              $db: $db,
              $table: $db.rooms,
              $addJoinBuilderToRootComposer: $addJoinBuilderToRootComposer,
              joinBuilder: joinBuilder,
              $removeJoinBuilderFromRootComposer:
                  $removeJoinBuilderFromRootComposer,
            ));
    return composer;
  }
}

class $$MessagesTableAnnotationComposer
    extends Composer<_$AppDatabase, $MessagesTable> {
  $$MessagesTableAnnotationComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  GeneratedColumn<int> get localId =>
      $composableBuilder(column: $table.localId, builder: (column) => column);

  GeneratedColumn<String> get clientKey =>
      $composableBuilder(column: $table.clientKey, builder: (column) => column);

  GeneratedColumn<int> get serverMessageId => $composableBuilder(
      column: $table.serverMessageId, builder: (column) => column);

  GeneratedColumn<int> get serverSeq =>
      $composableBuilder(column: $table.serverSeq, builder: (column) => column);

  GeneratedColumn<int> get senderId =>
      $composableBuilder(column: $table.senderId, builder: (column) => column);

  GeneratedColumnWithTypeConverter<MessageKind, int> get kind =>
      $composableBuilder(column: $table.kind, builder: (column) => column);

  GeneratedColumn<String> get systemEvent => $composableBuilder(
      column: $table.systemEvent, builder: (column) => column);

  GeneratedColumn<String> get systemMetaJson => $composableBuilder(
      column: $table.systemMetaJson, builder: (column) => column);

  GeneratedColumnWithTypeConverter<MessageContentType, int> get type =>
      $composableBuilder(column: $table.type, builder: (column) => column);

  GeneratedColumn<String> get body =>
      $composableBuilder(column: $table.body, builder: (column) => column);

  GeneratedColumn<String> get replyToClientKey => $composableBuilder(
      column: $table.replyToClientKey, builder: (column) => column);

  GeneratedColumn<int> get createdAtClient => $composableBuilder(
      column: $table.createdAtClient, builder: (column) => column);

  GeneratedColumn<int> get serverCreatedAt => $composableBuilder(
      column: $table.serverCreatedAt, builder: (column) => column);

  GeneratedColumnWithTypeConverter<MessageState, int> get state =>
      $composableBuilder(column: $table.state, builder: (column) => column);

  GeneratedColumnWithTypeConverter<MessageDeleteState, int> get deleteState =>
      $composableBuilder(
          column: $table.deleteState, builder: (column) => column);

  GeneratedColumn<String> get serverStatus => $composableBuilder(
      column: $table.serverStatus, builder: (column) => column);

  GeneratedColumn<String> get reactsJson => $composableBuilder(
      column: $table.reactsJson, builder: (column) => column);

  GeneratedColumn<String> get attachmentJson => $composableBuilder(
      column: $table.attachmentJson, builder: (column) => column);

  GeneratedColumn<String> get replyPreviewJson => $composableBuilder(
      column: $table.replyPreviewJson, builder: (column) => column);

  GeneratedColumn<bool> get forwarded =>
      $composableBuilder(column: $table.forwarded, builder: (column) => column);

  GeneratedColumn<int> get editedAt =>
      $composableBuilder(column: $table.editedAt, builder: (column) => column);

  GeneratedColumn<String> get linkPreviewJson => $composableBuilder(
      column: $table.linkPreviewJson, builder: (column) => column);

  $$RoomsTableAnnotationComposer get roomId {
    final $$RoomsTableAnnotationComposer composer = $composerBuilder(
        composer: this,
        getCurrentColumn: (t) => t.roomId,
        referencedTable: $db.rooms,
        getReferencedColumn: (t) => t.localId,
        builder: (joinBuilder,
                {$addJoinBuilderToRootComposer,
                $removeJoinBuilderFromRootComposer}) =>
            $$RoomsTableAnnotationComposer(
              $db: $db,
              $table: $db.rooms,
              $addJoinBuilderToRootComposer: $addJoinBuilderToRootComposer,
              joinBuilder: joinBuilder,
              $removeJoinBuilderFromRootComposer:
                  $removeJoinBuilderFromRootComposer,
            ));
    return composer;
  }
}

class $$MessagesTableTableManager extends RootTableManager<
    _$AppDatabase,
    $MessagesTable,
    Message,
    $$MessagesTableFilterComposer,
    $$MessagesTableOrderingComposer,
    $$MessagesTableAnnotationComposer,
    $$MessagesTableCreateCompanionBuilder,
    $$MessagesTableUpdateCompanionBuilder,
    (Message, $$MessagesTableReferences),
    Message,
    PrefetchHooks Function({bool roomId})> {
  $$MessagesTableTableManager(_$AppDatabase db, $MessagesTable table)
      : super(TableManagerState(
          db: db,
          table: table,
          createFilteringComposer: () =>
              $$MessagesTableFilterComposer($db: db, $table: table),
          createOrderingComposer: () =>
              $$MessagesTableOrderingComposer($db: db, $table: table),
          createComputedFieldComposer: () =>
              $$MessagesTableAnnotationComposer($db: db, $table: table),
          updateCompanionCallback: ({
            Value<int> localId = const Value.absent(),
            Value<String> clientKey = const Value.absent(),
            Value<int?> serverMessageId = const Value.absent(),
            Value<int> roomId = const Value.absent(),
            Value<int?> serverSeq = const Value.absent(),
            Value<int?> senderId = const Value.absent(),
            Value<MessageKind> kind = const Value.absent(),
            Value<String?> systemEvent = const Value.absent(),
            Value<String?> systemMetaJson = const Value.absent(),
            Value<MessageContentType> type = const Value.absent(),
            Value<String?> body = const Value.absent(),
            Value<String?> replyToClientKey = const Value.absent(),
            Value<int> createdAtClient = const Value.absent(),
            Value<int?> serverCreatedAt = const Value.absent(),
            Value<MessageState> state = const Value.absent(),
            Value<MessageDeleteState> deleteState = const Value.absent(),
            Value<String?> serverStatus = const Value.absent(),
            Value<String?> reactsJson = const Value.absent(),
            Value<String?> attachmentJson = const Value.absent(),
            Value<String?> replyPreviewJson = const Value.absent(),
            Value<bool> forwarded = const Value.absent(),
            Value<int?> editedAt = const Value.absent(),
            Value<String?> linkPreviewJson = const Value.absent(),
          }) =>
              MessagesCompanion(
            localId: localId,
            clientKey: clientKey,
            serverMessageId: serverMessageId,
            roomId: roomId,
            serverSeq: serverSeq,
            senderId: senderId,
            kind: kind,
            systemEvent: systemEvent,
            systemMetaJson: systemMetaJson,
            type: type,
            body: body,
            replyToClientKey: replyToClientKey,
            createdAtClient: createdAtClient,
            serverCreatedAt: serverCreatedAt,
            state: state,
            deleteState: deleteState,
            serverStatus: serverStatus,
            reactsJson: reactsJson,
            attachmentJson: attachmentJson,
            replyPreviewJson: replyPreviewJson,
            forwarded: forwarded,
            editedAt: editedAt,
            linkPreviewJson: linkPreviewJson,
          ),
          createCompanionCallback: ({
            Value<int> localId = const Value.absent(),
            required String clientKey,
            Value<int?> serverMessageId = const Value.absent(),
            required int roomId,
            Value<int?> serverSeq = const Value.absent(),
            Value<int?> senderId = const Value.absent(),
            required MessageKind kind,
            Value<String?> systemEvent = const Value.absent(),
            Value<String?> systemMetaJson = const Value.absent(),
            required MessageContentType type,
            Value<String?> body = const Value.absent(),
            Value<String?> replyToClientKey = const Value.absent(),
            required int createdAtClient,
            Value<int?> serverCreatedAt = const Value.absent(),
            required MessageState state,
            Value<MessageDeleteState> deleteState = const Value.absent(),
            Value<String?> serverStatus = const Value.absent(),
            Value<String?> reactsJson = const Value.absent(),
            Value<String?> attachmentJson = const Value.absent(),
            Value<String?> replyPreviewJson = const Value.absent(),
            Value<bool> forwarded = const Value.absent(),
            Value<int?> editedAt = const Value.absent(),
            Value<String?> linkPreviewJson = const Value.absent(),
          }) =>
              MessagesCompanion.insert(
            localId: localId,
            clientKey: clientKey,
            serverMessageId: serverMessageId,
            roomId: roomId,
            serverSeq: serverSeq,
            senderId: senderId,
            kind: kind,
            systemEvent: systemEvent,
            systemMetaJson: systemMetaJson,
            type: type,
            body: body,
            replyToClientKey: replyToClientKey,
            createdAtClient: createdAtClient,
            serverCreatedAt: serverCreatedAt,
            state: state,
            deleteState: deleteState,
            serverStatus: serverStatus,
            reactsJson: reactsJson,
            attachmentJson: attachmentJson,
            replyPreviewJson: replyPreviewJson,
            forwarded: forwarded,
            editedAt: editedAt,
            linkPreviewJson: linkPreviewJson,
          ),
          withReferenceMapper: (p0) => p0
              .map((e) =>
                  (e.readTable(table), $$MessagesTableReferences(db, table, e)))
              .toList(),
          prefetchHooksCallback: ({roomId = false}) {
            return PrefetchHooks(
              db: db,
              explicitlyWatchedTables: [],
              addJoins: <
                  T extends TableManagerState<
                      dynamic,
                      dynamic,
                      dynamic,
                      dynamic,
                      dynamic,
                      dynamic,
                      dynamic,
                      dynamic,
                      dynamic,
                      dynamic,
                      dynamic>>(state) {
                if (roomId) {
                  state = state.withJoin(
                    currentTable: table,
                    currentColumn: table.roomId,
                    referencedTable: $$MessagesTableReferences._roomIdTable(db),
                    referencedColumn:
                        $$MessagesTableReferences._roomIdTable(db).localId,
                  ) as T;
                }

                return state;
              },
              getPrefetchedDataCallback: (items) async {
                return [];
              },
            );
          },
        ));
}

typedef $$MessagesTableProcessedTableManager = ProcessedTableManager<
    _$AppDatabase,
    $MessagesTable,
    Message,
    $$MessagesTableFilterComposer,
    $$MessagesTableOrderingComposer,
    $$MessagesTableAnnotationComposer,
    $$MessagesTableCreateCompanionBuilder,
    $$MessagesTableUpdateCompanionBuilder,
    (Message, $$MessagesTableReferences),
    Message,
    PrefetchHooks Function({bool roomId})>;
typedef $$OutboxTableCreateCompanionBuilder = OutboxCompanion Function({
  Value<int> localId,
  required OutboxOpType opType,
  required String clientKey,
  required int roomId,
  required String payloadJson,
  Value<String?> mediaLocalRef,
  Value<int> attempts,
  Value<int?> nextRetryAt,
  Value<String?> lastError,
  required int createdAt,
});
typedef $$OutboxTableUpdateCompanionBuilder = OutboxCompanion Function({
  Value<int> localId,
  Value<OutboxOpType> opType,
  Value<String> clientKey,
  Value<int> roomId,
  Value<String> payloadJson,
  Value<String?> mediaLocalRef,
  Value<int> attempts,
  Value<int?> nextRetryAt,
  Value<String?> lastError,
  Value<int> createdAt,
});

class $$OutboxTableFilterComposer
    extends Composer<_$AppDatabase, $OutboxTable> {
  $$OutboxTableFilterComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  ColumnFilters<int> get localId => $composableBuilder(
      column: $table.localId, builder: (column) => ColumnFilters(column));

  ColumnWithTypeConverterFilters<OutboxOpType, OutboxOpType, int> get opType =>
      $composableBuilder(
          column: $table.opType,
          builder: (column) => ColumnWithTypeConverterFilters(column));

  ColumnFilters<String> get clientKey => $composableBuilder(
      column: $table.clientKey, builder: (column) => ColumnFilters(column));

  ColumnFilters<int> get roomId => $composableBuilder(
      column: $table.roomId, builder: (column) => ColumnFilters(column));

  ColumnFilters<String> get payloadJson => $composableBuilder(
      column: $table.payloadJson, builder: (column) => ColumnFilters(column));

  ColumnFilters<String> get mediaLocalRef => $composableBuilder(
      column: $table.mediaLocalRef, builder: (column) => ColumnFilters(column));

  ColumnFilters<int> get attempts => $composableBuilder(
      column: $table.attempts, builder: (column) => ColumnFilters(column));

  ColumnFilters<int> get nextRetryAt => $composableBuilder(
      column: $table.nextRetryAt, builder: (column) => ColumnFilters(column));

  ColumnFilters<String> get lastError => $composableBuilder(
      column: $table.lastError, builder: (column) => ColumnFilters(column));

  ColumnFilters<int> get createdAt => $composableBuilder(
      column: $table.createdAt, builder: (column) => ColumnFilters(column));
}

class $$OutboxTableOrderingComposer
    extends Composer<_$AppDatabase, $OutboxTable> {
  $$OutboxTableOrderingComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  ColumnOrderings<int> get localId => $composableBuilder(
      column: $table.localId, builder: (column) => ColumnOrderings(column));

  ColumnOrderings<int> get opType => $composableBuilder(
      column: $table.opType, builder: (column) => ColumnOrderings(column));

  ColumnOrderings<String> get clientKey => $composableBuilder(
      column: $table.clientKey, builder: (column) => ColumnOrderings(column));

  ColumnOrderings<int> get roomId => $composableBuilder(
      column: $table.roomId, builder: (column) => ColumnOrderings(column));

  ColumnOrderings<String> get payloadJson => $composableBuilder(
      column: $table.payloadJson, builder: (column) => ColumnOrderings(column));

  ColumnOrderings<String> get mediaLocalRef => $composableBuilder(
      column: $table.mediaLocalRef,
      builder: (column) => ColumnOrderings(column));

  ColumnOrderings<int> get attempts => $composableBuilder(
      column: $table.attempts, builder: (column) => ColumnOrderings(column));

  ColumnOrderings<int> get nextRetryAt => $composableBuilder(
      column: $table.nextRetryAt, builder: (column) => ColumnOrderings(column));

  ColumnOrderings<String> get lastError => $composableBuilder(
      column: $table.lastError, builder: (column) => ColumnOrderings(column));

  ColumnOrderings<int> get createdAt => $composableBuilder(
      column: $table.createdAt, builder: (column) => ColumnOrderings(column));
}

class $$OutboxTableAnnotationComposer
    extends Composer<_$AppDatabase, $OutboxTable> {
  $$OutboxTableAnnotationComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  GeneratedColumn<int> get localId =>
      $composableBuilder(column: $table.localId, builder: (column) => column);

  GeneratedColumnWithTypeConverter<OutboxOpType, int> get opType =>
      $composableBuilder(column: $table.opType, builder: (column) => column);

  GeneratedColumn<String> get clientKey =>
      $composableBuilder(column: $table.clientKey, builder: (column) => column);

  GeneratedColumn<int> get roomId =>
      $composableBuilder(column: $table.roomId, builder: (column) => column);

  GeneratedColumn<String> get payloadJson => $composableBuilder(
      column: $table.payloadJson, builder: (column) => column);

  GeneratedColumn<String> get mediaLocalRef => $composableBuilder(
      column: $table.mediaLocalRef, builder: (column) => column);

  GeneratedColumn<int> get attempts =>
      $composableBuilder(column: $table.attempts, builder: (column) => column);

  GeneratedColumn<int> get nextRetryAt => $composableBuilder(
      column: $table.nextRetryAt, builder: (column) => column);

  GeneratedColumn<String> get lastError =>
      $composableBuilder(column: $table.lastError, builder: (column) => column);

  GeneratedColumn<int> get createdAt =>
      $composableBuilder(column: $table.createdAt, builder: (column) => column);
}

class $$OutboxTableTableManager extends RootTableManager<
    _$AppDatabase,
    $OutboxTable,
    OutboxData,
    $$OutboxTableFilterComposer,
    $$OutboxTableOrderingComposer,
    $$OutboxTableAnnotationComposer,
    $$OutboxTableCreateCompanionBuilder,
    $$OutboxTableUpdateCompanionBuilder,
    (OutboxData, BaseReferences<_$AppDatabase, $OutboxTable, OutboxData>),
    OutboxData,
    PrefetchHooks Function()> {
  $$OutboxTableTableManager(_$AppDatabase db, $OutboxTable table)
      : super(TableManagerState(
          db: db,
          table: table,
          createFilteringComposer: () =>
              $$OutboxTableFilterComposer($db: db, $table: table),
          createOrderingComposer: () =>
              $$OutboxTableOrderingComposer($db: db, $table: table),
          createComputedFieldComposer: () =>
              $$OutboxTableAnnotationComposer($db: db, $table: table),
          updateCompanionCallback: ({
            Value<int> localId = const Value.absent(),
            Value<OutboxOpType> opType = const Value.absent(),
            Value<String> clientKey = const Value.absent(),
            Value<int> roomId = const Value.absent(),
            Value<String> payloadJson = const Value.absent(),
            Value<String?> mediaLocalRef = const Value.absent(),
            Value<int> attempts = const Value.absent(),
            Value<int?> nextRetryAt = const Value.absent(),
            Value<String?> lastError = const Value.absent(),
            Value<int> createdAt = const Value.absent(),
          }) =>
              OutboxCompanion(
            localId: localId,
            opType: opType,
            clientKey: clientKey,
            roomId: roomId,
            payloadJson: payloadJson,
            mediaLocalRef: mediaLocalRef,
            attempts: attempts,
            nextRetryAt: nextRetryAt,
            lastError: lastError,
            createdAt: createdAt,
          ),
          createCompanionCallback: ({
            Value<int> localId = const Value.absent(),
            required OutboxOpType opType,
            required String clientKey,
            required int roomId,
            required String payloadJson,
            Value<String?> mediaLocalRef = const Value.absent(),
            Value<int> attempts = const Value.absent(),
            Value<int?> nextRetryAt = const Value.absent(),
            Value<String?> lastError = const Value.absent(),
            required int createdAt,
          }) =>
              OutboxCompanion.insert(
            localId: localId,
            opType: opType,
            clientKey: clientKey,
            roomId: roomId,
            payloadJson: payloadJson,
            mediaLocalRef: mediaLocalRef,
            attempts: attempts,
            nextRetryAt: nextRetryAt,
            lastError: lastError,
            createdAt: createdAt,
          ),
          withReferenceMapper: (p0) => p0
              .map((e) => (e.readTable(table), BaseReferences(db, table, e)))
              .toList(),
          prefetchHooksCallback: null,
        ));
}

typedef $$OutboxTableProcessedTableManager = ProcessedTableManager<
    _$AppDatabase,
    $OutboxTable,
    OutboxData,
    $$OutboxTableFilterComposer,
    $$OutboxTableOrderingComposer,
    $$OutboxTableAnnotationComposer,
    $$OutboxTableCreateCompanionBuilder,
    $$OutboxTableUpdateCompanionBuilder,
    (OutboxData, BaseReferences<_$AppDatabase, $OutboxTable, OutboxData>),
    OutboxData,
    PrefetchHooks Function()>;
typedef $$MediaUploadsTableCreateCompanionBuilder = MediaUploadsCompanion
    Function({
  required String clientKey,
  required String localPath,
  Value<String?> remoteUrl,
  Value<String?> thumbLocalPath,
  Value<String?> thumbRemoteUrl,
  required MediaUploadState uploadState,
  Value<int> bytesSent,
  Value<int> rowid,
});
typedef $$MediaUploadsTableUpdateCompanionBuilder = MediaUploadsCompanion
    Function({
  Value<String> clientKey,
  Value<String> localPath,
  Value<String?> remoteUrl,
  Value<String?> thumbLocalPath,
  Value<String?> thumbRemoteUrl,
  Value<MediaUploadState> uploadState,
  Value<int> bytesSent,
  Value<int> rowid,
});

class $$MediaUploadsTableFilterComposer
    extends Composer<_$AppDatabase, $MediaUploadsTable> {
  $$MediaUploadsTableFilterComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  ColumnFilters<String> get clientKey => $composableBuilder(
      column: $table.clientKey, builder: (column) => ColumnFilters(column));

  ColumnFilters<String> get localPath => $composableBuilder(
      column: $table.localPath, builder: (column) => ColumnFilters(column));

  ColumnFilters<String> get remoteUrl => $composableBuilder(
      column: $table.remoteUrl, builder: (column) => ColumnFilters(column));

  ColumnFilters<String> get thumbLocalPath => $composableBuilder(
      column: $table.thumbLocalPath,
      builder: (column) => ColumnFilters(column));

  ColumnFilters<String> get thumbRemoteUrl => $composableBuilder(
      column: $table.thumbRemoteUrl,
      builder: (column) => ColumnFilters(column));

  ColumnWithTypeConverterFilters<MediaUploadState, MediaUploadState, int>
      get uploadState => $composableBuilder(
          column: $table.uploadState,
          builder: (column) => ColumnWithTypeConverterFilters(column));

  ColumnFilters<int> get bytesSent => $composableBuilder(
      column: $table.bytesSent, builder: (column) => ColumnFilters(column));
}

class $$MediaUploadsTableOrderingComposer
    extends Composer<_$AppDatabase, $MediaUploadsTable> {
  $$MediaUploadsTableOrderingComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  ColumnOrderings<String> get clientKey => $composableBuilder(
      column: $table.clientKey, builder: (column) => ColumnOrderings(column));

  ColumnOrderings<String> get localPath => $composableBuilder(
      column: $table.localPath, builder: (column) => ColumnOrderings(column));

  ColumnOrderings<String> get remoteUrl => $composableBuilder(
      column: $table.remoteUrl, builder: (column) => ColumnOrderings(column));

  ColumnOrderings<String> get thumbLocalPath => $composableBuilder(
      column: $table.thumbLocalPath,
      builder: (column) => ColumnOrderings(column));

  ColumnOrderings<String> get thumbRemoteUrl => $composableBuilder(
      column: $table.thumbRemoteUrl,
      builder: (column) => ColumnOrderings(column));

  ColumnOrderings<int> get uploadState => $composableBuilder(
      column: $table.uploadState, builder: (column) => ColumnOrderings(column));

  ColumnOrderings<int> get bytesSent => $composableBuilder(
      column: $table.bytesSent, builder: (column) => ColumnOrderings(column));
}

class $$MediaUploadsTableAnnotationComposer
    extends Composer<_$AppDatabase, $MediaUploadsTable> {
  $$MediaUploadsTableAnnotationComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  GeneratedColumn<String> get clientKey =>
      $composableBuilder(column: $table.clientKey, builder: (column) => column);

  GeneratedColumn<String> get localPath =>
      $composableBuilder(column: $table.localPath, builder: (column) => column);

  GeneratedColumn<String> get remoteUrl =>
      $composableBuilder(column: $table.remoteUrl, builder: (column) => column);

  GeneratedColumn<String> get thumbLocalPath => $composableBuilder(
      column: $table.thumbLocalPath, builder: (column) => column);

  GeneratedColumn<String> get thumbRemoteUrl => $composableBuilder(
      column: $table.thumbRemoteUrl, builder: (column) => column);

  GeneratedColumnWithTypeConverter<MediaUploadState, int> get uploadState =>
      $composableBuilder(
          column: $table.uploadState, builder: (column) => column);

  GeneratedColumn<int> get bytesSent =>
      $composableBuilder(column: $table.bytesSent, builder: (column) => column);
}

class $$MediaUploadsTableTableManager extends RootTableManager<
    _$AppDatabase,
    $MediaUploadsTable,
    MediaUpload,
    $$MediaUploadsTableFilterComposer,
    $$MediaUploadsTableOrderingComposer,
    $$MediaUploadsTableAnnotationComposer,
    $$MediaUploadsTableCreateCompanionBuilder,
    $$MediaUploadsTableUpdateCompanionBuilder,
    (
      MediaUpload,
      BaseReferences<_$AppDatabase, $MediaUploadsTable, MediaUpload>
    ),
    MediaUpload,
    PrefetchHooks Function()> {
  $$MediaUploadsTableTableManager(_$AppDatabase db, $MediaUploadsTable table)
      : super(TableManagerState(
          db: db,
          table: table,
          createFilteringComposer: () =>
              $$MediaUploadsTableFilterComposer($db: db, $table: table),
          createOrderingComposer: () =>
              $$MediaUploadsTableOrderingComposer($db: db, $table: table),
          createComputedFieldComposer: () =>
              $$MediaUploadsTableAnnotationComposer($db: db, $table: table),
          updateCompanionCallback: ({
            Value<String> clientKey = const Value.absent(),
            Value<String> localPath = const Value.absent(),
            Value<String?> remoteUrl = const Value.absent(),
            Value<String?> thumbLocalPath = const Value.absent(),
            Value<String?> thumbRemoteUrl = const Value.absent(),
            Value<MediaUploadState> uploadState = const Value.absent(),
            Value<int> bytesSent = const Value.absent(),
            Value<int> rowid = const Value.absent(),
          }) =>
              MediaUploadsCompanion(
            clientKey: clientKey,
            localPath: localPath,
            remoteUrl: remoteUrl,
            thumbLocalPath: thumbLocalPath,
            thumbRemoteUrl: thumbRemoteUrl,
            uploadState: uploadState,
            bytesSent: bytesSent,
            rowid: rowid,
          ),
          createCompanionCallback: ({
            required String clientKey,
            required String localPath,
            Value<String?> remoteUrl = const Value.absent(),
            Value<String?> thumbLocalPath = const Value.absent(),
            Value<String?> thumbRemoteUrl = const Value.absent(),
            required MediaUploadState uploadState,
            Value<int> bytesSent = const Value.absent(),
            Value<int> rowid = const Value.absent(),
          }) =>
              MediaUploadsCompanion.insert(
            clientKey: clientKey,
            localPath: localPath,
            remoteUrl: remoteUrl,
            thumbLocalPath: thumbLocalPath,
            thumbRemoteUrl: thumbRemoteUrl,
            uploadState: uploadState,
            bytesSent: bytesSent,
            rowid: rowid,
          ),
          withReferenceMapper: (p0) => p0
              .map((e) => (e.readTable(table), BaseReferences(db, table, e)))
              .toList(),
          prefetchHooksCallback: null,
        ));
}

typedef $$MediaUploadsTableProcessedTableManager = ProcessedTableManager<
    _$AppDatabase,
    $MediaUploadsTable,
    MediaUpload,
    $$MediaUploadsTableFilterComposer,
    $$MediaUploadsTableOrderingComposer,
    $$MediaUploadsTableAnnotationComposer,
    $$MediaUploadsTableCreateCompanionBuilder,
    $$MediaUploadsTableUpdateCompanionBuilder,
    (
      MediaUpload,
      BaseReferences<_$AppDatabase, $MediaUploadsTable, MediaUpload>
    ),
    MediaUpload,
    PrefetchHooks Function()>;
typedef $$SyncStateTableCreateCompanionBuilder = SyncStateCompanion Function({
  Value<int> roomId,
  Value<int> lastKnownSeq,
});
typedef $$SyncStateTableUpdateCompanionBuilder = SyncStateCompanion Function({
  Value<int> roomId,
  Value<int> lastKnownSeq,
});

class $$SyncStateTableFilterComposer
    extends Composer<_$AppDatabase, $SyncStateTable> {
  $$SyncStateTableFilterComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  ColumnFilters<int> get roomId => $composableBuilder(
      column: $table.roomId, builder: (column) => ColumnFilters(column));

  ColumnFilters<int> get lastKnownSeq => $composableBuilder(
      column: $table.lastKnownSeq, builder: (column) => ColumnFilters(column));
}

class $$SyncStateTableOrderingComposer
    extends Composer<_$AppDatabase, $SyncStateTable> {
  $$SyncStateTableOrderingComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  ColumnOrderings<int> get roomId => $composableBuilder(
      column: $table.roomId, builder: (column) => ColumnOrderings(column));

  ColumnOrderings<int> get lastKnownSeq => $composableBuilder(
      column: $table.lastKnownSeq,
      builder: (column) => ColumnOrderings(column));
}

class $$SyncStateTableAnnotationComposer
    extends Composer<_$AppDatabase, $SyncStateTable> {
  $$SyncStateTableAnnotationComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  GeneratedColumn<int> get roomId =>
      $composableBuilder(column: $table.roomId, builder: (column) => column);

  GeneratedColumn<int> get lastKnownSeq => $composableBuilder(
      column: $table.lastKnownSeq, builder: (column) => column);
}

class $$SyncStateTableTableManager extends RootTableManager<
    _$AppDatabase,
    $SyncStateTable,
    SyncStateData,
    $$SyncStateTableFilterComposer,
    $$SyncStateTableOrderingComposer,
    $$SyncStateTableAnnotationComposer,
    $$SyncStateTableCreateCompanionBuilder,
    $$SyncStateTableUpdateCompanionBuilder,
    (
      SyncStateData,
      BaseReferences<_$AppDatabase, $SyncStateTable, SyncStateData>
    ),
    SyncStateData,
    PrefetchHooks Function()> {
  $$SyncStateTableTableManager(_$AppDatabase db, $SyncStateTable table)
      : super(TableManagerState(
          db: db,
          table: table,
          createFilteringComposer: () =>
              $$SyncStateTableFilterComposer($db: db, $table: table),
          createOrderingComposer: () =>
              $$SyncStateTableOrderingComposer($db: db, $table: table),
          createComputedFieldComposer: () =>
              $$SyncStateTableAnnotationComposer($db: db, $table: table),
          updateCompanionCallback: ({
            Value<int> roomId = const Value.absent(),
            Value<int> lastKnownSeq = const Value.absent(),
          }) =>
              SyncStateCompanion(
            roomId: roomId,
            lastKnownSeq: lastKnownSeq,
          ),
          createCompanionCallback: ({
            Value<int> roomId = const Value.absent(),
            Value<int> lastKnownSeq = const Value.absent(),
          }) =>
              SyncStateCompanion.insert(
            roomId: roomId,
            lastKnownSeq: lastKnownSeq,
          ),
          withReferenceMapper: (p0) => p0
              .map((e) => (e.readTable(table), BaseReferences(db, table, e)))
              .toList(),
          prefetchHooksCallback: null,
        ));
}

typedef $$SyncStateTableProcessedTableManager = ProcessedTableManager<
    _$AppDatabase,
    $SyncStateTable,
    SyncStateData,
    $$SyncStateTableFilterComposer,
    $$SyncStateTableOrderingComposer,
    $$SyncStateTableAnnotationComposer,
    $$SyncStateTableCreateCompanionBuilder,
    $$SyncStateTableUpdateCompanionBuilder,
    (
      SyncStateData,
      BaseReferences<_$AppDatabase, $SyncStateTable, SyncStateData>
    ),
    SyncStateData,
    PrefetchHooks Function()>;

class $AppDatabaseManager {
  final _$AppDatabase _db;
  $AppDatabaseManager(this._db);
  $$RoomsTableTableManager get rooms =>
      $$RoomsTableTableManager(_db, _db.rooms);
  $$MessagesTableTableManager get messages =>
      $$MessagesTableTableManager(_db, _db.messages);
  $$OutboxTableTableManager get outbox =>
      $$OutboxTableTableManager(_db, _db.outbox);
  $$MediaUploadsTableTableManager get mediaUploads =>
      $$MediaUploadsTableTableManager(_db, _db.mediaUploads);
  $$SyncStateTableTableManager get syncState =>
      $$SyncStateTableTableManager(_db, _db.syncState);
}

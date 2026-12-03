import 'package:drift/drift.dart';
import 'package:general/src/features/chats/domain/shared_room_wire.dart';
import 'package:general/src/features/chats/common/link_preview.dart';
import 'package:general/src/features/chats/common/message_edit.dart' show EditWindows;
import 'package:general/src/features/chats/data/local/app_database.dart';
import 'package:general/src/features/chats/data/local/db_contention.dart';
import 'package:general/src/features/chats/data/local/daos/messages_dao.dart';
import 'package:general/src/features/chats/data/local/daos/rooms_dao.dart';
import 'package:general/src/features/chats/data/local/daos/sync_state_dao.dart';
import 'package:general/src/features/chats/data/local/tables/chat_tables.dart';
import 'package:general/src/features/chats/data/engine/chat_http.dart';
import 'package:general/src/features/chats/data/engine/in_app_chat_notifier.dart';
import 'package:general/src/features/chats/data/engine/realtime_message_mapper.dart';
import 'package:general/src/core/model/my_data_model.dart';

class SyncEngine {
  SyncEngine({
    required RealtimeHttp http,
    required MessagesDao messagesDao,
    required RoomsDao roomsDao,
    required SyncStateDao syncStateDao,
    required SinceSeqUrlBuilder sinceSeqUrl,
    BeforeSeqUrlBuilder? beforeSeqUrl,
    String? roomsListUrl,
    RealtimeMessageMapper mapper = const RealtimeMessageMapper(),
    RecoverableDbErrorReporter? onRecoverableDbError,
  })  : _http = http,
        _messagesDao = messagesDao,
        _roomsDao = roomsDao,
        _syncStateDao = syncStateDao,
        _sinceSeqUrl = sinceSeqUrl,
        _beforeSeqUrl = beforeSeqUrl,
        _roomsListUrl = roomsListUrl,
        _mapper = mapper,
        _onRecoverableDbError = onRecoverableDbError;

  final RealtimeHttp _http;
  final SinceSeqUrlBuilder _sinceSeqUrl;
  final BeforeSeqUrlBuilder? _beforeSeqUrl;
  final String? _roomsListUrl;
  final MessagesDao _messagesDao;
  final RoomsDao _roomsDao;
  final SyncStateDao _syncStateDao;
  final RealtimeMessageMapper _mapper;
  final RecoverableDbErrorReporter? _onRecoverableDbError;

  Future<int> _guardedAgainstLock(
    String context,
    Future<int> Function() body,
  ) async {
    try {
      return await body();
    } catch (e, s) {
      if (!isDbLockedError(e)) rethrow;
      _onRecoverableDbError?.call(
          e, s, 'SyncEngine.$context: database locked — retried on next sync');
      return 0;
    }
  }

  bool _roomsListInFlight = false;
  bool _phantomsPurged = false;

  final Set<int> _inFlight = <int>{};
  final Set<int> _askedAgain = <int>{};

  /// One read of a room at a time. A call that comes while the room is being read is not lost: the read in hand may have started before the change the
  /// call tells of (the signal of an edit), so the room is read once more when the read in hand ends, from the cursor as it is by then.
  Future<int> _readOnce(int roomLocalId, int serverRoomId, Future<int> Function() first) async {
    if (_inFlight.contains(roomLocalId)) {
      _askedAgain.add(roomLocalId);
      return 0;
    }
    _inFlight.add(roomLocalId);
    try {
      var applied = await first();
      while (_askedAgain.remove(roomLocalId)) {
        applied += await _guardedAgainstLock(
          'readAgain',
          () async => _fetchAndApply(
            roomLocalId: roomLocalId,
            serverRoomId: serverRoomId,
            sinceSeq: await _recoveryCursor(roomLocalId),
          ),
        );
      }
      return applied;
    } finally {
      _inFlight.remove(roomLocalId);
      _askedAgain.remove(roomLocalId);
    }
  }

  Future<int> syncRoom({
    required int roomLocalId,
    required int serverRoomId,
  }) async {
    if (serverRoomId <= 0) return 0;
    return _readOnce(
      roomLocalId,
      serverRoomId,
      () => _guardedAgainstLock('syncRoom', () async {
        final sinceSeq = await _recoveryCursor(roomLocalId);
        return _fetchAndApply(
          roomLocalId: roomLocalId,
          serverRoomId: serverRoomId,
          sinceSeq: sinceSeq,
        );
      }),
    );
  }

  Future<int> backfillLatest({
    required int roomLocalId,
    required int serverRoomId,
    int limit = 50,
  }) async {
    if (serverRoomId <= 0) return 0;
    final builder = _beforeSeqUrl;
    if (builder == null) return 0;
    try {
      final response =
          await _http.get(builder(serverRoomId, 2147483647, limit: limit));
      final items = _extractList(response.data);
      var applied = 0;
      for (final raw in items) {
        if (raw is! Map) continue;
        final companion = _mapper.toCompanion(
          Map<String, dynamic>.from(raw),
          roomLocalId: roomLocalId,
        );
        if (companion == null) continue;
        try {
          await _messagesDao.upsertFromServer(companion);
          applied++;
        } catch (_) {}
      }
      return applied;
    } catch (_) {
      return 0;
    }
  }

  Future<int> syncRoomsList() async {
    final url = _roomsListUrl;
    if (url == null || _roomsListInFlight) return 0;
    _roomsListInFlight = true;
    try {
      return await _guardedAgainstLock('syncRoomsList', () async {
        if (!_phantomsPurged) {
          _phantomsPurged = true;
          try {
            await _messagesDao.purgePhantomMessages();
          } catch (_) {}
        }
        final response = await _http.get(url);
        final items = _extractList(response.data);
        var applied = 0;
        try {
          await _roomsDao.transaction(() async {
            for (final raw in items) {
              if (raw is! Map) continue;
              await _applyRoomHeader(Map<String, dynamic>.from(raw));
              applied++;
            }
          });
        } on CouldNotRollBackException {
          return 0;
        }
        try {
          await _roomsDao.deleteOrphanDmRooms();
        } catch (_) {}
        if (_listIsComplete(response.data)) {
          try {
            await _roomsDao.deleteRoomsServerNoLongerLists(
              {
                for (final raw in items)
                  if (raw is Map && _asInt(raw['room_id']) != null) _asInt(raw['room_id'])!,
              },
              openPeerUserId: InAppChatNotifier.instance.activePeerUserId,
              openServerRoomId: InAppChatNotifier.instance.activeGroupRoomId,
            );
          } catch (_) {}
        }
        return applied;
      });
    } catch (e, s) {
      _onRecoverableDbError?.call(e, s, 'SyncEngine.syncRoomsList: failed - the list is fetched again on the next sync');
      return 0;
    } finally {
      _roomsListInFlight = false;
    }
  }

  Future<RoomsPage> syncRoomsPage({int? beforeRoomId, int limit = 50}) async {
    final url = _roomsListUrl;
    if (url == null) return const RoomsPage(applied: 0);
    final sep = url.contains('?') ? '&' : '?';
    final response = await _http.get(
      '$url${sep}limit=$limit'
      '${beforeRoomId == null ? '' : '&before_room_id=$beforeRoomId'}',
    );
    final items = _extractList(response.data);
    var applied = 0;
    await _roomsDao.transaction(() async {
      for (final raw in items) {
        if (raw is! Map) continue;
        await _applyRoomHeader(Map<String, dynamic>.from(raw));
        applied++;
      }
    });
    int? next;
    int? total;
    final body = response.data;
    if (body is Map && body['paginates'] is Map) {
      final p = body['paginates'] as Map;
      if (p['has_more'] == true) next = _asInt(p['next_before_room_id']);
      total = _asInt(p['total_rooms']);
    }
    return RoomsPage(applied: applied, nextBeforeRoomId: next, total: total);
  }

  Future<HistoryPage> downloadHistoryPage({
    required int roomLocalId,
    required int serverRoomId,
    int limit = 100,
  }) async {
    final builder = _beforeSeqUrl;
    if (builder == null || serverRoomId <= 0) {
      return const HistoryPage(applied: 0, hasMore: false);
    }
    final oldest = await _messagesDao.minServerSeq(roomLocalId);
    if (oldest != null && oldest <= 1) {
      return const HistoryPage(applied: 0, hasMore: false);
    }
    final response =
        await _http.get(builder(serverRoomId, oldest ?? 2147483647, limit: limit));
    final items = _extractList(response.data);
    var applied = 0;
    await _messagesDao.transaction(() async {
      for (final raw in items) {
        if (raw is! Map) continue;
        final companion = _mapper.toCompanion(
          Map<String, dynamic>.from(raw),
          roomLocalId: roomLocalId,
          myUserId: MyDataModel.getInstance().id,
        );
        if (companion == null) continue;
        try {
          await _messagesDao.upsertFromServer(companion);
          applied++;
        } catch (_) {}
      }
    });
    return HistoryPage(
      applied: applied,
      hasMore: items.length >= limit && applied > 0,
    );
  }

  Future<void> _applyRoomHeader(Map<String, dynamic> json) async {
    final serverRoomId = _asInt(json['room_id']);
    if (serverRoomId == null) return;

    final kind = SharedRoomWire.kindOf(json);
    final isGroup = kind != null;
    final group = SharedRoomWire.blockOf(json, kind);

    final title = isGroup
        ? (group == null ? null : group['name']?.toString())
        : json['title']?.toString();
    final avatar = isGroup
        ? (group == null ? null : group['avatar']?.toString())
        : json['avatar']?.toString();
    final peerUserId = isGroup ? null : _asInt(json['peer_user_id']);
    final groupId = (isGroup && group != null) ? _asInt(group['id']) : null;
    final memberCount =
        (isGroup && group != null) ? (_asInt(group['members_count']) ?? 0) : 0;
    final hideMembersCount = isGroup && group != null && (group['hide_members_count'] == true || group['hide_members_count'] == 1);
    final myRole = json['my_role']?.toString();
    final lastSeq = _asInt(json['last_seq']) ?? 0;
    final clearedSeq = _asInt(json['cleared_seq']) ?? 0;
    final myLastReadSeq = _asInt(json['my_last_read_seq']) ?? 0;
    final unread = lastSeq > myLastReadSeq ? lastSeq - myLastReadSeq : 0;

    final lastMsgJson = json['last_message'] is Map
        ? Map<String, dynamic>.from(json['last_message'])
        : null;

    var updatedAt = (lastMsgJson != null
            ? _epochOf(lastMsgJson['server_created_at'] ?? lastMsgJson['created_at'])
            : null) ??
        _epochOf(json['last_message_at']) ??
        _epochOf(json['updated_at']) ??
        DateTime.now().millisecondsSinceEpoch;

    /// A list answered from before my send does not know the message yet: while mine waits for the server and the answer ends at the
    /// seq the phone already holds (nothing newer came from the server), the row keeps its place at the top and its words. Compared by seq and
    /// state, never by the two clocks; read and written in one transaction so a send acknowledged meanwhile cannot be written over.
    var keepMyPending = false;
    late final int localId;
    await _roomsDao.transaction(() async {
      final held = await _roomsDao.findByServerRoomId(serverRoomId);
      final heldLast = held?.lastMessageLocalId;
      if (held != null && heldLast != null && lastSeq <= held.lastServerSeq) {
        final mine = await _messagesDao.findByLocalId(heldLast);
        if (mine != null && mine.state == MessageState.pending) {
          keepMyPending = true;
          updatedAt = held.updatedAt ?? updatedAt;
        }
      }
      localId = await _roomsDao.upsertByServerRoomId(RoomsCompanion(
        serverRoomId: Value(serverRoomId),
        type: Value(kind ?? RoomType.dm),
        title: title == null ? const Value.absent() : Value(title),
        avatarUrl: avatar == null ? const Value.absent() : Value(avatar),
        peerUserId: peerUserId == null ? const Value.absent() : Value(peerUserId),
        groupId: groupId == null ? const Value.absent() : Value(groupId),
        memberCount: Value(memberCount),
        hideMembersCount: Value(hideMembersCount),
        myRole: myRole == null ? const Value.absent() : Value(myRole),
        lastServerSeq: Value(lastSeq),
        myLastReadSeq: Value(myLastReadSeq),
        unreadCount: Value(unread),
        pinnedAt: Value(_epochOf(json['pinned_at'])),
        updatedAt: Value(updatedAt),
      ));
    });

    if (clearedSeq > 0) await _roomsDao.clearHistory(localId, throughSeq: clearedSeq);

    if (lastMsgJson != null) {
      final companion = _mapper.toCompanion(lastMsgJson, roomLocalId: localId);
      if (companion != null) {
        try {
          await _messagesDao.upsertFromServer(companion);
          final msgLocalId = await _resolveLocalId(lastMsgJson, localId);
          if (msgLocalId != null && !keepMyPending) {
            await _roomsDao.updateRoom(
              localId,
              RoomsCompanion(lastMessageLocalId: Value(msgLocalId)),
            );
            await _roomsDao.refreshLastMessagePreview(localId);
            final listSender = lastMsgJson['sender_name']?.toString();
            if (listSender != null && listSender.isNotEmpty) {
              await _roomsDao.updateRoom(localId, RoomsCompanion(lastPreviewSenderName: Value(listSender)));
            }
          }
        } catch (_) {
        }
      }
    }
  }

  static int? _epochOf(dynamic v) {
    if (v == null) return null;
    if (v is int) return v;
    if (v is num) return v.toInt();
    final parsed = DateTime.tryParse(v.toString());
    return parsed?.millisecondsSinceEpoch;
  }

  Future<int> fillGap({
    required int roomLocalId,
    required int serverRoomId,
    required int expectedAfterSeq,
    required int beforeMax,
  }) async {
    if (serverRoomId <= 0) return 0;
    if (expectedAfterSeq <= beforeMax + 1) return 0;
    return _guardedAgainstLock(
      'fillGap',
      () => _fetchAndApply(
        roomLocalId: roomLocalId,
        serverRoomId: serverRoomId,
        sinceSeq: beforeMax,
      ),
    );
  }

  /// Catch a room up after its channel was subscribed or the connection came back: Pusher keeps no history, so the missed
  /// messages are fetched over REST from the recovery cursor.
  ///
  /// Returns the number of messages applied.
  Future<int> catchUp({
    required int roomLocalId,
    required int serverRoomId,
  }) async {
    return _guardedAgainstLock('catchUp', () async {
      return syncRoomFrom(
        roomLocalId: roomLocalId,
        serverRoomId: serverRoomId,
        sinceSeq: await _recoveryCursor(roomLocalId),
      );
    });
  }

  /// The card a message got after it was sent (the server fetched the page later). My own channel is not encrypted, so it tells only which
  /// message has its card now: the message is read again (the one right after [serverSeq] - 1) and only its card is written, so the cursor,
  /// the unread count and the last message of the room stay where they are.
  Future<void> refreshCard({
    required int serverRoomId,
    required int serverMessageId,
    required int serverSeq,
  }) async {
    if (serverRoomId <= 0 || serverSeq < 1) return;
    final url = _sinceSeqUrl(serverRoomId, serverSeq - 1);
    final response = await _http.get('$url${url.contains('?') ? '&' : '?'}limit=1');
    for (final raw in _extractList(response.data)) {
      if (raw is! Map || _asInt(raw['id']) != serverMessageId) continue;
      final card = LinkPreview.encode(raw['link_preview']);
      if (card != null) await _messagesDao.setLinkPreviewByServerId(serverMessageId, card);
    }
  }

  Future<int> syncRoomFrom({
    required int roomLocalId,
    required int serverRoomId,
    required int sinceSeq,
  }) async {
    if (serverRoomId <= 0) return 0;
    return _readOnce(
      roomLocalId,
      serverRoomId,
      () => _guardedAgainstLock(
        'syncRoomFrom',
        () => _fetchAndApply(
          roomLocalId: roomLocalId,
          serverRoomId: serverRoomId,
          sinceSeq: sinceSeq,
        ),
      ),
    );
  }

  Future<int> _recoveryCursor(int roomLocalId) async {
    final localMax = await _messagesDao.maxServerSeq(roomLocalId) ?? 0;
    final state = await _syncStateDao.forRoom(roomLocalId);
    final cursor = state?.lastKnownSeq ?? 0;
    return localMax > cursor ? localMax : cursor;
  }

  /// Pull `?since_seq=N`, upsert every returned message, advance the cursor.
  Future<int> _fetchAndApply({
    required int roomLocalId,
    required int serverRoomId,
    required int sinceSeq,
  }) async {
    if (serverRoomId <= 0) return 0;
    final room = await _roomsDao.findByLocalId(roomLocalId);
    final editsFrom = room?.editsSyncedAt ?? 0;
    final url = _sinceSeqUrl(serverRoomId, sinceSeq);
    final response = await _http.get('$url${url.contains('?') ? '&' : '?'}edited_since=$editsFrom');
    final page = response.data is Map ? (response.data as Map)['paginates'] : null;
    if (page is Map) EditWindows.learn(room?.type, page['edit_window_minutes']);
    var next = await _applyEdits(roomLocalId, response.data);
    for (var page = 0; next != null && page < _maxEditPages; page++) {
      final more = await _http.get('$url${url.contains('?') ? '&' : '?'}edited_since=${next.seconds}&edited_after_id=${next.id}');
      next = await _applyEdits(roomLocalId, more.data);
    }
    final items = _extractList(response.data);
    if (items.isEmpty) return 0;

    var applied = 0;
    var maxSeq = sinceSeq;
    final roomBefore = await _roomsDao.findByLocalId(roomLocalId);
    final roomKnown = (roomBefore?.lastServerSeq ?? 0) > 0;
    final me = MyDataModel.getInstance().id;
    final notifier = InAppChatNotifier.instance;
    final isOpen = (notifier.activeGroupRoomId != null && notifier.activeGroupRoomId == serverRoomId) ||
        (notifier.activePeerUserId != null && notifier.activePeerUserId == roomBefore?.peerUserId);
    var newUnread = 0;
    int? newestLocalId;
    int? newestSeq;
    int? newestCreatedAt;
    String? newestSenderName;
    for (final raw in items) {
      if (raw is! Map) continue;
      final json = Map<String, dynamic>.from(raw);
      final companion = _mapper.toCompanion(
        json,
        roomLocalId: roomLocalId,
        myUserId: MyDataModel.getInstance().id,
      );
      if (companion == null) continue;
      try {
        final serverMessageId = companion.serverMessageId.present ? companion.serverMessageId.value : null;
        final isNewRow = serverMessageId == null || await _messagesDao.findByServerMessageId(serverMessageId) == null;
        await _messagesDao.upsertFromServer(companion);
        applied++;

        final seq =
            companion.serverSeq.present ? companion.serverSeq.value : null;
        final createdAt = companion.serverCreatedAt.present
            ? companion.serverCreatedAt.value
            : null;
        if (seq != null) {
          if (seq > maxSeq) maxSeq = seq;
          final from = companion.senderId.present ? companion.senderId.value : null;
          final isUser = !companion.kind.present || companion.kind.value == MessageKind.user;
          if (roomKnown && isNewRow && isUser && from != null && me != null && from != me && !isOpen) newUnread++;
          if (newestSeq == null || seq > newestSeq) {
            final localId = await _resolveLocalId(json, roomLocalId);
            if (localId != null) {
              newestLocalId = localId;
              newestSeq = seq;
              newestCreatedAt = createdAt;
              newestSenderName = json['sender_name']?.toString();
            }
          }
        }
      } catch (_) {
        continue;
      }
    }

    if (newestLocalId != null && newestSeq != null) {
      await _roomsDao.applyIncomingMessageMeta(
        roomLocalId: roomLocalId,
        lastMessageLocalId: newestLocalId,
        serverSeq: newestSeq,
        serverCreatedAt:
            newestCreatedAt ?? DateTime.now().millisecondsSinceEpoch,
        unreadDelta: newUnread,
        senderName: newestSenderName,
      );
    }

    if (maxSeq > sinceSeq) {
      await _syncStateDao.setCursor(
        roomId: roomLocalId,
        lastKnownSeq: maxSeq,
      );
    }
    return applied;
  }

  /// The messages this phone already holds whose text changed while it was away: the server sends them next to the new ones
  /// (`edits`) with the time it took before reading (`paginates.server_time`), which is the next question. When it says
  /// `edits_has_more` the answer was cut: the cursor (`edits_cursor`: the last edit's seconds and id) is stored (the server reads
  /// `>=`, so a restart from the seconds alone repeats at worst) and returned so the next ask goes on from that id.
  Future<({int seconds, int id})?> _applyEdits(int roomLocalId, dynamic data) async {
    if (data is! Map) return null;
    final edits = data['edits'];
    final page = data['paginates'];
    final serverTime = page is Map ? int.tryParse('${page['server_time']}') : null;
    if (edits is List) {
      for (final raw in edits) {
        if (raw is! Map) continue;
        final id = int.tryParse('${raw['id']}');
        final text = raw['message']?.toString();
        if (id == null || text == null) continue;
        await _messagesDao.applyEditByServerId(id, text, RealtimeMessageMapper.editedAtOf(raw['edited_at']),
            linkPreviewJson: MessagesDao.linkPreviewOfEdit(raw));
      }
      if (edits.isNotEmpty) await _roomsDao.refreshLastMessagePreview(roomLocalId);
    }
    final cursor = page is Map ? page['edits_cursor'] : null;
    if (page is Map && page['edits_has_more'] == true && cursor is Map) {
      final seconds = int.tryParse('${cursor['edited_at']}');
      final id = int.tryParse('${cursor['id']}');
      if (seconds != null && id != null) {
        await _roomsDao.setEditsSyncedAt(roomLocalId, seconds);
        return (seconds: seconds, id: id);
      }
      return null;
    }
    if (serverTime != null) await _roomsDao.setEditsSyncedAt(roomLocalId, serverTime);
    return null;
  }

  static const _maxEditPages = 20;

  Future<int?> _resolveLocalId(
    Map<String, dynamic> json,
    int roomLocalId,
  ) async {
    final clientKey = json['client_key']?.toString();
    if (clientKey != null && clientKey.isNotEmpty) {
      final row = await _messagesDao.findByClientKey(clientKey);
      if (row != null) return row.localId;
    }
    final sid = _mapper.serverRoomId(json);
    if (sid == null) {
      final id = _asInt(json['id']);
      if (id != null) {
        final row = await _messagesDao.findByServerMessageId(id);
        return row?.localId;
      }
    }
    final id = _asInt(json['id']);
    if (id != null) {
      final row = await _messagesDao.findByServerMessageId(id);
      return row?.localId;
    }
    return null;
  }

  static int? _asInt(dynamic v) {
    if (v == null) return null;
    if (v is int) return v;
    if (v is num) return v.toInt();
    return int.tryParse(v.toString());
  }

  /// True only when the server says this answer is the whole list (success, and no next page).
  static bool _listIsComplete(dynamic body) {
    if (body is! Map || body['success'] != true) return false;
    final page = body['paginates'];
    return page is Map && page['has_more'] == false;
  }

  static List<dynamic> _extractList(dynamic body) {
    if (body is List) return body;
    if (body is Map) {
      final data = body['data'] ?? body['messages'];
      if (data is List) return data;
      if (data is Map && data['messages'] is List) {
        return data['messages'] as List;
      }
    }
    return const [];
  }
}

typedef SinceSeqUrlBuilder = String Function(int serverRoomId, int sinceSeq);

typedef BeforeSeqUrlBuilder = String Function(int serverRoomId, int beforeSeq,
    {int limit});

class RoomsPage {
  const RoomsPage({required this.applied, this.nextBeforeRoomId, this.total});
  final int applied;
  final int? nextBeforeRoomId;
  final int? total;
}

class HistoryPage {
  const HistoryPage({required this.applied, required this.hasMore});
  final int applied;
  final bool hasMore;
}

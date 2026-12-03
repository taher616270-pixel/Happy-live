import 'dart:async';
import 'package:general/src/features/chats/domain/shared_room_wire.dart';

import 'dart:convert';

import 'package:drift/drift.dart' show Value;
import 'package:general/src/core/realtime/realtime_link.dart';
import 'package:general/src/features/chats/common/link_preview.dart';
import 'package:general/src/features/chats/data/local/app_database.dart' show RoomsCompanion;
import 'package:general/src/features/chats/data/local/daos/messages_dao.dart';
import 'package:general/src/features/chats/data/local/daos/rooms_dao.dart';
import 'package:general/src/features/chats/data/local/daos/sync_state_dao.dart';
import 'package:general/src/features/chats/data/local/tables/chat_tables.dart'
    show MessageDeleteState, RoomType;
import 'package:general/src/core/index.dart';
import 'package:general/src/features/chats/data/engine/coalesced_calls.dart';
import 'package:general/src/features/chats/data/engine/in_app_chat_notifier.dart';
import 'package:general/src/features/chats/data/engine/realtime_message_mapper.dart';
import 'package:general/src/features/chats/data/engine/sync_engine.dart';

class RealtimeClient {
  RealtimeClient({
    required MessagesDao messagesDao,
    required RoomsDao roomsDao,
    required SyncStateDao syncStateDao,
    required SyncEngine syncEngine,
    RealtimeMessageMapper mapper = const RealtimeMessageMapper(),
  })  : _messagesDao = messagesDao,
        _roomsDao = roomsDao,
        _syncStateDao = syncStateDao,
        _syncEngine = syncEngine,
        _mapper = mapper {
    _eventsSub = RealtimeLinks.events.listen(_onEvent);
    _connectionSub = RealtimeLinks.current.connection.listen((up) {
      if (up) {
        unawaited(_catchUpAfterConnect());
      } else {
        _presenceReady.clear();
        _joined.clear();
      }
    });
  }

  final MessagesDao _messagesDao;
  final RoomsDao _roomsDao;
  final SyncStateDao _syncStateDao;
  final SyncEngine _syncEngine;
  final RealtimeMessageMapper _mapper;
  StreamSubscription<RealtimeEvent>? _eventsSub;
  StreamSubscription<bool>? _connectionSub;
  final Map<String, _ChatChannel> _channels = {};

  /// A busy room signals once per message; the rooms list and each room are fetched at most twice per window however many signals come.
  static Duration coalesceEvery = const Duration(seconds: 5);

  /// The signal that follows a quiet room's first one is fetched after this, not after the whole window.
  static Duration followUpEvery = const Duration(seconds: 1);
  final CoalescedCalls<int> _roomCatchUps = CoalescedCalls<int>(() => coalesceEvery, quick: () => followUpEvery);
  final CoalescedCalls<int> _roomsListRefresh = CoalescedCalls<int>(() => coalesceEvery, quick: () => followUpEvery);
  final Map<int, Future<void>> _roomTails = {};
  final StreamController<RealtimeEvent> _outside =
      StreamController<RealtimeEvent>.broadcast();

  Stream<RealtimeEvent> get nonChatEvents => _outside.stream;

  /// Who of the peers is in the conversation now (Pusher presence of `presence-chat.dm.{a}_{b}`): the member ids Pusher
  /// reports when the channel is joined, then each join and leave. Only a conversation that is open has one.
  Stream<PeerPresence> presenceOf(int peerUserId) =>
      (_presence[peerUserId] ??= StreamController<PeerPresence>.broadcast())
          .stream;

  final Map<int, StreamController<PeerPresence>> _presence = {};

  /// The peer is typing in the open conversation (`client-typing` on the pair's typing channel, a private channel that announces nobody: a person who hides that he is online listens on it without being seen).
  Stream<int> typingOf(int peerUserId) =>
      (_typing[peerUserId] ??= StreamController<int>.broadcast()).stream;

  final Map<int, StreamController<int>> _typing = {};
  final Map<int, DateTime> _typingSentAt = {};

  /// The peers whose presence channel Pusher has confirmed: a client event sent before that finds no channel on the native side.
  final Set<int> _presenceReady = {};

  /// The channels Pusher has confirmed joined. An open conversation whose channel is never confirmed (the server refused it)
  /// would get nothing live: until it is, the conversation is caught up over REST every [fallbackEvery].
  final Set<String> _joined = {};
  Timer? _fallback;

  /// Overridable so a test does not wait the real seconds.
  static Duration fallbackEvery = const Duration(seconds: 6);

  void _watchUnconfirmed() {
    _fallback ??= Timer.periodic(fallbackEvery, (_) {
      final open = _channels.entries.where((c) => !_joined.contains(c.key)).toList();
      if (_channels.isEmpty) {
        _fallback?.cancel();
        _fallback = null;
      }
      for (final c in open) {
        unawaited(_onChatSubscribed(c.value).catchError((_) {}));
      }
    });
  }

  /// Tells the peer I am typing: at most once per [typingEvery], however fast the keys come.
  Future<void> sendTyping(int peerUserId) async {
    if (!_presenceReady.contains(peerUserId)) return;
    final now = DateTime.now();
    final last = _typingSentAt[peerUserId];
    if (last != null && now.difference(last) < typingEvery) return;
    _typingSentAt[peerUserId] = now;
    try {
      await RealtimeLinks.current.trigger(
        _typingChannelName(peerUserId),
        'client-typing',
        {'user_id': MyDataModel.getInstance().id ?? 0},
      );
    } catch (_) {
    }
  }

  /// Overridable so a test does not wait the real three seconds.
  static Duration typingEvery = const Duration(seconds: 3);

  /// The base hands over the presence events of a channel (`pusher:subscription_succeeded` with the member ids,
  /// `pusher:member_added` / `pusher:member_removed` with one id); only the pair channels of this chat are read here.
  bool _routePresence(RealtimeEvent e) {
    if (e.channel.startsWith('private-chat.typing.')) {
      final me = MyDataModel.getInstance().id ?? 0;
      final ids = e.channel.substring('private-chat.typing.'.length).split('_').map(int.tryParse).whereType<int>().toList();
      final peer = ids.firstWhere((id) => id != me, orElse: () => 0);
      final payload = e.payload is Map ? Map<String, dynamic>.from(e.payload as Map) : const <String, dynamic>{};
      if (peer != 0 && e.event == 'client-typing' && _asInt(payload['user_id']) == peer) _typing[peer]?.add(peer);
      return true;
    }
    if (!e.channel.startsWith('presence-chat.dm.')) return false;
    final me = MyDataModel.getInstance().id ?? 0;
    final pair = e.channel.substring('presence-chat.dm.'.length).split('_');
    if (pair.length != 2) return true;
    final ids = pair.map(int.tryParse).whereType<int>().toList();
    final peer = ids.firstWhere((id) => id != me, orElse: () => 0);
    if (e.event == 'pusher:subscription_succeeded') _presenceReady.add(peer);
    if (e.event == 'pusher:subscription_error') _presenceReady.remove(peer);
    final controller = _presence[peer];
    if (peer == 0 || controller == null || controller.isClosed) return true;
    final payload = e.payload is Map ? Map<String, dynamic>.from(e.payload as Map) : const <String, dynamic>{};
    switch (e.event) {
      case 'client-typing':
        if (_asInt(payload['user_id']) == peer) _typing[peer]?.add(peer);
      case 'pusher:subscription_succeeded':
        final members = (payload['members'] ?? const []) as List;
        controller.add(PeerPresence(peer, members.any((m) => _asInt(m is Map ? m['id'] : m) == peer)));
      case 'pusher:member_added':
        if (_asInt(payload['user_id'] ?? payload['id']) == peer) controller.add(PeerPresence(peer, true));
      case 'pusher:member_removed':
        if (_asInt(payload['user_id'] ?? payload['id']) == peer) controller.add(PeerPresence(peer, false));
    }
    return true;
  }

  /// Pusher is connected again: it keeps no history, so the rooms list and every open conversation are caught up over REST.
  Future<void> _catchUpAfterConnect() async {
    await _syncEngine.syncRoomsList();
    for (final channel in List.of(_channels.values)) {
      await _onChatSubscribed(channel);
    }
  }

  /// `group.removed` on my own channel: I left, was kicked or was banned. Leave the group's channels, close its screen if it is
  /// open and refresh the list.
  Future<void> _applyGroupRemoved(Map<String, dynamic> json) async {
    final serverRoomId = _asInt(json['chat_room_id']);
    if (serverRoomId == null) return;
    final removedKind =
        json['_event'] == 'channel.removed' ? RoomType.channel : RoomType.group;
    await _leaveRoom(serverRoomId, removedKind);
    _backfillRoomsList();
  }

  /// The room is gone for me: its screen is closed if it is open, and its channels are left. The screen first: leaving the channels
  /// clears the mark of the open room that the close looks for.
  Future<void> _leaveRoom(int serverRoomId, RoomType kind) async {
    InAppChatNotifier.instance.closeActiveGroupIfMatches(serverRoomId);
    await closeGroupChat(serverGroupRoomId: serverRoomId, kind: kind);
  }

  /// `chat-unblocked` on my own channel: a block between me and `peer_id` was lifted. While it stood the server refused both
  /// pair channels, so a conversation that is open takes them again from the start and fetches what it missed over REST.
  Future<void> _applyChatUnblocked(Map<String, dynamic> json) async {
    final peer = _asInt(json['peer_id']);
    if (peer == null) return;
    final name = _chatChannelName(peer);
    final channel = _channels[name];
    if (channel == null) return;
    await RealtimeLinks.unsubscribe(name);
    await RealtimeLinks.unsubscribe(_presenceChannelName(peer));
    await RealtimeLinks.unsubscribe(_typingChannelName(peer));
    _presenceReady.remove(peer);
    RealtimeLinks.subscribe(_presenceChannelName(peer));
    RealtimeLinks.subscribe(_typingChannelName(peer));
    RealtimeLinks.subscribe(name);
    await _onChatSubscribed(channel);
  }

  /// `chat-updated` on my own channel: a message arrived in a room. When that room's conversation is open its content comes
  /// on the encrypted pair channel; otherwise it is fetched over REST by seq. A signal with no seq (an edit takes none) has nothing
  /// to compare, so the room is caught up and the sync brings the edit.
  Future<void> _applyChatUpdated(Map<String, dynamic> json) async {
    final serverRoomId = _asInt(json['chat_room_id']);
    if (serverRoomId == null) return;
    if (_channels.values.any((c) => c.serverRoomId == serverRoomId)) return;
    final room = await _roomsDao.findByServerRoomId(serverRoomId);
    if (room == null) {
      _backfillRoomsList();
      return;
    }
    final signalSeq = _asInt(json['server_seq']);
    if (signalSeq != null && signalSeq <= (await _messagesDao.maxServerSeq(room.localId) ?? 0)) return;
    _roomCatchUps(room.localId, () => _syncEngine.catchUp(roomLocalId: room.localId, serverRoomId: serverRoomId));
  }

  /// Stops listening (logout / account change).
  Future<void> dispose() async {
    await _eventsSub?.cancel();
    await _connectionSub?.cancel();
    _eventsSub = null;
    _connectionSub = null;
    _channels.clear();
    _roomCatchUps.dispose();
    _roomsListRefresh.dispose();
    _roomTails.clear();
    _fallback?.cancel();
    _fallback = null;
    for (final c in _presence.values) {
      await c.close();
    }
    _presence.clear();
    for (final c in _typing.values) {
      await c.close();
    }
    _typing.clear();
    _typingSentAt.clear();
  }

  void _onEvent(RealtimeEvent e) {
    if (e.event == 'pusher:subscription_succeeded') _joined.add(e.channel);
    if (_routePresence(e)) return;
    final payload = e.payload;
    Map<String, dynamic> json;
    if (payload is Map) {
      json = Map<String, dynamic>.from(payload);
      if (json['_event'] == null) json['_event'] = e.event;
    } else if (payload is List) {
      json = {'_event': e.event, 'payload': payload};
    } else {
      return;
    }
    _onPublication(json, _channels[e.channel]);
  }


  Future<void> openChat({
    required int peerUserId,
    required int roomLocalId,
    required int serverRoomId,
  }) async {
    final name = _chatChannelName(peerUserId);
    if (_channels.containsKey(name)) return;
    final channel =
        _ChatChannel(roomLocalId: roomLocalId, serverRoomId: serverRoomId);
    _channels[name] = channel;
    _watchUnconfirmed();
    _presence[peerUserId] ??= StreamController<PeerPresence>.broadcast();
    RealtimeLinks.subscribe(_presenceChannelName(peerUserId));
    RealtimeLinks.subscribe(_typingChannelName(peerUserId));
    InAppChatNotifier.instance.setActivePeer(peerUserId);
    RealtimeLinks.subscribe(name);
    await _onChatSubscribed(channel);
  }

  Future<void> closeChat({required int peerUserId}) async {
    InAppChatNotifier.instance.clearActivePeerIfMatches(peerUserId);
    final name = _chatChannelName(peerUserId);
    _channels.remove(name);
    _joined.remove(name);
    await RealtimeLinks.unsubscribe(name);
    await RealtimeLinks.unsubscribe(_presenceChannelName(peerUserId));
    await RealtimeLinks.unsubscribe(_typingChannelName(peerUserId));
    _presenceReady.remove(peerUserId);
    await _presence.remove(peerUserId)?.close();
    await _typing.remove(peerUserId)?.close();
    _typingSentAt.remove(peerUserId);
  }


  Future<void> openGroupChat({
    required int serverGroupRoomId,
    required int roomLocalId,
    RoomType kind = RoomType.group,
  }) async {
    final name = _groupChannelName(serverGroupRoomId, kind);
    if (_channels.containsKey(name)) return;
    final channel = _ChatChannel(
      roomLocalId: roomLocalId,
      serverRoomId: serverGroupRoomId,
    );
    _channels[name] = channel;
    _joined.remove(name);
    _watchUnconfirmed();
    InAppChatNotifier.instance.setActiveGroup(serverGroupRoomId);
    RealtimeLinks.subscribe(name);
    RealtimeLinks.subscribe(_groupPresenceName(serverGroupRoomId, kind));
    await _onChatSubscribed(channel);
  }

  Future<void> closeGroupChat({
    required int serverGroupRoomId,
    RoomType kind = RoomType.group,
  }) async {
    InAppChatNotifier.instance.clearActiveGroupIfMatches(serverGroupRoomId);
    final name = _groupChannelName(serverGroupRoomId, kind);
    _channels.remove(name);
    _joined.remove(name);
    await RealtimeLinks.unsubscribe(name);
    await RealtimeLinks.unsubscribe(_groupPresenceName(serverGroupRoomId, kind));
  }

  String _groupChannelName(int serverGroupRoomId, RoomType kind) =>
      'private-encrypted-${kind == RoomType.channel ? 'channels' : 'groups'}.msg.$serverGroupRoomId';

  String _groupPresenceName(int serverGroupRoomId, RoomType kind) =>
      'presence-${kind == RoomType.channel ? 'channels' : 'groups'}.room.$serverGroupRoomId';


  void _onPublication(Map<String, dynamic> json, _ChatChannel? chat) {
    if (_routeControlEvent(json)) return;
    if (!_isMessageEvent(json)) return;
    if (chat != null) {
      _inOrder(chat.serverRoomId, () => _applyChatMessageAndFillGap(chat, json));
      return;
    }
    final serverRoomId = _mapper.serverRoomId(json);
    if (serverRoomId == null) return;
    _inOrder(serverRoomId, () => _applyMessageByServerRoomAndFillGap(json, serverRoomId));
  }

  /// A fetch that hangs must not hold the room's queue: the messages behind it wait this long at most.
  static Duration inOrderJobTimeout = const Duration(seconds: 10);

  /// The messages of a room are applied one after another: two applied together both read the same newest seq, and the second
  /// took the first for a gap and fetched it over REST.
  void _inOrder(int serverRoomId, Future<void> Function() job) {
    final previous = _roomTails[serverRoomId] ?? Future<void>.value();
    final next = previous.then<void>((_) => job().timeout(inOrderJobTimeout)).then<void>((_) {}, onError: (Object _) {});
    _roomTails[serverRoomId] = next;
    unawaited(next.whenComplete(() {
      if (identical(_roomTails[serverRoomId], next)) _roomTails.remove(serverRoomId);
    }));
  }

  @visibleForTesting
  void debugRoute(RealtimeEvent e) => _onEvent(e);

  /// Test seam: feed a raw `{event, payload}` envelope (as bytes) through the
  /// routing the live user-channel events use.
  @visibleForTesting
  void debugRouteOutsideRoomPublication(List<int> data) {
    final decoded = jsonDecode(utf8.decode(data));
    if (decoded is! Map) return;
    _onEvent(RealtimeEvent(
      channel: '',
      event: decoded['event']?.toString() ?? '',
      payload: decoded['payload'] ?? decoded,
    ));
  }


  static const _messageEvents = {
    'message',
  };


  bool _isStatusUpdate(Map<String, dynamic> json) =>
      json['_event'] == 'status_update' || json['type'] == 'status_update';

  /// `group_deleted` / `channel_deleted` on my own channel: which kind of room was deleted, or null when the event is another.
  RoomType? _deletedKind(Map<String, dynamic> json) {
    if (json['_event'] == 'group_deleted' || json['type'] == 'group_deleted') return RoomType.group;
    if (json['_event'] == 'channel_deleted' || json['type'] == 'channel_deleted') return RoomType.channel;
    return null;
  }

  bool _isGroupUpdated(Map<String, dynamic> json) =>
      json['_event'] == 'group_updated' || json['type'] == 'group_updated';

  bool _isDeleteEvent(Map<String, dynamic> json) =>
      json['_event'] == 'delete-message';

  bool _isReactEvent(Map<String, dynamic> json) =>
      json['_event'] == 'react-event';

  bool _isEditEvent(Map<String, dynamic> json) =>
      json['_event'] == 'message-edited';

  bool _isMessageEvent(Map<String, dynamic> json) {
    final ev = json['_event'];
    return ev == null || _messageEvents.contains(ev);
  }

  static const _roleSystemEvents = {
    'member_promoted',
    'member_demoted',
    'owner_transferred',
  };
  static const _membershipExitEvents = {
    'member_kicked',
    'member_left',
  };

  void _applyMembershipSystemEvent(
    Map<String, dynamic> json,
    int serverRoomId,
  ) {
    final ev = json['system_event']?.toString();
    if (ev == null) return;
    final isRole = _roleSystemEvents.contains(ev);
    final isExit = _membershipExitEvents.contains(ev);
    if (!isRole && !isExit) return;
    if (!_membershipEventTargetsMe(json, ev)) return;

    _backfillRoomsList();
    if (isExit) {
      InAppChatNotifier.instance.closeActiveGroupIfMatches(serverRoomId);
    }
  }

  bool _membershipEventTargetsMe(Map<String, dynamic> json, String event) {
    final me = MyDataModel.getInstance().id;
    if (me == null || me == 0) return false;
    final meta = json['system_meta'];
    if (meta is! Map) return false;
    if (event == 'owner_transferred') {
      return _asInt(meta['from']) == me || _asInt(meta['to']) == me;
    }
    return _asInt(meta['user_id']) == me;
  }

  bool _routeControlEvent(Map<String, dynamic> json) {
    if (json['_event'] == 'chat-updated' || json['_event'] == 'card-delete-message') {
      unawaited(_applyChatUpdated(json));
      return true;
    }
    if (json['_event'] == 'group.removed' || json['_event'] == 'channel.removed') {
      unawaited(_applyGroupRemoved(json));
      return true;
    }
    if (json['_event'] == 'group.added') {
      _backfillRoomsList();
      return true;
    }
    if (json['_event'] == 'chat-unblocked') {
      unawaited(_applyChatUnblocked(json));
      return true;
    }
    if (_isStatusUpdate(json)) {
      unawaited(_applyStatusUpdate(json));
      return true;
    }
    final deletedKind = _deletedKind(json);
    if (deletedKind != null) {
      unawaited(_applyRoomDeleted(json, deletedKind));
      return true;
    }
    if (_isGroupUpdated(json)) {
      unawaited(_applyGroupUpdated(json));
      return true;
    }
    if (_isDeleteEvent(json)) {
      unawaited(_applyDeleteMessage(json));
      return true;
    }
    if (_isReactEvent(json)) {
      unawaited(_applyReactEvent(json));
      return true;
    }
    if (_isEditEvent(json)) {
      unawaited(_applyMessageEdit(json));
      return true;
    }
    if (json['_event'] == 'link-preview') {
      unawaited(_applyLinkPreview(json));
      return true;
    }
    return false;
  }


  Future<void> _applyChatMessageAndFillGap(
    _ChatChannel channel,
    Map<String, dynamic> json,
  ) async {
    final beforeMax = await _messagesDao.maxServerSeq(channel.roomLocalId) ?? 0;
    await _applyMessage(json, channel.roomLocalId, channel.serverRoomId);
    await _maybeFillGap(channel, json, beforeMax);
  }

  Future<void> _applyMessageByServerRoomAndFillGap(
    Map<String, dynamic> json,
    int serverRoomId,
  ) async {
    final existing = await _roomsDao.findByServerRoomId(serverRoomId);
    final beforeMax = existing == null
        ? 0
        : (await _messagesDao.maxServerSeq(existing.localId) ?? 0);
    final roomLocalId = await _applyMessageByServerRoom(json, serverRoomId);
    if (roomLocalId == null) return;
    final seq = _asInt(json['server_seq']);
    if (seq == null) return;
    await _syncEngine.fillGap(
      roomLocalId: roomLocalId,
      serverRoomId: serverRoomId,
      expectedAfterSeq: seq,
      beforeMax: beforeMax,
    );
  }

  @visibleForTesting
  void debugReconnectCatchUp() => unawaited(_syncEngine.syncRoomsList());

  Future<void> _applyStatusUpdate(Map<String, dynamic> json) async {
    if (json['status'] != 'seen' && json['status'] != 'read') return;
    final serverRoomId = _asInt(json['chat_room_id']);
    final upToSeq = _asInt(json['up_to_seq']);
    final fromSeq = _asInt(json['from_seq']);
    final myUserId = MyDataModel.getInstance().id;
    if (serverRoomId == null || upToSeq == null) return;
    if (myUserId == null || myUserId == 0) return;
    final room = await _roomsDao.findByServerRoomId(serverRoomId);
    if (room == null) return;
    await _messagesDao.markMineSeenUpToSeq(
      roomId: room.localId,
      upToSeq: upToSeq,
      myUserId: myUserId,
      fromSeq: fromSeq,
    );
    await _roomsDao.refreshLastMessagePreview(room.localId);
  }

  /// The group or channel was deleted: for everybody it goes at once, from the list and from the screen that has it open.
  Future<void> _applyRoomDeleted(Map<String, dynamic> json, RoomType kind) async {
    final serverRoomId =
        _asInt(json['chat_room_id'] ?? json['room_id'] ?? json['server_room_id']);
    if (serverRoomId == null) return;
    await _leaveRoom(serverRoomId, kind);
    await _roomsDao.deleteRoomByServerRoomId(serverRoomId);
  }

  Future<void> _applyGroupUpdated(Map<String, dynamic> json) async {
    final serverRoomId =
        _asInt(json['chat_room_id'] ?? json['room_id'] ?? json['server_room_id']);
    if (serverRoomId != null) {
      final room = await _roomsDao.findByServerRoomId(serverRoomId);
      if (room != null) {
        final name = json['name']?.toString();
        final avatar = (json['avatar'] ?? json['image'])?.toString();
        await _roomsDao.updateRoom(
          room.localId,
          RoomsCompanion(
            title: (name == null || name.isEmpty)
                ? const Value.absent()
                : Value(name),
            avatarUrl: (avatar == null)
                ? const Value.absent()
                : Value(avatar),
          ),
        );
      }
    }
    _outside.add(RealtimeEvent(channel: '', event: 'group_updated', payload: json));
  }

  Future<void> _applyDeleteMessage(Map<String, dynamic> json) async {
    final ids = _serverMessageIds(json['message_id']);
    if (ids.isEmpty) return;
    final affectedRooms = <int>{};
    for (final id in ids) {
      final m = await _messagesDao.findByServerMessageId(id);
      if (m != null) affectedRooms.add(m.roomId);
    }
    await _messagesDao.setDeleteStateByServerIds(
      ids,
      MessageDeleteState.deletedForAll,
    );
    for (final roomLocalId in affectedRooms) {
      await _roomsDao.refreshLastMessagePreview(roomLocalId);
    }
  }

  /// A message of a private chat or a post of a channel was edited: the new words and the time go on the row, and the room list shows them if it was
  /// the last one. They come on the encrypted channel of the conversation (any channel: the event is read, not the channel); a phone outside it is
  /// signalled on my own channel with no words and reads the edit from the sync.
  Future<void> _applyMessageEdit(Map<String, dynamic> json) async {
    final id = _asInt(json['message_id'] ?? json['server_message_id']);
    final text = json['message']?.toString();
    if (id == null || text == null) return;
    final row = await _messagesDao.findByServerMessageId(id);
    if (row == null) return;
    await _messagesDao.applyEditByServerId(id, text, RealtimeMessageMapper.editedAtOf(json['edited_at']),
        linkPreviewJson: MessagesDao.linkPreviewOfEdit(json));
    await _roomsDao.refreshLastMessagePreview(row.roomId);
  }

  Future<void> _applyReactEvent(Map<String, dynamic> json) async {
    final serverMessageId = _asInt(json['id'] ?? json['server_message_id']);
    if (serverMessageId == null) return;
    final reactsJson = _mapper.reactsJson(json['reacts']);
    await _messagesDao.setReactsByServerId(serverMessageId, reactsJson);
  }

  /// The card the server fetched after the send (the page was not known yet): both sides get it on the message they already show. A private
  /// chat tells it on the encrypted channel of the conversation, with the card; on my own channel (not encrypted) it comes without the card,
  /// only which message of which room has it now, and the message is read again unless its conversation is open and brings the card itself.
  Future<void> _applyLinkPreview(Map<String, dynamic> json) async {
    final serverMessageId = _asInt(json['id'] ?? json['server_message_id']);
    if (serverMessageId == null) return;
    final card = LinkPreview.encode(json['link_preview']);
    if (card != null) {
      await _messagesDao.setLinkPreviewByServerId(serverMessageId, card);
      return;
    }
    final serverRoomId = _asInt(json['chat_room_id']);
    final serverSeq = _asInt(json['server_seq']);
    if (serverRoomId == null || serverSeq == null) return;
    if (_channels.values.any((c) => c.serverRoomId == serverRoomId)) return;
    if (await _roomsDao.findByServerRoomId(serverRoomId) == null) return;
    try {
      await _syncEngine.refreshCard(serverRoomId: serverRoomId, serverMessageId: serverMessageId, serverSeq: serverSeq);
    } catch (_) {
      /// a read that failed costs only the card: the message is already on screen
    }
  }

  static List<int> _serverMessageIds(dynamic raw) {
    final out = <int>[];
    if (raw is List) {
      for (final e in raw) {
        final id = _asInt(e);
        if (id != null) out.add(id);
      }
    } else {
      final id = _asInt(raw);
      if (id != null) out.add(id);
    }
    return out;
  }

  Future<void> _onChatSubscribed(_ChatChannel channel) async {
    if (channel.serverRoomId <= 0) return;
    await _syncEngine.catchUp(
      roomLocalId: channel.roomLocalId,
      serverRoomId: channel.serverRoomId,
    );
  }

  Future<void> _maybeFillGap(
    _ChatChannel channel,
    Map<String, dynamic> json,
    int beforeMax,
  ) async {
    final seq = _asInt(json['server_seq']);
    if (seq == null) return;
    await _syncEngine.fillGap(
      roomLocalId: channel.roomLocalId,
      serverRoomId: channel.serverRoomId,
      expectedAfterSeq: seq,
      beforeMax: beforeMax,
    );
  }

  Future<void> _applyMessage(
    Map<String, dynamic> json,
    int roomLocalId,
    int serverRoomId,
  ) async {
    final companion = _mapper.toCompanion(json, roomLocalId: roomLocalId);
    if (companion == null) return;
    final localId = await _messagesDao.upsertFromServer(companion);

    _applyMembershipSystemEvent(json, serverRoomId);

    if (_isIncoming(json)) {
      InAppChatNotifier.instance.notifyIncoming(
        json: json,
        serverRoomId: serverRoomId,
      );
    }

    final seq = companion.serverSeq.present ? companion.serverSeq.value : null;
    if (seq != null) {
      final incoming = _isIncoming(json);
      final senderId = _asInt(json['user_id'] ?? json['sender_id']);
      final notifier = InAppChatNotifier.instance;
      final isActiveConversation = (notifier.activeGroupRoomId == serverRoomId &&
              notifier.activeGroupRoomId != null) ||
          (notifier.activePeerUserId != null &&
              notifier.activePeerUserId == senderId);
      await _roomsDao.applyIncomingMessageMeta(
        roomLocalId: roomLocalId,
        lastMessageLocalId: localId,
        serverSeq: seq,
        serverCreatedAt: companion.serverCreatedAt.present
            ? (companion.serverCreatedAt.value ??
                DateTime.now().millisecondsSinceEpoch)
            : DateTime.now().millisecondsSinceEpoch,
        incrementUnread: incoming && !isActiveConversation,
        senderName: _liveSenderName(json),
      );
      await _syncStateDao.setCursor(
        roomId: roomLocalId,
        lastKnownSeq: seq,
      );
    }
  }

  String? _liveSenderName(Map<String, dynamic> json) {
    final user = json['user'];
    final name = (user is Map ? (user['name'] ?? user['user_name']) : json['sender_name'])?.toString().trim();
    return (name == null || name.isEmpty) ? null : name;
  }

  Future<int?> _applyMessageByServerRoom(
    Map<String, dynamic> json,
    int serverRoomId,
  ) async {
    var room = await _roomsDao.findByServerRoomId(serverRoomId);
    if (room == null) {
      final localId =
          await _roomsDao.upsertByServerRoomId(_newRoomCompanion(json, serverRoomId));
      _backfillRoomsList();
      room = await _roomsDao.findByLocalId(localId);
      if (room == null) return null;
    }
    await _applyMessage(json, room.localId, serverRoomId);
    return room.localId;
  }

  RoomsCompanion _newRoomCompanion(Map<String, dynamic> json, int serverRoomId) {
    final kind = SharedRoomWire.kindOf(json);
    final group = SharedRoomWire.blockOf(json, kind);
    final isGroup = kind != null;

    final updatedAt = Value(DateTime.now().millisecondsSinceEpoch);

    if (isGroup) {
      final groupName = group?['name']?.toString();
      final groupImage = (group?['image'] ?? group?['avatar'])?.toString();
      final groupId = group == null ? null : _asInt(group['id']);
      return RoomsCompanion(
        serverRoomId: Value(serverRoomId),
        type: Value(kind),
        groupId: groupId == null ? const Value.absent() : Value(groupId),
        title: (groupName != null && groupName.trim().isNotEmpty)
            ? Value(groupName.trim())
            : const Value.absent(),
        avatarUrl: (groupImage != null && groupImage.isNotEmpty)
            ? Value(groupImage)
            : const Value.absent(),
        updatedAt: updatedAt,
      );
    }

    final senderId = _asInt(json['user_id'] ?? json['sender_id']);
    final peerUserId = _isIncoming(json) ? senderId : null;
    final user = json['user'];
    final senderName =
        (user is Map ? (user['name'] ?? user['user_name']) : null)?.toString();
    final senderImage =
        (user is Map ? (user['user_image'] ?? user['image']) : null)?.toString();
    return RoomsCompanion(
      serverRoomId: Value(serverRoomId),
      type: const Value(RoomType.dm),
      peerUserId: peerUserId == null ? const Value.absent() : Value(peerUserId),
      title: (senderName != null && senderName.trim().isNotEmpty)
          ? Value(senderName.trim())
          : const Value.absent(),
      avatarUrl: (senderImage != null && senderImage.isNotEmpty)
          ? Value(senderImage)
          : const Value.absent(),
      updatedAt: updatedAt,
    );
  }

  void _backfillRoomsList() {
    _roomsListRefresh(0, _syncEngine.syncRoomsList);
  }

  bool _isIncoming(Map<String, dynamic> json) {
    final senderId = _asInt(json['user_id'] ?? json['sender_id']);
    final me = MyDataModel.getInstance().id;
    return senderId != null && me != null && senderId != me;
  }

  String _chatChannelName(int peerUserId) {
    final me = MyDataModel.getInstance().id ?? 0;
    final a = me < peerUserId ? me : peerUserId;
    final b = me < peerUserId ? peerUserId : me;
    return 'private-encrypted-chat.dm.${a}_$b';
  }

  String _typingChannelName(int peerUserId) =>
      _chatChannelName(peerUserId).replaceFirst('private-encrypted-chat.dm.', 'private-chat.typing.');

  String _presenceChannelName(int peerUserId) =>
      _chatChannelName(peerUserId).replaceFirst('private-encrypted-', 'presence-');

  static int? _asInt(dynamic v) {
    if (v == null) return null;
    if (v is int) return v;
    if (v is num) return v.toInt();
    return int.tryParse(v.toString());
  }
}


/// The peer of a conversation is in it (a member of the pair's presence channel) or is not.
class PeerPresence {
  const PeerPresence(this.userId, this.online);

  final int userId;
  final bool online;
}

/// What a chat channel remembers about its conversation.
class _ChatChannel {
  const _ChatChannel({required this.roomLocalId, required this.serverRoomId});

  final int roomLocalId;
  final int serverRoomId;
}

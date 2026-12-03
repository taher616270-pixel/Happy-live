import 'package:general/src/features/messages/domain/fetch_messages_params.dart';
import 'package:general/src/features/chats/chats_end_points.dart';
import 'dart:async';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/chats/data/local/app_database.dart' as db;
import 'package:general/src/features/chats/data/engine/chat_repository.dart';
import 'package:general/src/features/chats/data/engine/realtime_client.dart';
import 'package:general/src/features/messages/data/mappers/drift_message_mapper.dart';
import 'package:general/src/features/messages/messages.dart';

part 'fetch_messages_event.dart';
part 'fetch_messages_state.dart';

class FetchMessagesBloc
    extends Bloc<BaseFetchMessagesEvent, FetchMessagesState> {
  final CloseChatUC _closeChatUC;

  final ChatRepository _chatRepo;
  final RealtimeClient _realtimeClient;

  StreamSubscription<List<db.Message>>? _driftSub;
  VoidCallback? _scrollCallback;

  int _roomLocalId = 0;
  List<db.Message> _liveWindow = const [];
  final List<db.Message> _olderPages = [];
  int? _oldestSeq;
  bool _reachedTop = false;
  bool _isLoadingOlder = false;
  int _serverRoomId = 0;
  int _lastRemoteReadSeqSent = 0;

  FetchMessagesBloc(
    this._closeChatUC,
    this._chatRepo,
    this._realtimeClient,
  ) : super(
          FetchMessagesState(scrollController: ScrollController()),
        ) {
    on<FetchMessagesEvent>(_fetchMessageEvent);
    on<AddListenerEvent>(_addListenerEvent);
    on<RemoveListenerEvent>(_removeListenerEvent);
    on<RetrySendMessageEvent>(_retrySendMessageEvent);
    on<DiscardFailedMessageEvent>(
      (event, _) => _chatRepo.discardFailed(event.clientKey),
    );
    on<CloseMessagesEvent>(_closeMessagesEvent);
    on<LocalDeleteMessagesEvent>(_localDeleteMessagesEvent);
    on<LocalUpdateReactMessagesEvent>(_reactEvent);
    on<RealtimeMessagesUpdatedEvent>(_onRealtimeUpdated);
    on<ClearJumpTargetEvent>(_clearJumpTargetEvent);
    on<JumpToMessageEvent>(_jumpToMessageEvent);
    on<JumpTargetMissedEvent>(_jumpTargetMissed);
  }


  int get _meId => MyDataModel.getInstance().id ?? 0;

  Future<void> _openRealtime(
    FetchMessagesEvent event,
    Emitter<FetchMessagesState> emit,
  ) async {
    var serverRoomId = event.params.chatId ?? 0;
    final userId = event.params.userId ?? state.userId;

    emit(state.copyWith(
      reqState: RequestState.loading,
      isPagination: false,
      data: const [],
      userId: userId,
      chatId: serverRoomId,
      moveToMessage: event.params.messageIdToMove != null,
      messageIdToMove: event.params.messageIdToMove,
      clearUnreadAfter: true,
    ));

    _olderPages.clear();
    _liveWindow = const [];
    _oldestSeq = null;
    _reachedTop = false;
    _serverRoomId = serverRoomId;
    _lastRemoteReadSeqSent = 0;
    _isLoadingOlder = false;

    final repo = _chatRepo;
    final peerId = int.tryParse(userId);

    RoomRef ref;
    try {
      final localId = await repo.ensureDmRoom(
        serverRoomId: serverRoomId,
        peerUserId: peerId,
      );
      ref = RoomRef(localId: localId, serverRoomId: serverRoomId);
    } catch (_) {
      final existing = await repo.roomByServerId(serverRoomId);
      if (existing == null) {
        emit(state.copyWith(reqState: RequestState.error));
        return;
      }
      ref = existing;
    }
    _roomLocalId = ref.localId;

    await _driftSub?.cancel();
    _driftSub = repo
        .watchMessages(ref.localId)
        .listen((msgs) => add(RealtimeMessagesUpdatedEvent(msgs)));

    final unreadAfter = await repo.unreadBoundary(ref.localId);
    if (unreadAfter != null) emit(state.copyWith(unreadAfterSeq: unreadAfter));
    await repo.clearUnread(ref.localId);

    if (serverRoomId <= 0 && peerId != null && peerId > 0) {
      final resolved = await repo.resolveServerRoomId(peerUserId: peerId);
      if (resolved > 0) {
        serverRoomId = resolved;
        _serverRoomId = resolved;
        try {
          final relinked = await repo.ensureDmRoom(
            serverRoomId: resolved,
            peerUserId: peerId,
          );
          if (relinked != ref.localId) {
            ref = RoomRef(localId: relinked, serverRoomId: resolved);
            _roomLocalId = relinked;
            await _driftSub?.cancel();
            _driftSub = repo
                .watchMessages(ref.localId)
                .listen((msgs) => add(RealtimeMessagesUpdatedEvent(msgs)));
            await repo.clearUnread(ref.localId);
          }
        } catch (_) {}
        emit(state.copyWith(chatId: resolved));
      }
    }

    final hasServerRoom = serverRoomId > 0;

    if (hasServerRoom) {
      final readSeq = await repo.roomLastSeq(ref.localId);
      repo
          .markReadRemote(
            roomLocalId: ref.localId,
            readPath: ChatsEndPoints.markRoomRead(serverRoomId),
            upToSeq: readSeq,
          )
          .catchError((_) {});

      repo
          .backfillLatest(roomLocalId: ref.localId, serverRoomId: serverRoomId)
          .catchError((_) => 0);

      repo
          .syncRoom(roomLocalId: ref.localId, serverRoomId: serverRoomId)
          .catchError((_) => 0);
    }

    try {
      await _realtimeClient.openChat(
        peerUserId: peerId ?? 0,
        roomLocalId: ref.localId,
        serverRoomId: serverRoomId,
      );
    } catch (_) {}

  }

  void _onRealtimeUpdated(
    RealtimeMessagesUpdatedEvent event,
    Emitter<FetchMessagesState> emit,
  ) {
    _liveWindow = event.messages;
    final merged = _mergeWindows();
    _oldestSeq = merged
        .map((m) => m.serverSeq)
        .whereType<int>()
        .fold<int?>(null, (min, s) => min == null || s < min ? s : min);

    final mapped = merged
        .map((m) =>
            DriftMessageMapper.toEntity(m, currentUserId: _meId, chatId: state.chatId))
        .toList();


    emit(state.copyWith(
      data: mapped,
      isPagination: false,
      reqState: mapped.isEmpty ? RequestState.empty : RequestState.loaded,
      moveToMessage: state.moveToMessage,
      messageIdToMove: state.messageIdToMove,
    ));

    _chaseJumpTarget(mapped);

    final maxSeq = _liveWindow
        .map((m) => m.serverSeq)
        .whereType<int>()
        .fold<int>(0, (mx, s) => s > mx ? s : mx);
    if (maxSeq > 0 && _roomLocalId > 0) {
      _chatRepo.markRead(roomLocalId: _roomLocalId, upToSeq: maxSeq);

      if (maxSeq > _lastRemoteReadSeqSent && _serverRoomId > 0) {
        _lastRemoteReadSeqSent = maxSeq;
        _chatRepo
            .markReadRemote(
              roomLocalId: _roomLocalId,
              readPath: ChatsEndPoints.markRoomRead(_serverRoomId),
              upToSeq: maxSeq,
            )
            .catchError((_) {});
      }
    }
  }

  void _jumpToMessageEvent(JumpToMessageEvent event, Emitter<FetchMessagesState> emit) {
    emit(state.copyWith(messageIdToMove: event.messageId, moveToMessage: true, jumpMissed: false));
    _chaseJumpTarget(state.data);
  }

  void _clearJumpTargetEvent(
    ClearJumpTargetEvent event,
    Emitter<FetchMessagesState> emit,
  ) {
    if (state.messageIdToMove == null && state.moveToMessage == null) return;
    emit(FetchMessagesState(
      data: state.data,
      userId: state.userId,
      reqState: state.reqState,
      moveToMessage: null,
      messageIdToMove: null,
      isPagination: state.isPagination,
      chatId: state.chatId,
      scrollController: state.scrollController,
    ));
  }

  List<db.Message> _mergeWindows() {
    if (_olderPages.isEmpty) return _liveWindow;
    final byUuid = <String, db.Message>{};
    for (final m in _olderPages) {
      byUuid[m.clientKey] = m;
    }
    for (final m in _liveWindow) {
      byUuid[m.clientKey] = m;
    }
    final all = byUuid.values.toList()
      ..sort((a, b) {
        final sa = a.serverSeq;
        final sb = b.serverSeq;
        if (sa == null && sb == null) {
          return b.createdAtClient.compareTo(a.createdAtClient);
        }
        if (sa == null) return -1;
        if (sb == null) return 1;
        return sb.compareTo(sa);
      });
    return all;
  }

  Future<void> _loadOlderRealtime(Emitter<FetchMessagesState> emit) async {
    if (_isLoadingOlder ||
        _reachedTop ||
        _oldestSeq == null ||
        _roomLocalId == 0) {
      return;
    }
    _isLoadingOlder = true;
    var loadedForChase = const <MessagesEntity>[];
    emit(state.copyWith(isPagination: true));
    try {
      final older = await _chatRepo.olderPage(
        roomLocalId: _roomLocalId,
        beforeServerSeq: _oldestSeq!,
      );
      if (older.isNotEmpty) {
        _olderPages.addAll(older);
      }
      _reachedTop = older.isEmpty;
      final merged = _mergeWindows();
      _oldestSeq = merged
          .map((m) => m.serverSeq)
          .whereType<int>()
          .fold<int?>(null, (min, s) => min == null || s < min ? s : min);
      final mapped = merged
          .map((m) => DriftMessageMapper.toEntity(m,
              currentUserId: _meId, chatId: state.chatId))
          .toList();
      emit(state.copyWith(data: mapped, isPagination: false));
      loadedForChase = mapped;
    } finally {
      _isLoadingOlder = false;
    }
    _chaseJumpTarget(loadedForChase);
  }

  /// A jump target (a search hit) older than the loaded window: older pages keep coming until it is among them; at the top of the chat
  /// without it, the person is told it is not there.
  void _chaseJumpTarget(List<MessagesEntity> loaded) {
    final target = state.messageIdToMove;
    if (target == null || _isLoadingOlder || loaded.isEmpty) return;
    if (loaded.any((m) => m.id == target)) return;
    if (_reachedTop) {
      add(const JumpTargetMissedEvent());
      return;
    }
    add(FetchMessagesEvent(
      params: FetchMessagesParamsUC(chatId: state.chatId),
      isLoading: false,
    ));
  }

  void _jumpTargetMissed(JumpTargetMissedEvent event, Emitter<FetchMessagesState> emit) {
    if (state.messageIdToMove == null || state.jumpMissed) return;
    emit(state.copyWith(jumpMissed: true));
  }

  Future<void> _fetchMessageEvent(
    FetchMessagesEvent event,
    Emitter<FetchMessagesState> emit,
  ) async {
    if (event.isFirstPage == true) {
      await _openRealtime(event, emit);
    } else {
      await _loadOlderRealtime(emit);
    }

    if (event.isLoading == true) {
      di<UserOnlineBloc>().add(UserOnlineEvent(userId: event.params.userId));
    }
  }

  void _listener(FetchMessagesParamsUC params) {
    handlePrefetchScrollListener(
      controller: state.scrollController,
      fun: () {
        if (_isLoadingOlder || _reachedTop) return;
        add(FetchMessagesEvent(
          params: FetchMessagesParamsUC(chatId: state.chatId),
          isLoading: false,
        ));
      },
    );
  }

  void _addListenerEvent(
    AddListenerEvent event,
    Emitter<FetchMessagesState> emit,
  ) {
    if (_scrollCallback != null) {
      state.scrollController.removeListener(_scrollCallback!);
    }
    _scrollCallback = () => _listener(event.params);
    state.scrollController.addListener(_scrollCallback!);
  }

  void _removeListenerEvent(
    RemoveListenerEvent event,
    Emitter<FetchMessagesState> emit,
  ) {
    if (_scrollCallback != null) {
      state.scrollController.removeListener(_scrollCallback!);
      _scrollCallback = null;
    }
  }

  Future<void> _reactEvent(
    LocalUpdateReactMessagesEvent event,
    Emitter<FetchMessagesState> emit,
  ) async {
    final ToggleAppBarBloc toggleBloc = di<ToggleAppBarBloc>();

    final selection = toggleBloc.state.messageSelectionMap.values;
    final sid = event.messageId ??
        (selection.isEmpty
            ? null
            : int.tryParse('${selection.first.messageId}'));
    if (sid == null) return;
    await _chatRepo.react(
      roomLocalId: _roomLocalId,
      serverMessageId: sid,
      reactType: event.reactType,
      reactPath: ChatsEndPoints.makeReact,
    );
  }

  Future<void> _localDeleteMessagesEvent(
    LocalDeleteMessagesEvent event,
    Emitter<FetchMessagesState> emit,
  ) async {
    di<ToggleAppBarBloc>().add(const InitAppBarEvent());

    final ids = event.params.messageIds ?? const [];
    if (ids.isNotEmpty) {
      await _chatRepo.deleteMessages(
        roomLocalId: _roomLocalId,
        serverMessageIds: ids,
        forEveryone: event.forEveryone,
        deletePath: ChatsEndPoints.deleteMessage(event.forEveryone ? '' : 'for_me'),
      );
    }
  }

  Future<void> _retrySendMessageEvent(
    RetrySendMessageEvent event,
    Emitter<FetchMessagesState> emit,
  ) async {
    final clientKey = event.failedMessage.clientKey;
    if (clientKey == null || _roomLocalId == 0) return;

    await _chatRepo.retry(clientKey);
  }

  Future<void> _closeMessagesEvent(
    CloseMessagesEvent event,
    Emitter<FetchMessagesState> emit,
  ) async {
    di<UserOnlineBloc>().add(const StopUserPresenceEvent());
    if (_scrollCallback != null) {
      state.scrollController.removeListener(_scrollCallback!);
      _scrollCallback = null;
    }
    await _driftSub?.cancel();
    _driftSub = null;
    _olderPages.clear();
    _liveWindow = const [];
    _oldestSeq = null;
    _reachedTop = false;
    _roomLocalId = 0;
    _serverRoomId = 0;
    emit(state.copyWith(data: []));
    try {
      await _realtimeClient.closeChat(
        peerUserId: int.tryParse(state.userId) ?? 0,
      );
    } catch (_) {}
    await _closeChatUC(state.chatId);
  }

  @override
  Future<void> close() async {
    await _driftSub?.cancel();
    if (_scrollCallback != null) {
      state.scrollController.removeListener(_scrollCallback!);
      _scrollCallback = null;
    }
    return super.close();
  }
}

import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:general/src/core/constants/enums.dart';
import 'package:general/src/core/constants/extensions.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/layout/notifications/notifications_data.dart';
import 'package:general/src/features/layout/notifications/system_messages_source.dart';
import 'package:general/src/features/layout/notifications/app_messages_entity.dart';
import 'package:general/src/features/layout/notifications/bloc/system_chat_bloc.dart';

/// The chats side of [SystemMessagesSource]: the notifications page reads the
/// inbox (the system tab, newest first) through
/// this instead of importing the chat bloc.
class InboxSystemMessages implements SystemMessagesSource {
  /// [_make] resolves the bloc on first use, not at registration: the module
  /// registers this port before the bloc's own dependencies exist.
  InboxSystemMessages(this._make, this._repo, {this.minGap = const Duration(seconds: 5)});

  /// The least time between two fetches of the first page. A load asked for inside it is not lost: one fetch runs when
  /// the gap ends, however many were asked for, so the server is asked at most once per gap.
  final Duration minGap;
  Timer? _cooldown;
  bool _pending = false;
  bool _pendingLoading = false;

  final GetSystemChatBloc Function() _make;
  final NotificationsRepository Function() _repo;

  /// What was marked read here, by row id, with the date of the row as it was when it was marked: it is drawn read before the next fetch
  /// says so. A row the server has dated later since (a notice that repeats: the same id, unread again) is not covered, the server's word is.
  final Map<int, int?> _opened = {};
  final Map<int, int?> _allRead = {};
  GetSystemChatBloc? _made;
  final _snapshot = ValueNotifier(const SystemMessagesSnapshot());
  int _failureSeq = 0;
  SystemMessagesFailure? _failure;

  GetSystemChatBloc get _bloc {
    final made = _made;
    if (made != null) return made;
    final bloc = _made = _make();
    bloc.stream.listen((_) => _push());
    _push();
    return bloc;
  }

  @override
  ValueListenable<SystemMessagesSnapshot> get snapshot {
    _bloc;
    return _snapshot;
  }

  @override
  bool get isLoaded =>
      _bloc.state.systemReqState.isLoaded;

  @override
  void load({bool showLoading = true}) {
    if (_cooldown != null) {
      _pending = true;
      _pendingLoading = _pendingLoading || showLoading;
      return;
    }
    _fetch(showLoading);
  }

  void _fetch(bool showLoading, [Completer<void>? done]) {
    _bloc.add(GetSystemChatEvent(isLoading: showLoading, done: done));
    _cooldown = Timer(minGap, () {
      _cooldown = null;
      if (!_pending) return;
      final loading = _pendingLoading;
      _pending = false;
      _pendingLoading = false;
      _fetch(loading);
    });
  }

  /// A fetch now, whatever the gap says, for a person who is waiting on its answer. A load that was waiting for the gap is answered by it,
  /// and the gap counts from it. Completes when the answer is in the list, or the request failed.
  Future<void> _fetchNow() {
    _cooldown?.cancel();
    _pending = false;
    _pendingLoading = false;
    final answered = Completer<void>();
    _fetch(false, answered);
    return answered.future;
  }

  @override
  void loadMore() {
    _bloc.add(LoadMoreSystemChatEvent());
  }

  SystemMessageLine _line(SystemAndOfficialMessagesEntity e) =>
      SystemMessageLine(
          id: e.id,
          title: e.title,
          content: e.content,
          url: e.url,
          created: e.created,
          createdAt: e.createdAt,
          img: e.img,
          isRead: e.isRead || _readHere(e),
          fromUserId: e.fromUserId,
          kind: e.kind,
          payload: e.payload);

  static int? _version(SystemAndOfficialMessagesEntity e) => e.createdAt?.microsecondsSinceEpoch;

  bool _readHere(SystemAndOfficialMessagesEntity e) {
    final version = _version(e);
    return _opened.containsKey(e.id) && _opened[e.id] == version || _allRead.containsKey(e.id) && _allRead[e.id] == version;
  }

  static bool _isOlder(SystemAndOfficialMessagesEntity a, SystemAndOfficialMessagesEntity b) {
    final x = a.createdAt, y = b.createdAt;
    return x != null && y != null && x.isBefore(y);
  }

  /// The newest date first, then the newest id, as the server lists them; a row with no readable date is the oldest.
  static int _newestFirst(SystemAndOfficialMessagesEntity a, SystemAndOfficialMessagesEntity b) {
    final x = a.createdAt, y = b.createdAt;
    if (x != null && y != null) {
      final byDate = y.compareTo(x);
      if (byDate != 0) return byDate;
    } else if (x != null || y != null) {
      return x != null ? -1 : 1;
    }
    return b.id.compareTo(a.id);
  }

  /// A notice that repeats keeps its id and gets a later date, so the id is not the age. The same row twice (a page cut before it moved,
  /// a page that came back late) is its newest copy, once.
  List<SystemAndOfficialMessagesEntity> get _entities {
    final byId = <int, SystemAndOfficialMessagesEntity>{};
    for (final e in _bloc.state.systemEntity) {
      final held = byId[e.id];
      if (held == null || !_isOlder(e, held)) byId[e.id] = e;
    }
    return byId.values.toList()..sort(_newestFirst);
  }

  SystemAndOfficialMessagesEntity? _entityOf(int id) {
    for (final e in _entities) {
      if (e.id == id) return e;
    }
    return null;
  }

  @override
  Future<void> markOpened(int id) async {
    final row = _entityOf(id);
    final version = row == null ? null : _version(row);
    if (_opened.containsKey(id) && _opened[id] == version) return;
    _opened[id] = version;
    _push();
    final result = await _repo().open(id);
    // A failed call is not marked: the next open tells the server again.
    result.fold((_) {
      if (_opened[id] == version) _opened.remove(id);
    }, (_) {});
    _push();
  }

  @override
  Future<void> markAllRead() async {
    final covered = <int, int?>{};
    for (final e in _entities) {
      if (e.isRead || _readHere(e)) continue;
      covered[e.id] = _allRead[e.id] = _version(e);
    }
    if (covered.isEmpty) {
      // Nothing here is unread; still tell the server (rows it holds that this list does not).
      final done = await _repo().markAllRead();
      done.fold((_) {}, (_) => load(showLoading: false));
      return;
    }
    _push();
    final result = await _repo().markAllRead();
    // A failed call is not marked: the badge comes back and the next open asks again.
    result.fold((left) {
      covered.forEach((id, version) {
        if (_allRead[id] == version) _allRead.remove(id);
      });
      final text = NetworkExceptions.getErrorMessage(left).trim();
      _failure = SystemMessagesFailure(text.isEmpty ? FailureMessage.unexpectedErrorOccurred.tr() : text, ++_failureSeq);
      _push();
    }, (_) => load(showLoading: false));
  }

  SystemMessageLine? _find(int id) {
    final e = _entityOf(id);
    return e == null ? null : _line(e);
  }

  /// A push names a message the list may not have (newer than the list), or have as it was before it repeated: the same id, dated later, with
  /// its new text, unread again. So the list is asked for again and the line is the one that comes back, the one the person marks read.
  /// When the server does not answer, or the notice is older than the first page (a notice that repeats is always on it), the list's
  /// copy stands.
  @override
  Future<SystemMessageLine?> lineOf(int id) async {
    final known = _find(id);
    try {
      await _fetchNow().timeout(const Duration(seconds: 10));
    } on TimeoutException {
      if (known == null) rethrow;
    }
    return _find(id) ?? known;
  }

  RequestState _state() {
    final s = _bloc.state;
    final both = [s.systemReqState];
    if (both.contains(RequestState.loading)) {
      return _entities.isEmpty ? RequestState.loading : RequestState.loaded;
    }
    if (_entities.isNotEmpty) return RequestState.loaded;
    if (both.contains(RequestState.error)) return RequestState.error;
    if (both.contains(RequestState.offline)) return RequestState.offline;
    if (both.every((r) => r == RequestState.idle)) return RequestState.idle;
    return RequestState.empty;
  }

  void _push() => _snapshot.value = SystemMessagesSnapshot(
        state: _state(),
        lines: [for (final e in _entities) _line(e)],
        loadMoreFailed: _bloc.state.loadMoreFailed,
        failure: _failure,
      );
}

import 'dart:async';
import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import 'package:general/src/features/chats/data/engine/sync_engine.dart';
import 'package:general/src/features/chats/data/local/daos/rooms_dao.dart';
import 'package:shared_preferences/shared_preferences.dart';

enum HistorySyncPhase { idle, running, waiting, done }

@immutable
class HistorySyncStatus {
  const HistorySyncStatus(this.phase, {this.doneRooms = 0, this.totalRooms = 0});

  final HistorySyncPhase phase;
  final int doneRooms;
  final int totalRooms;

  bool get visible =>
      phase == HistorySyncPhase.running || phase == HistorySyncPhase.waiting;

  double? get fraction =>
      totalRooms <= 0 ? null : (doneRooms / totalRooms).clamp(0.0, 1.0);

  @override
  bool operator ==(Object other) =>
      other is HistorySyncStatus &&
      other.phase == phase &&
      other.doneRooms == doneRooms &&
      other.totalRooms == totalRooms;

  @override
  int get hashCode => Object.hash(phase, doneRooms, totalRooms);
}

abstract class HistorySyncStore {
  Future<Map<String, dynamic>?> load();
  Future<void> save(Map<String, dynamic> state);
  Future<void> clear();
}

class PrefsHistorySyncStore implements HistorySyncStore {
  PrefsHistorySyncStore(this.userId);
  final int userId;

  String get _key => 'chat_history_sync_v1_$userId';

  @override
  Future<Map<String, dynamic>?> load() async {
    final raw = (await SharedPreferences.getInstance()).getString(_key);
    if (raw == null) return null;
    try {
      return Map<String, dynamic>.from(jsonDecode(raw) as Map);
    } catch (_) {
      return null;
    }
  }

  @override
  Future<void> save(Map<String, dynamic> state) async {
    await (await SharedPreferences.getInstance())
        .setString(_key, jsonEncode(state));
  }

  @override
  Future<void> clear() async {
    await (await SharedPreferences.getInstance()).remove(_key);
  }
}

class ChatHistorySync {
  ChatHistorySync({
    required SyncEngine engine,
    required RoomsDao roomsDao,
    required HistorySyncStore store,
    Stream<bool>? onlineChanges,
    Future<bool> Function()? hasPendingSends,
    this.retryDelay = const Duration(seconds: 30),
    this.pageGap = const Duration(milliseconds: 30),
  })  : _engine = engine,
        _roomsDao = roomsDao,
        _store = store,
        _online = onlineChanges,
        _pendingSends = hasPendingSends;

  final SyncEngine _engine;
  final RoomsDao _roomsDao;
  final HistorySyncStore _store;
  final Stream<bool>? _online;
  final Future<bool> Function()? _pendingSends;
  final Duration retryDelay;
  final Duration pageGap;

  final ValueNotifier<HistorySyncStatus> status =
      ValueNotifier(const HistorySyncStatus(HistorySyncPhase.idle));

  int _generation = 0;
  bool _running = false;
  Completer<void>? _wake;
  StreamSubscription<bool>? _onlineSub;

  Map<String, dynamic> _state = {};

  Future<void> start() async {
    if (_running) return;
    _running = true;
    final gen = ++_generation;
    try {
      _state = await _store.load() ?? {};
      if (_state['finished'] == true) {
        _set(HistorySyncPhase.done);
        return;
      }
      _onlineSub ??= _online?.listen((online) {
        if (online) _wakeUp();
      });
      await _run(gen);
    } finally {
      if (gen == _generation) _running = false;
    }
  }

  void stop() {
    _generation++;
    _running = false;
    _wakeUp();
    _onlineSub?.cancel();
    _onlineSub = null;
    _set(HistorySyncPhase.idle);
  }

  Future<void> reset() async {
    stop();
    _state = {};
    await _store.clear();
  }

  Future<void> _run(int gen) async {
    bool alive() => gen == _generation;

    while (alive()) {
      try {
        _set(HistorySyncPhase.running);
        await _downloadRoomsList(alive);
        if (!alive()) return;
        await _downloadHistories(alive);
        if (!alive()) return;
        _state['finished'] = true;
        await _store.save(_state);
        _set(HistorySyncPhase.done);
        return;
      } catch (e) {
        if (!alive()) return;
        _set(HistorySyncPhase.waiting);
        await _waitForConnection();
      }
    }
  }

  Future<void> _downloadRoomsList(bool Function() alive) async {
    while (alive() && _state['roomsDone'] != true) {
      await _stepAside();
      final page = await _engine.syncRoomsPage(
        beforeRoomId: _state['roomsCursor'] as int?,
      );
      if (!alive()) return;
      final total = page.total;
      if (total != null) _state['total'] = total;
      _state['roomsCursor'] = page.nextBeforeRoomId;
      if (page.nextBeforeRoomId == null) _state['roomsDone'] = true;
      await _store.save(_state);
      _publish();
      await Future<void>.delayed(pageGap);
    }
  }

  Future<void> _downloadHistories(bool Function() alive) async {
    final done = <int>{
      for (final id in (_state['doneRooms'] as List? ?? const [])) id as int,
    };
    final rooms = await _roomsDao.serverRoomsNewestFirst();
    final knownTotal = (_state['total'] as int?) ?? rooms.length;
    _state['total'] = knownTotal < rooms.length ? rooms.length : knownTotal;
    _publish();

    for (final room in rooms) {
      if (!alive()) return;
      if (done.contains(room.serverRoomId)) continue;
      var more = true;
      while (more && alive()) {
        await _stepAside();
        try {
          final page = await _engine.downloadHistoryPage(
            roomLocalId: room.localId,
            serverRoomId: room.serverRoomId,
          );
          more = page.hasMore;
        } on DioException catch (e) {
          final code = e.response?.statusCode;
          if (code == 403 || code == 404) {
            more = false;
          } else {
            rethrow;
          }
        }
        await Future<void>.delayed(pageGap);
      }
      if (!alive()) return;
      done.add(room.serverRoomId);
      _state['doneRooms'] = done.toList();
      await _store.save(_state);
      _publish();
    }
  }

  Future<void> _stepAside() async {
    final pending = _pendingSends;
    if (pending == null) return;
    for (var i = 0; i < 5; i++) {
      if (!await pending()) return;
      await Future<void>.delayed(const Duration(milliseconds: 200));
    }
  }

  /// Wakes the waiting loop once: a second signal (the connection flaps, or stop() after it) must not complete the same future again.
  void _wakeUp() {
    final wake = _wake;
    if (wake != null && !wake.isCompleted) wake.complete();
  }

  Future<void> _waitForConnection() async {
    final wake = _wake = Completer<void>();
    final timer = Timer(retryDelay, () {
      if (!wake.isCompleted) wake.complete();
    });
    await wake.future;
    timer.cancel();
  }

  void _publish() => _set(
        HistorySyncPhase.running,
        done: ((_state['doneRooms'] as List?) ?? const []).length,
        total: (_state['total'] as int?) ?? 0,
      );

  void _set(HistorySyncPhase phase, {int? done, int? total}) {
    final cur = status.value;
    status.value = HistorySyncStatus(
      phase,
      doneRooms: done ?? cur.doneRooms,
      totalRooms: total ?? cur.totalRooms,
    );
  }

  void dispose() {
    stop();
    status.dispose();
  }
}

import 'dart:async';
import 'dart:convert';
import 'dart:math';

import 'package:general/src/core/constants/end_points.dart';
import 'package:general/src/features/chats/data/local/app_database.dart';
import 'package:general/src/features/chats/data/local/daos/media_uploads_dao.dart';
import 'package:general/src/features/chats/data/local/db_contention.dart';
import 'package:general/src/features/chats/data/local/daos/messages_dao.dart';
import 'package:general/src/features/chats/data/local/daos/outbox_dao.dart';
import 'package:general/src/features/chats/data/local/daos/rooms_dao.dart';
import 'package:general/src/features/chats/data/local/tables/chat_tables.dart';
import 'package:general/src/features/chats/data/engine/outbox_backoff.dart';
import 'package:general/src/features/chats/data/engine/chat_http.dart';
import 'package:general/src/features/chats/data/engine/chat_repository.dart' show ShownEdit;
import 'package:general/src/features/chats/common/link_preview.dart';
import 'package:general/src/core/network/server_error.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/realtime/realtime_link.dart';

class OutboxDrainReport {
  const OutboxDrainReport({
    required this.succeeded,
    required this.failed,
    required this.skipped,
  });

  final int succeeded;
  final int failed;
  final int skipped;

  int get total => succeeded + failed + skipped;
}

class OutboxWorker {
  OutboxWorker({
    required RealtimeHttp http,
    required OutboxDao outboxDao,
    required MessagesDao messagesDao,
    required String sendMessagePath,
    RoomsDao? roomsDao,
    MediaUploadsDao? mediaUploadsDao,
    OutboxBackoff backoff = const OutboxBackoff(),
    Random? random,
    int Function()? clock,
    Duration tickInterval = const Duration(seconds: 5),
    RecoverableDbErrorReporter? onRecoverableDbError,
    void Function(String message)? onRefused,
    Future<void> Function(ShownEdit shown, String? refusal, Map<dynamic, dynamic> answer)? onEditAnswered,
    Future<String?> Function()? socketId,
  })  : _onRefused = onRefused ?? _toastRefusal,
        _onEditAnswered = onEditAnswered,
        _socketId = socketId ?? (() => RealtimeLinks.current.socketId),
        _http = http,
        _outboxDao = outboxDao,
        _messagesDao = messagesDao,
        _roomsDao = roomsDao,
        _sendMessagePath = sendMessagePath,
        _mediaUploadsDao = mediaUploadsDao,
        _backoff = backoff,
        _random = random ?? Random(),
        _clock = clock ?? (() => DateTime.now().millisecondsSinceEpoch),
        _tickInterval = tickInterval,
        _onRecoverableDbError = onRecoverableDbError;

  final RealtimeHttp _http;
  final Future<String?> Function() _socketId;
  final String _sendMessagePath;
  final OutboxDao _outboxDao;
  final MessagesDao _messagesDao;
  final RoomsDao? _roomsDao;
  final MediaUploadsDao? _mediaUploadsDao;
  final OutboxBackoff _backoff;
  final Random _random;
  final int Function() _clock;
  final Duration _tickInterval;

  /// The idempotency key and the socket id of this device: the server leaves this device out of what it publishes for the send.
  Future<Map<String, dynamic>> _sendHeaders(String clientKey) async {
    final socket = await _socketId();
    return {
      'Idempotency-Key': clientKey,
      if (socket != null && socket.isNotEmpty) 'X-Socket-ID': socket,
    };
  }

  final RecoverableDbErrorReporter? _onRecoverableDbError;

  final void Function(String message) _onRefused;

  /// Told what the server said to a queued edit: [refusal] is null when it took the words (then [answer] is its own answer), otherwise why not.
  final Future<void> Function(ShownEdit shown, String? refusal, Map<dynamic, dynamic> answer)? _onEditAnswered;

  static void _toastRefusal(String message) =>
      AppToast.error(navKey.currentContext, message);

  static const int _maxAttempts = 10;

  Timer? _timer;
  bool _running = false;
  bool _suspended = false;

  final Set<int> _drainingRooms = {};
  final Set<int> _dirtyRooms = {};

  void start() {
    _running = true;
    _suspended = false;
    unawaited(drainOnce());
  }

  void stop() {
    _running = false;
    _stopBackstop();
  }

  void pause() {
    _suspended = true;
    _stopBackstop();
  }

  void resume() {
    _suspended = false;
    if (_running) unawaited(drainOnce());
  }

  void _stopBackstop() {
    _timer?.cancel();
    _timer = null;
  }

  Future<void> _syncBackstop() async {
    if (!_running || _suspended) {
      _stopBackstop();
      return;
    }
    final bool hasOps;
    try {
      hasOps = await _outboxDao.hasAnyOps();
    } catch (_) {
      return;
    }
    if (hasOps) {
      _timer ??= Timer.periodic(_tickInterval, (_) => drainOnce());
    } else {
      _stopBackstop();
    }
  }

  Future<OutboxDrainReport> drainOnce() async {
    final report = await _drainOnce();
    unawaited(_syncBackstop());
    return report;
  }

  Future<OutboxDrainReport> _drainOnce() async {
    final now = _clock();
    final List<OutboxData> due;
    try {
      due = await _outboxDao.dueOps(nowMs: now);
    } catch (e, s) {
      if (!isDbLockedError(e)) rethrow;
      _onRecoverableDbError?.call(
          e, s, 'OutboxWorker.drainOnce: database locked — retried next tick');
      return const OutboxDrainReport(succeeded: 0, failed: 0, skipped: 0);
    }
    if (due.isEmpty) {
      return const OutboxDrainReport(succeeded: 0, failed: 0, skipped: 0);
    }
    final roomIds = <int>{for (final op in due) op.roomId};
    final reports = await Future.wait<OutboxDrainReport>(
      roomIds.map((id) => drainRoom(id)),
    );
    return reports.fold<OutboxDrainReport>(
      const OutboxDrainReport(succeeded: 0, failed: 0, skipped: 0),
      (acc, r) => OutboxDrainReport(
        succeeded: acc.succeeded + r.succeeded,
        failed: acc.failed + r.failed,
        skipped: acc.skipped + r.skipped,
      ),
    );
  }

  Future<OutboxDrainReport> drainRoom(int roomId) async {
    if (_drainingRooms.contains(roomId)) {
      _dirtyRooms.add(roomId);
      return const OutboxDrainReport(succeeded: 0, failed: 0, skipped: 0);
    }
    _drainingRooms.add(roomId);
    try {
      final OutboxDrainReport report;
      try {
        report = await _drainRoom(roomId);
      } catch (e, s) {
        if (!isDbLockedError(e)) rethrow;
        _onRecoverableDbError?.call(e, s,
            'OutboxWorker.drainRoom($roomId): database locked — retried next tick');
        _dirtyRooms.remove(roomId);
        return const OutboxDrainReport(succeeded: 0, failed: 1, skipped: 0);
      }
      if (_dirtyRooms.remove(roomId) && report.succeeded > 0) {
        return drainRoom(roomId);
      }
      return report;
    } finally {
      _drainingRooms.remove(roomId);
    }
  }

  Future<OutboxDrainReport> _drainRoom(int roomId) async {
    var succeeded = 0;
    var failed = 0;
    var skipped = 0;
    final waitingOnMedia = <int>{};

    while (true) {
      final now = _clock();
      final batch = await _outboxDao.dueOpsForRoom(
        roomId: roomId,
        nowMs: now,
        limit: waitingOnMedia.length + 1,
      );
      final next = batch.where((o) => !waitingOnMedia.contains(o.localId));
      if (next.isEmpty) break;
      final op = next.first;

      final handled = await _processOp(op);
      if (handled == _OpResult.waitingOnMedia) {
        waitingOnMedia.add(op.localId);
        failed++;
        continue;
      }
      if (handled == _OpResult.success) {
        succeeded++;
        continue;
      }
      if (handled == _OpResult.dropped) {
        skipped++;
        continue;
      }
      failed++;
      break;
    }

    return OutboxDrainReport(
      succeeded: succeeded,
      failed: failed,
      skipped: skipped,
    );
  }

  Future<_OpResult> _processOp(OutboxData op) async {
    switch (op.opType) {
      case OutboxOpType.sendMsg:
        return _processSend(op);
      case OutboxOpType.react:
      case OutboxOpType.delete:
      case OutboxOpType.markRead:
        return _processSimplePost(op);
      case OutboxOpType.edit:
        return _processEdit(op);
      case OutboxOpType.groupOp:
        await _outboxDao.remove(op.localId);
        return _OpResult.dropped;
    }
  }

  /// A queued edit: the server is asked (`PUT`) and whatever it says is told to [_onEditAnswered], which confirms the row or puts the old
  /// words back. It is asked again after a restart while no answer came; a network failure keeps it, a refusal ends it.
  Future<_OpResult> _processEdit(OutboxData op) async {
    final answered = _onEditAnswered;
    final Map<String, dynamic> payload;
    final ShownEdit shown;
    try {
      payload = Map<String, dynamic>.from(jsonDecode(op.payloadJson) as Map);
      shown = ShownEdit.fromJson(Map<String, dynamic>.from(payload.remove('__shown') as Map));
    } catch (_) {
      await _outboxDao.remove(op.localId);
      return _OpResult.dropped;
    }
    final path = payload.remove('__path')?.toString();
    if (answered == null || path == null || path.isEmpty) {
      await _outboxDao.remove(op.localId);
      return _OpResult.dropped;
    }
    try {
      final response = await _http.put(path, data: payload, headers: await _sendHeaders(op.clientKey));
      final body = response.data;
      final answer = body is Map ? (body['data'] is Map ? body['data'] as Map : body) : const {};
      await _outboxDao.remove(op.localId);
      await answered(shown, null, answer);
      return _OpResult.success;
    } on DioException catch (e) {
      final status = e.response?.statusCode;
      if (status != null && _isFinalRefusal(status)) {
        await _outboxDao.remove(op.localId);
        await answered(shown, NetworkExceptions.getErrorMessage(NetworkExceptions.getDioException(e)), const {});
        return _OpResult.dropped;
      }
      return _failSimple(op, 'http_${status ?? 'network'}');
    } catch (e) {
      return _failSimple(op, e.toString());
    }
  }

  Future<_OpResult> _processSimplePost(OutboxData op) async {
    final Map<String, dynamic> payload;
    try {
      final decoded = jsonDecode(op.payloadJson);
      payload = decoded is Map
          ? Map<String, dynamic>.from(decoded)
          : <String, dynamic>{};
    } catch (_) {
      await _outboxDao.remove(op.localId);
      return _OpResult.dropped;
    }

    final path = payload.remove('__path')?.toString();
    if (path == null || path.isEmpty) {
      await _outboxDao.remove(op.localId);
      return _OpResult.dropped;
    }

    try {
      await _http.post(
        path,
        data: payload,
        headers: await _sendHeaders(op.clientKey),
      );
      await _outboxDao.remove(op.localId);
      return _OpResult.success;
    } on DioException catch (e) {
      final status = e.response?.statusCode;
      if (status != null && _isFinalRefusal(status)) {
        Methods.printLog(
          '[outbox] dropped op on $status path=$path body=$payload resp=${e.response?.data}',
          name: 'outbox_worker',
        );
        final refusal = ServerError.fromBody(e.response?.data);
        if (op.opType != OutboxOpType.markRead && refusal != null && refusal.message.isNotEmpty) {
          _onRefused(refusal.message);
        }
        await _outboxDao.remove(op.localId);
        return _OpResult.dropped;
      }
      return _failSimple(op, 'http_${status ?? 'network'}');
    } catch (e) {
      return _failSimple(op, e.toString());
    }
  }

  Future<_OpResult> _failSimple(OutboxData op, String error) async {
    await _outboxDao.recordFailure(
      localId: op.localId,
      nextRetryAt: _backoff.nextRetryAt(op.attempts, _clock(), _random),
      error: error,
    );
    return _OpResult.failure;
  }

  Future<_OpResult> _processSend(OutboxData op) async {
    final Map<String, dynamic> payload;
    try {
      final decoded = jsonDecode(op.payloadJson);
      payload = decoded is Map
          ? Map<String, dynamic>.from(decoded)
          : <String, dynamic>{};
    } catch (_) {
      await _outboxDao.remove(op.localId);
      await _messagesDao.markFailed(op.clientKey);
      return _OpResult.dropped;
    }

    final sendPath = payload.remove('__path')?.toString() ?? _sendMessagePath;

    if (op.mediaLocalRef != null && payload['file'] == null) {
      final remoteUrl = await _resolveMediaUrl(op.mediaLocalRef!);
      if (remoteUrl == null) {
        if (await _isMediaUploadTerminal(op.mediaLocalRef!, op.attempts)) {
          await _outboxDao.remove(op.localId);
          await _messagesDao.markFailed(op.clientKey);
          return _OpResult.dropped;
        }
        return _OpResult.waitingOnMedia;
      }
      final storage = EndPoints.storageURL;
      payload['file'] = payload['type'] == 'video' && remoteUrl.startsWith(storage)
          ? remoteUrl.substring(storage.length)
          : remoteUrl;
    }

    try {
      final response = await _http.post(
        sendPath,
        data: payload,
        headers: await _sendHeaders(op.clientKey),
      );

      final parsed = _parseSendResponse(response.data);
      if (parsed == null) {
        return _fail(op, 'unparseable_send_response');
      }

      await _messagesDao.markSent(
        clientKey: op.clientKey,
        serverMessageId: parsed.serverMessageId,
        serverSeq: parsed.serverSeq,
        serverCreatedAt: parsed.serverCreatedAt,
        linkPreviewAnswered: parsed.linkPreviewAnswered,
        linkPreview: parsed.linkPreview,
      );

      final roomsDao = _roomsDao;
      if (roomsDao != null) {
        final sent = await _messagesDao.findByClientKey(op.clientKey);
        if (sent != null) {
          await roomsDao.applyIncomingMessageMeta(
            roomLocalId: op.roomId,
            lastMessageLocalId: sent.localId,
            serverSeq: parsed.serverSeq,
            serverCreatedAt: parsed.serverCreatedAt ??
                DateTime.now().millisecondsSinceEpoch,
            incrementUnread: false,
          );
        }
      }

      await _outboxDao.remove(op.localId);
      return _OpResult.success;
    } on DioException catch (e) {
      final status = e.response?.statusCode;
      final refusal = ServerError.fromBody(e.response?.data);
      final friendshipRequired = status == 429 && refusal?.code == 'friendship_required';
      if (status != null && _isFinalRefusal(status, friendshipRequired: friendshipRequired)) {
        if (status == 422 || friendshipRequired) {
          if (refusal != null && refusal.message.isNotEmpty) {
            _onRefused(refusal.message);
          }
        }
        await _outboxDao.remove(op.localId);
        await _messagesDao.markFailed(op.clientKey);
        return _OpResult.dropped;
      }
      return _fail(op, 'http_${status ?? 'network'}');
    } catch (e) {
      return _fail(op, e.toString());
    }
  }

  /// A 4xx that retrying cannot change. A dead token (401), a duplicate still being processed (409), a locked row (423),
  /// a slow gateway (408/425) and the rate limit (429) all pass when sent again, so the message stays pending instead of
  /// turning into "not delivered" while the server may already hold it.
  static bool _isFinalRefusal(int status, {bool friendshipRequired = false}) {
    if (status < 400 || status >= 500) return false;
    if (status == 429) return friendshipRequired;
    return !const {401, 408, 409, 423, 425}.contains(status);
  }

  Future<String?> _resolveMediaUrl(String clientKey) async {
    final dao = _mediaUploadsDao;
    if (dao == null) return null;
    final record = await dao.findByClientKey(clientKey);
    if (record == null) return null;
    if (record.uploadState != MediaUploadState.done) return null;
    final url = record.remoteUrl;
    return (url != null && url.isNotEmpty) ? url : null;
  }

  Future<bool> _isMediaUploadTerminal(String clientKey, int attempts) async {
    if (attempts >= 8) return true;
    final dao = _mediaUploadsDao;
    if (dao == null) return true;
    final record = await dao.findByClientKey(clientKey);
    if (record == null) return true;
    return record.uploadState == MediaUploadState.failed;
  }

  Future<_OpResult> _fail(OutboxData op, String error) async {
    if (op.attempts >= _maxAttempts) {
      await _outboxDao.remove(op.localId);
      await _messagesDao.markFailed(op.clientKey);
      return _OpResult.dropped;
    }
    await _outboxDao.recordFailure(
      localId: op.localId,
      nextRetryAt: _backoff.nextRetryAt(op.attempts, _clock(), _random),
      error: error,
    );
    await _messagesDao.updateState(op.clientKey, MessageState.pending);
    return _OpResult.failure;
  }

  _SendAck? _parseSendResponse(dynamic body) {
    Map<String, dynamic>? msg;
    if (body is Map) {
      if (body['data'] is Map) {
        msg = Map<String, dynamic>.from(body['data'] as Map);
      } else if (body['message'] is Map) {
        msg = Map<String, dynamic>.from(body['message'] as Map);
      } else {
        msg = Map<String, dynamic>.from(body);
      }
    }
    if (msg == null) return null;

    final sid = _asInt(msg['id'] ?? msg['server_message_id']);
    final seq = _asInt(msg['server_seq']);
    if (sid == null || seq == null) return null;

    return _SendAck(
      serverMessageId: sid,
      serverSeq: seq,
      serverCreatedAt: _epochMs(msg['created_at'] ?? msg['server_created_at']),
      linkPreview: LinkPreview.encode(msg['link_preview']),
      linkPreviewAnswered: LinkPreview.encode(msg['link_preview']) != null,
    );
  }

  static int? _asInt(dynamic v) {
    if (v == null) return null;
    if (v is int) return v;
    if (v is num) return v.toInt();
    return int.tryParse(v.toString());
  }

  static int? _epochMs(dynamic v) {
    if (v == null) return null;
    if (v is int) return v;
    if (v is num) return v.toInt();
    final parsed = DateTime.tryParse(v.toString());
    return parsed?.millisecondsSinceEpoch;
  }
}

enum _OpResult { success, failure, dropped, waitingOnMedia }

class _SendAck {
  const _SendAck({
    required this.serverMessageId,
    required this.serverSeq,
    this.serverCreatedAt,
    this.linkPreview,
    this.linkPreviewAnswered = false,
  });

  final int serverMessageId;
  final int serverSeq;
  final int? serverCreatedAt;
  final String? linkPreview;
  /// A card in the answer is what the server kept; no card means none yet (the server fetches an unknown page after the send and tells both sides with a `link-preview` event) or an older server: the card of the composer stays.
  final bool linkPreviewAnswered;
}

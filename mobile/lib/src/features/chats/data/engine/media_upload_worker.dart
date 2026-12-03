import 'dart:async';
import 'dart:io';

import 'package:general/src/features/chats/data/engine/media_storage_uploader.dart';
import 'package:general/src/features/chats/data/engine/media_upload_progress.dart';
import 'package:general/src/features/chats/data/local/app_database.dart';
import 'package:general/src/features/chats/data/local/daos/media_uploads_dao.dart';
import 'package:general/src/features/chats/data/local/tables/chat_tables.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/chats/common/send_video_param.dart';

class MediaUploadWorker {
  MediaUploadWorker({
    required MediaUploadsDao mediaUploadsDao,
    required MediaStorageUploader remote,
    OutboxKick? onUploadDone,
    this.onUploaded,
    int Function()? clock,
    Duration tickInterval = const Duration(seconds: 5),
  })  : _dao = mediaUploadsDao,
        _remote = remote,
        _onUploadDone = onUploadDone,
        _tickInterval = tickInterval;

  final MediaUploadsDao _dao;
  final MediaStorageUploader _remote;
  final OutboxKick? _onUploadDone;

  final void Function(String localPath, String remoteUrl)? onUploaded;
  final Duration _tickInterval;

  static const int _maxAttempts = 4;
  final Map<String, int> _attempts = {};

  Timer? _timer;
  bool _draining = false;
  bool _running = false;
  bool _suspended = false;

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
    final bool hasPending;
    try {
      hasPending = (await _dao.pendingUploads(limit: 1)).isNotEmpty;
    } catch (_) {
      return;
    }
    if (hasPending) {
      _timer ??= Timer.periodic(_tickInterval, (_) => drainOnce());
    } else {
      _stopBackstop();
    }
  }

  Future<int> drainOnce() async {
    if (_draining) return 0;
    _draining = true;
    try {
      final pending = await _dao.pendingUploads();
      var done = 0;
      for (final record in pending) {
        final ok = await _uploadOne(record);
        if (ok) done++;
      }
      if (done > 0) _onUploadDone?.call();
      return done;
    } finally {
      _draining = false;
      unawaited(_syncBackstop());
    }
  }

  Future<bool> _uploadOne(MediaUpload record) async {
    final file = File(record.localPath);
    if (!file.existsSync()) {
      await _dao.markFailed(record.clientKey);
      return false;
    }

    final token = MediaUploadProgress.begin(record.clientKey);
    try {
      await _dao.updateProgress(
        clientKey: record.clientKey,
        bytesSent: 0,
        state: MediaUploadState.uploading,
      );

      final presign = await _remote.getPreSignedUrl(
        SendVideoParam(video: file),
      );
      final uploadUrl = presign['upload_url'];
      final storedName = presign['name'];
      if (uploadUrl == null || uploadUrl.isEmpty) {
        return _retryOrFail(record.clientKey);
      }

      final status = await _remote.uploadFileToStorage(
        SendVideoParam(
          video: file,
          preSignedUrl: uploadUrl,
          cancelToken: token,
          onProgress: (sent, total) =>
              MediaUploadProgress.report(record.clientKey, sent, total),
        ),
      );
      if (status < 200 || status >= 300) {
        return _retryOrFail(record.clientKey);
      }

      final remoteUrl = _publicUrl(storedName ?? '', uploadUrl);
      await _dao.markDone(
        clientKey: record.clientKey,
        remoteUrl: remoteUrl,
        thumbRemoteUrl: record.thumbRemoteUrl,
      );
      _attempts.remove(record.clientKey);
      onUploaded?.call(record.localPath, remoteUrl);
      return true;
    } catch (_) {
      if (token.isCancelled) {
        _attempts.remove(record.clientKey);
        await _dao.markFailed(record.clientKey);
        return false;
      }
      return _retryOrFail(record.clientKey);
    } finally {
      MediaUploadProgress.end(record.clientKey);
    }
  }

  /// A dropped connection, an expired link or a slow gateway is not the end of an upload: the bytes go again from the
  /// queue a few times before the bubble shows "not delivered".
  Future<bool> _retryOrFail(String clientKey) async {
    final attempt = (_attempts[clientKey] ?? 0) + 1;
    if (attempt >= _maxAttempts) {
      _attempts.remove(clientKey);
      await _dao.markFailed(clientKey);
      return false;
    }
    _attempts[clientKey] = attempt;
    await _dao.requeue(clientKey);
    return false;
  }

  String _publicUrl(String storedName, String uploadUrl) {
    if (storedName.isNotEmpty) {
      return '${EndPoints.storageURL}$storedName';
    }
    final q = uploadUrl.indexOf('?');
    return q == -1 ? uploadUrl : uploadUrl.substring(0, q);
  }
}

typedef OutboxKick = void Function();

import 'dart:io';

import 'package:crypto/crypto.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/utils/asset_origin.dart';
import 'package:general/src/features/chats/data/engine/sent_media_cache.dart';
import 'package:path/path.dart' as p;
import 'package:path_provider/path_provider.dart';

enum MediaDownloadStatus { idle, downloading, failed, done }

/// Where one received photo or video stands: not downloaded, coming down (with the share that arrived), failed, or on the phone.
@immutable
class MediaDownloadState {
  const MediaDownloadState(this.status, {this.progress = 0, this.file});

  final MediaDownloadStatus status;
  final double progress;
  final File? file;

  static const idle = MediaDownloadState(MediaDownloadStatus.idle);
}

/// The photos and videos received in the chats, kept on the phone as in WhatsApp: a file is downloaded once (by itself, by the
/// auto-download settings, or by the tap on its download button) and then opens from the phone, whatever the cache does. One
/// download per file however many bubbles show it; it can be cancelled; a failed one waits for a retry.
class ChatMediaStore {
  ChatMediaStore({Dio Function()? dio, Future<Directory> Function()? folder, File? Function(String url)? sent})
      : _dio = dio ?? (() => di<Dio>(instanceName: 'downloadDio')),
        _folder = folder ?? _documents,
        _sent = sent ?? SentMediaCache.cached;

  static ChatMediaStore instance = ChatMediaStore();

  final Dio Function() _dio;
  final Future<Directory> Function() _folder;
  final File? Function(String url) _sent;

  Directory? _root;
  Future<void>? _ready;
  final Map<String, ValueNotifier<MediaDownloadState>> _states = {};
  final Map<String, CancelToken> _tokens = {};
  final Map<String, Future<int?>> _sizes = {};

  static Future<Directory> _documents() async {
    final base = await getApplicationDocumentsDirectory();
    return Directory(p.join(base.path, 'chat_media'));
  }

  bool get isReady => _root != null;

  /// Opens the folder; the synchronous lookups answer only after this.
  Future<void> ensureReady() => _ready ??= _open();

  Future<void> _open() async {
    final dir = await _folder();
    await dir.create(recursive: true);
    _root = dir;
  }

  static String _resolve(String url) => EndPoints.getImage(url);

  File? _fileFor(String resolved) {
    final root = _root;
    if (root == null) return null;
    final ext = p.extension(Uri.tryParse(resolved)?.path ?? '');
    final safeExt = RegExp(r'^\.[A-Za-z0-9]{1,5}$').hasMatch(ext) ? ext : '';
    return File(p.join(root.path, '${sha1.convert(resolved.codeUnits)}$safeExt'));
  }

  /// The file on the phone for [url] (a download of ours, or the copy kept when this phone sent it), else null.
  File? localSync(String url) {
    if (url.isEmpty) return null;
    final sent = _sent(url);
    if (sent != null) return sent;
    final file = _fileFor(_resolve(url));
    try {
      if (file != null && file.existsSync() && file.lengthSync() > 0) return file;
    } catch (_) {}
    return null;
  }

  /// What the bubble paints; it follows the download as it goes.
  ValueListenable<MediaDownloadState> watch(String url) {
    final key = _resolve(url);
    return _states.putIfAbsent(key, () {
      final file = localSync(url);
      return ValueNotifier(file == null ? MediaDownloadState.idle : MediaDownloadState(MediaDownloadStatus.done, progress: 1, file: file));
    });
  }

  /// Starts the download of [url] unless it is on the phone or already coming. Never throws.
  Future<void> start(String url) async {
    await ensureReady();
    final key = _resolve(url);
    final state = watch(url) as ValueNotifier<MediaDownloadState>;
    if (state.value.status == MediaDownloadStatus.done || _tokens.containsKey(key)) return;
    final file = _fileFor(key);
    if (file == null || !AssetOrigin.isTrusted(key)) {
      state.value = const MediaDownloadState(MediaDownloadStatus.failed);
      return;
    }
    final token = CancelToken();
    _tokens[key] = token;
    state.value = const MediaDownloadState(MediaDownloadStatus.downloading);
    final part = File('${file.path}.part');
    try {
      await _dio().download(
        key,
        part.path,
        cancelToken: token,
        onReceiveProgress: (got, total) {
          if (total <= 0 || token.isCancelled) return;
          state.value = MediaDownloadState(MediaDownloadStatus.downloading, progress: (got / total).clamp(0.0, 1.0));
        },
      );
      if (token.isCancelled) return;
      await part.rename(file.path);
      state.value = MediaDownloadState(MediaDownloadStatus.done, progress: 1, file: file);
    } catch (e) {
      if (!token.isCancelled) state.value = const MediaDownloadState(MediaDownloadStatus.failed);
    } finally {
      _tokens.remove(key);
      if (await part.exists()) await part.delete().catchError((_) => part);
    }
  }

  /// Stops the download of [url]; the bubble goes back to its download button.
  void cancel(String url) {
    final key = _resolve(url);
    final token = _tokens[key];
    if (token == null) return;
    token.cancel('cancelled by the user');
    (watch(url) as ValueNotifier<MediaDownloadState>).value = MediaDownloadState.idle;
  }

  /// The size of the file on the server, from a header-only request, once per file; null when it is not told.
  Future<int?> sizeOf(String url) => _sizes.putIfAbsent(_resolve(url), () async {
        final key = _resolve(url);
        try {
          if (AssetOrigin.isTrusted(key)) {
            final res = await _dio().head<dynamic>(key);
            return int.tryParse(res.headers.value(Headers.contentLengthHeader) ?? '');
          }
        } catch (_) {}
        return null;
      });

  static String sizeText(int bytes) {
    if (bytes >= 1024 * 1024) return '${(bytes / (1024 * 1024)).toStringAsFixed(1)} MB';
    if (bytes >= 1024) return '${(bytes / 1024).round()} KB';
    return '$bytes B';
  }

  @visibleForTesting
  void resetForTest() {
    _states.clear();
    _tokens.clear();
    _sizes.clear();
    _root = null;
    _ready = null;
  }
}

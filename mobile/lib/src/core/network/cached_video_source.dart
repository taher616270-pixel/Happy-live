import 'dart:async';
import 'dart:io';
import 'dart:math';
import 'dart:typed_data';

import 'package:general/src/core/cache/asset_cache_base.dart';
import 'package:general/src/core/cache/image_cache_manager.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/utils/asset_origin.dart';

/// Where a player reads a video from: a [file] already on the phone, or a [uri] on this device's own loopback that streams it while it is
/// being saved. The owner of the screen picks the player's constructor from which one is set (`VideoPlayerController.file` / `.networkUrl`)
/// and calls [release] when the player goes.
class VideoSourceHandle {
  VideoSourceHandle._(this.file, this.uri, this._onRelease);

  /// The saved file (the second look at a video, and every one after): nothing is requested.
  final File? file;

  /// The loopback address that serves the bytes with `Range` support while the one download writes them to the cache.
  final Uri? uri;

  final void Function()? _onRelease;
  bool _released = false;

  bool get fromCache => file != null;

  /// Tells the source this player is done. A download nobody is watching any more is stopped and its half file thrown away; one that
  /// finished stays in the cache whoever released.
  void release() {
    if (_released) return;
    _released = true;
    _onRelease?.call();
  }
}

/// The one way the app plays a video of ours that it may see again (a status clip, a reel, a moment).
///
/// - The first look: ONE download of the file, on the app's download client. A small server on this phone's loopback hands the player the
///   bytes while they arrive, answering its `Range` requests from the growing file, so the player starts before the file is complete and
///   the file is not fetched a second time to be kept. A request for bytes that have not arrived yet waits for them (a player that asks for
///   the end of an `mp4` first gets it when the download reaches it). When the download completes the file goes into the cache.
/// - Every later look: the file in the cache; no server, no request.
///
/// The loopback server is closed to everything else: it listens on 127.0.0.1 only, every path carries a random token made when the server
/// starts, and a session exists only for a url of our own hosts ([AssetOrigin]).
class CachedVideoSource {
  CachedVideoSource({AssetCacheBase? cache}) : _cache = cache;

  static final CachedVideoSource instance = CachedVideoSource();

  final AssetCacheBase? _cache;

  AssetCacheBase get cache => _cache ?? AssetCacheManager();

  HttpServer? _server;
  InternetAddress? _address;
  Future<HttpServer>? _starting;
  String _token = '';
  final Map<String, _Session> _byKey = {};
  final Map<String, _Session> _byId = {};

  /// How long a session whose player went away is kept before it is thrown away, so a player that comes back (a reel scrolled past and
  /// back) joins the download instead of starting another.
  static Duration graceAfterRelease = const Duration(seconds: 10);

  static final Random _random = Random.secure();

  static String _randomHex(int bytes) => List.generate(bytes, (_) => _random.nextInt(256).toRadixString(16).padLeft(2, '0')).join();

  /// The source for [url], or null when the url is not one of our own hosts (nothing is fetched then) or the loopback server cannot start.
  Future<VideoSourceHandle?> open(String url) async {
    final resolved = _absolute(url);
    if (resolved.isEmpty || !AssetOrigin.isTrusted(resolved)) return null;
    final kept = cache.cachedFileSync(resolved);
    if (kept != null) return VideoSourceHandle._(kept, null, null);

    final HttpServer server;
    try {
      server = await _ensureServer();
    } catch (e) {
      Methods.printLog('[CachedVideoSource] loopback server did not start: $e');
      return null;
    }
    final key = cache.extractRelativePath(resolved);
    var session = _byKey[key];
    if (session == null || session.dead) {
      session = _Session(id: _randomHex(8), url: resolved, resolved: resolved, key: key, owner: this);
      _byKey[key] = session;
      _byId[session.id] = session;
      session.start();
    }
    session.holders++;
    session.cancelDrop();
    final joined = session;
    final uri = Uri(scheme: 'http', host: InternetAddress.loopbackIPv4.address, port: server.port, path: '/$_token/${joined.id}');
    return VideoSourceHandle._(null, uri, () => joined.letGo());
  }

  Future<HttpServer> _ensureServer() {
    final up = _server;
    if (up != null) return Future.value(up);
    return _starting ??= () async {
      final server = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
      _token = _randomHex(16);
      // The system closes a listening socket of an app that went to the background (iOS): the next look binds a new one.
      server.listen(
        _handle,
        onError: (Object e) => Methods.printLog('[CachedVideoSource] server error: $e'),
        onDone: () {
          if (identical(_server, server)) _server = null;
        },
      );
      _server = server;
      _address = server.address;
      return server;
    }().whenComplete(() => _starting = null);
  }

  /// [url] as an absolute address: one that has a scheme is taken as it is, anything else is a path under our storage. Judged by the
  /// scheme, not by whether the text `https` appears somewhere in it (a file may be called `https_intro.mp4`).
  static String _absolute(String url) {
    if (url.isEmpty) return '';
    if (Uri.tryParse(url)?.hasScheme ?? false) return url;
    return '${EndPoints.storageURL}${url.startsWith('/') ? url.substring(1) : url}';
  }

  /// The address the server listens on (null while it is not up).
  @visibleForTesting
  InternetAddress? get boundAddress => _server == null ? null : _address;

  /// The token in every path of the running server (empty while it is not up).
  @visibleForTesting
  String get token => _server == null ? '' : _token;

  /// The half file of the session for [url], while there is one.
  @visibleForTesting
  File? tempFileFor(String url) {
    return _byKey[cache.extractRelativePath(_absolute(url))]?._temp;
  }

  /// Closes the listening socket the way the system does, leaving the sessions as they are.
  @visibleForTesting
  Future<void> dropServerForTest() async => _server?.close(force: true);

  /// Closes the server and every session (tests; the app lets it live for the process).
  Future<void> shutdown() async {
    for (final s in List.of(_byId.values)) {
      s.dispose();
    }
    final server = _server;
    _server = null;
    await server?.close(force: true);
  }

  /// A session that ended (finished or failed) no longer answers [open]: the next look reads the cache or starts a new download. Its id
  /// keeps answering a player that is still reading from it, until [_forget].
  void _forgetKey(_Session s) {
    if (identical(_byKey[s.key], s)) _byKey.remove(s.key);
  }

  void _forget(_Session s) {
    _forgetKey(s);
    _byId.remove(s.id);
  }

  Future<void> _handle(HttpRequest request) async {
    final response = request.response;
    try {
      final parts = request.uri.pathSegments;
      // Only a caller that holds this server's token; anything else gets nothing about what is behind it.
      if (parts.length != 2 || parts[0] != _token || request.method != 'GET' && request.method != 'HEAD') {
        response.statusCode = HttpStatus.forbidden;
        return;
      }
      final session = _byId[parts[1]];
      if (session == null || session.dead) {
        response.statusCode = HttpStatus.notFound;
        return;
      }
      await session.serve(request);
    } catch (swallowedError, swallowedStack) {
      logSwallowed(swallowedError, swallowedStack, 'CachedVideoSource._handle');
    } finally {
      try {
        await response.close();
      } catch (swallowedError, swallowedStack) {
        logSwallowed(swallowedError, swallowedStack, 'CachedVideoSource._handle.close');
      }
    }
  }
}

class _Session {
  _Session({required this.id, required this.url, required this.resolved, required this.key, required this.owner});

  final String id;
  final String url;
  final String resolved;
  final String key;
  final CachedVideoSource owner;

  int holders = 0;
  bool dead = false;
  bool done = false;
  Object? failure;
  int written = 0;
  int? total;
  String contentType = 'video/mp4';

  File? _temp;
  bool _writing = false;
  bool _cleaned = false;
  final _cancel = CancelToken();
  final Completer<void> _headers = Completer<void>();
  final List<Completer<void>> _waiters = [];
  Timer? _dropTimer;
  int _serving = 0;

  void start() {
    unawaited(_download());
  }

  Future<void> _download() async {
    RandomAccessFile? out;
    _writing = true;
    try {
      final folder = await Directory.systemTemp.createTemp('video_source_');
      final temp = File('${folder.path}/clip');
      _temp = temp;
      out = await temp.open(mode: FileMode.write);
      final response = await DioFactory.downloadStream(resolved, cancelToken: _cancel);
      final length = int.tryParse(response.headers.value(Headers.contentLengthHeader) ?? '');
      total = length != null && length > 0 ? length : null;
      contentType = response.headers.value(Headers.contentTypeHeader) ?? contentType;
      if (!_headers.isCompleted) _headers.complete();
      await for (final Uint8List chunk in response.data!.stream) {
        if (dead) return;
        await out.writeFrom(chunk);
        written += chunk.length;
        _wake();
      }
      await out.close();
      out = null;
      total = written;
      done = true;
      owner._forgetKey(this);
      _wake();
      await owner.cache.keepLocalFile(url, temp);
    } catch (e) {
      failure = e;
      owner._forgetKey(this);
      if (!_headers.isCompleted) _headers.complete();
      _wake();
    } finally {
      try {
        await out?.close();
      } catch (swallowedError, swallowedStack) {
        logSwallowed(swallowedError, swallowedStack, 'CachedVideoSource._download.close');
      }
      _writing = false;
      _maybeCleanup();
    }
  }

  void _wake() {
    final waiting = List.of(_waiters);
    _waiters.clear();
    for (final w in waiting) {
      if (!w.isCompleted) w.complete();
    }
  }

  Future<void> _more() {
    final w = Completer<void>();
    _waiters.add(w);
    return w.future;
  }

  void cancelDrop() {
    _dropTimer?.cancel();
    _dropTimer = null;
  }

  void letGo() {
    holders--;
    if (holders > 0) return;
    _dropTimer?.cancel();
    _dropTimer = Timer(CachedVideoSource.graceAfterRelease, () {
      _dropTimer = null;
      if (holders > 0) return;
      // A download nobody watches is stopped; a finished one already lives in the cache.
      if (!done) _cancel.cancel('the player left the video');
      dispose();
    });
  }

  void dispose() {
    if (dead) return;
    dead = true;
    _dropTimer?.cancel();
    owner._forget(this);
    if (!done && !_cancel.isCancelled) _cancel.cancel('closed');
    _wake();
    _maybeCleanup();
  }

  /// The half or spent file goes when nothing writes it and nothing reads it.
  void _maybeCleanup() {
    final temp = _temp;
    // Windows does not delete a file somebody still holds open: wait for the writer and the readers to let go.
    if (temp == null || _cleaned || !dead || _serving > 0 || _writing) return;
    _cleaned = true;
    try {
      temp.parent.delete(recursive: true).catchError((Object _) => temp.parent);
    } catch (swallowedError, swallowedStack) {
      logSwallowed(swallowedError, swallowedStack, 'CachedVideoSource._maybeCleanup');
    }
  }

  Future<void> serve(HttpRequest request) async {
    await _headers.future;
    final response = request.response;
    if (failure != null && written == 0) {
      response.statusCode = HttpStatus.badGateway;
      return;
    }
    _serving++;
    RandomAccessFile? reader;
    try {
      // Without a length the player cannot ask for a range: wait for the whole file, then we know it.
      while (total == null && !done && failure == null && !dead) {
        await _more();
      }
      final size = total;
      if (size == null) {
        response.statusCode = HttpStatus.badGateway;
        return;
      }
      var start = 0;
      var end = size - 1;
      var partial = false;
      final range = request.headers.value(HttpHeaders.rangeHeader);
      if (range != null) {
        final m = RegExp(r'^bytes=(\d*)-(\d*)$').firstMatch(range.trim());
        if (m == null) {
          response.statusCode = HttpStatus.requestedRangeNotSatisfiable;
          response.headers.set(HttpHeaders.contentRangeHeader, 'bytes */$size');
          return;
        }
        final a = m.group(1)!, b = m.group(2)!;
        if (a.isEmpty && b.isEmpty) {
          response.statusCode = HttpStatus.requestedRangeNotSatisfiable;
          response.headers.set(HttpHeaders.contentRangeHeader, 'bytes */$size');
          return;
        }
        if (a.isEmpty) {
          start = max(0, size - int.parse(b));
        } else {
          start = int.parse(a);
          if (b.isNotEmpty) end = min(end, int.parse(b));
        }
        if (start >= size || start > end) {
          response.statusCode = HttpStatus.requestedRangeNotSatisfiable;
          response.headers.set(HttpHeaders.contentRangeHeader, 'bytes */$size');
          return;
        }
        partial = true;
      }
      response.statusCode = partial ? HttpStatus.partialContent : HttpStatus.ok;
      response.headers
        ..set(HttpHeaders.acceptRangesHeader, 'bytes')
        ..set(HttpHeaders.contentTypeHeader, contentType)
        ..set(HttpHeaders.contentLengthHeader, '${end - start + 1}');
      if (partial) response.headers.set(HttpHeaders.contentRangeHeader, 'bytes $start-$end/$size');
      if (request.method == 'HEAD') return;

      final temp = _temp;
      if (temp == null) return;
      reader = await temp.open();
      var pos = start;
      while (pos <= end) {
        while (written <= pos) {
          if (failure != null || dead) return;
          if (done) break;
          await _more();
        }
        if (written <= pos) return;
        final upTo = min(end + 1, written);
        final take = min(upTo - pos, 64 * 1024);
        await reader.setPosition(pos);
        final bytes = await reader.read(take);
        if (bytes.isEmpty) return;
        response.add(bytes);
        await response.flush();
        pos += bytes.length;
      }
    } finally {
      try {
        await reader?.close();
      } catch (swallowedError, swallowedStack) {
        logSwallowed(swallowedError, swallowedStack, 'CachedVideoSource.serve.reader');
      }
      _serving--;
      _maybeCleanup();
    }
  }
}

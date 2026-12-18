import 'dart:async';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/cache/asset_cache_base.dart';
import 'package:general/src/core/network/cached_video_source.dart';
import 'package:general/src/core/cache/image_cache_manager.dart';
import 'package:general/src/core/index.dart';

/// A server that sends [payload] in slow chunks and counts how many times it was asked.
class _Origin implements HttpClientAdapter {
  _Origin(this.payload);
  final Uint8List payload;
  int hits = 0;

  /// Urls that answer 500 the next time they are asked (the entry is removed when it fires).
  final Set<String> failOnce = {};

  /// Milliseconds between chunks.
  int pace = 5;

  /// How many requests were cancelled while they were still being answered.
  int cancelled = 0;

  @override
  Future<ResponseBody> fetch(RequestOptions o, Stream<Uint8List>? r, Future<void>? c) async {
    hits++;
    c?.then((_) => cancelled++);
    if (failOnce.remove(o.uri.toString())) return ResponseBody.fromString('no', 500);
    Stream<Uint8List> chunks() async* {
      for (var i = 0; i < payload.length; i += 10000) {
        await Future<void>.delayed(Duration(milliseconds: pace));
        yield Uint8List.sublistView(payload, i, i + 10000 > payload.length ? payload.length : i + 10000);
      }
    }

    return ResponseBody(chunks(), 200, headers: {
      Headers.contentLengthHeader: ['${payload.length}'],
      Headers.contentTypeHeader: ['video/mp4'],
    });
  }

  @override
  void close({bool force = false}) {}
}

/// A cache that keeps nothing: the finished download cannot be stored.
class _NoKeepCache extends AssetCacheBase {
  @override
  String get boxName => 'no_keep_box';
  @override
  int get maxCacheBytes => 1 << 20;
  @override
  String get logTag => '[NoKeep]';
  @override
  Future<File?> keepLocalFile(String url, File file) async => null;
  @override
  File? cachedFileSync(String url) => null;
}

Future<(int, List<int>)> _get(Uri uri, {String? range, String method = 'GET', void Function(HttpHeaders)? headers}) async {
  final client = HttpClient();
  try {
    final req = await client.openUrl(method, uri);
    if (range != null) req.headers.set(HttpHeaders.rangeHeader, range);
    final res = await req.close();
    headers?.call(res.headers);
    final body = <int>[];
    await for (final c in res) {
      body.addAll(c);
    }
    return (res.statusCode, body);
  } finally {
    client.close(force: true);
  }
}

void main() {
  late Directory tmp;
  late _Origin origin;
  late CachedVideoSource source;
  final payload = Uint8List.fromList(List.generate(100000, (i) => i % 251));
  const url = 'https://cdn.example/files/chat_stories/clip_a1.mp4';

  setUpAll(() async {
    HttpOverrides.global = null;
    tmp = await Directory.systemTemp.createTemp('video_source');
    Hive.init('${tmp.path}/hive');
    EndPoints.androidPath = tmp.path;
    EndPoints.iosPath = tmp.path;
    EndPoints.setStorageBaseUrl('https://cdn.example/files/');
    origin = _Origin(payload);
    GetIt.I.registerSingleton<Dio>(Dio()..httpClientAdapter = origin, instanceName: 'downloadDio');
    source = CachedVideoSource();
  });
  tearDownAll(() async {
    await source.shutdown();
  });

  test('first look: one download, ranges answered from it while it is written; second look: from the file, no request', () async {
    final first = await source.open(url);
    expect(first, isNotNull);
    expect(first!.uri, isNotNull);
    expect(first.fromCache, isFalse);

    // The player starts with the head, then asks for the tail (an mp4 whose index is at the end) before the download has got there.
    final head = await _get(first.uri!, range: 'bytes=0-9');
    expect(head.$1, 206);
    expect(head.$2, payload.sublist(0, 10));
    final tail = await _get(first.uri!, range: 'bytes=90000-');
    expect(tail.$1, 206);
    expect(tail.$2, payload.sublist(90000));
    final whole = await _get(first.uri!);
    expect(whole.$1, 200);
    expect(whole.$2.length, payload.length);
    expect(origin.hits, 1, reason: 'one download serves every range');

    // The finished file lands in the cache.
    final cache = AssetCacheManager();
    for (var i = 0; i < 100 && cache.cachedFileSync(url) == null; i++) {
      await Future<void>.delayed(const Duration(milliseconds: 20));
    }
    expect(cache.cachedFileSync(url), isNotNull);
    first.release();

    final second = await source.open(url);
    expect(second!.file, isNotNull);
    expect(second.uri, isNull);
    expect(second.file!.readAsBytesSync(), payload);
    expect(origin.hits, 1, reason: 'the second look sends no request');
  });

  test('a url outside our hosts is refused and nothing is fetched', () async {
    final before = origin.hits;
    expect(await source.open('https://evil.example/files/chat_stories/x.mp4'), isNull);
    expect(origin.hits, before);
  });

  test('a request without the server token, or with a wrong one, is refused', () async {
    const other = 'https://cdn.example/files/chat_stories/clip_b2.mp4';
    final h = await source.open(other);
    final good = h!.uri!;
    final noToken = good.replace(path: '/${good.pathSegments[1]}');
    expect((await _get(noToken)).$1, 403);
    final wrong = good.replace(path: '/${'0' * 32}/${good.pathSegments[1]}');
    expect((await _get(wrong)).$1, 403);
    final noSession = good.replace(path: '/${good.pathSegments[0]}/nope');
    expect((await _get(noSession)).$1, 404);
    expect((await _get(good, range: 'bytes=0-1')).$1, 206);
    h.release();
  });

  test('two players opening the same video while it downloads share the one download', () async {
    const shared = 'https://cdn.example/files/chat_stories/clip_c3.mp4';
    final before = origin.hits;
    final a = await source.open(shared);
    final b = await source.open(shared);
    expect(b!.uri, a!.uri);
    expect((await _get(a.uri!, range: 'bytes=0-4')).$1, 206);
    expect((await _get(b.uri!, range: 'bytes=5-9')).$1, 206);
    expect(origin.hits, before + 1);
    a.release();
    b.release();
  });

  test('the server listens on loopback only', () async {
    await source.open('https://cdn.example/files/chat_stories/clip_d4.mp4');
    expect(source.boundAddress, isNotNull);
    expect(source.boundAddress!.isLoopback, isTrue);
  });

  test('two servers never share a token', () async {
    final other = CachedVideoSource();
    final h = await other.open('https://cdn.example/files/chat_stories/clip_e5.mp4');
    expect(h, isNotNull);
    expect(other.token, hasLength(32));
    expect(other.token, isNot(source.token));
    await other.shutdown();
  });

  test('a suffix range, a range past the end, a malformed range and HEAD are answered as a player expects', () async {
    final h = (await source.open('https://cdn.example/files/chat_stories/clip_f6.mp4'))!;
    final uri = h.uri!;

    final suffix = await _get(uri, range: 'bytes=-100');
    expect(suffix.$1, 206);
    expect(suffix.$2, payload.sublist(payload.length - 100));

    String? contentRange;
    final past = await _get(uri, range: 'bytes=${payload.length}-', headers: (h) => contentRange = h.value('content-range'));
    expect(past.$1, 416);
    expect(contentRange, 'bytes */${payload.length}');
    expect((await _get(uri, range: 'bytes=abc')).$1, 416);
    expect((await _get(uri, range: 'bytes=-')).$1, 416);
    expect((await _get(uri, range: 'bytes=20-10')).$1, 416);

    String? length;
    String? accept;
    final head = await _get(uri, method: 'HEAD', headers: (h) {
      length = h.value('content-length');
      accept = h.value('accept-ranges');
    });
    expect(head.$1, 200);
    expect(head.$2, isEmpty);
    expect(length, '${payload.length}');
    expect(accept, 'bytes');

    final capped = await _get(uri, range: 'bytes=10-9999999');
    expect(capped.$1, 206);
    expect(capped.$2, payload.sublist(10));
    h.release();
  });

  test('a download that failed is not kept: the next open starts a new one', () async {
    const bad = 'https://cdn.example/files/chat_stories/clip_g7.mp4';
    origin.failOnce.add(bad);
    final first = (await source.open(bad))!;
    expect((await _get(first.uri!, range: 'bytes=0-9')).$1, 502);
    final hitsAfterFailure = origin.hits;
    final second = (await source.open(bad))!;
    expect(second.uri, isNotNull);
    expect((await _get(second.uri!, range: 'bytes=0-9')).$2, payload.sublist(0, 10));
    expect(origin.hits, hitsAfterFailure + 1, reason: 'a new download, not the dead session again');
    first.release();
    second.release();
  });

  test('when the last player goes the half file is thrown away and an unfinished download is not stored', () async {
    final oldGrace = CachedVideoSource.graceAfterRelease;
    CachedVideoSource.graceAfterRelease = const Duration(milliseconds: 20);
    final oldPace = origin.pace;
    origin.pace = 40;
    addTearDown(() {
      CachedVideoSource.graceAfterRelease = oldGrace;
      origin.pace = oldPace;
    });
    const url = 'https://cdn.example/files/chat_stories/clip_h8.mp4';
    final h = (await source.open(url))!;
    expect((await _get(h.uri!, range: 'bytes=0-9')).$1, 206);
    final temp = source.tempFileFor(url)!;
    expect(temp.existsSync(), isTrue);
    h.release();
    for (var i = 0; i < 100 && temp.existsSync(); i++) {
      await Future<void>.delayed(const Duration(milliseconds: 20));
    }
    expect(temp.existsSync(), isFalse, reason: 'the half file is gone');
    expect(AssetCacheManager().cachedFileSync(url), isNull, reason: 'a download nobody watched to the end is not kept');
  });

  test('a finished download that is released leaves no temp file behind and stays in the cache', () async {
    final oldGrace = CachedVideoSource.graceAfterRelease;
    CachedVideoSource.graceAfterRelease = const Duration(milliseconds: 20);
    addTearDown(() => CachedVideoSource.graceAfterRelease = oldGrace);
    const url = 'https://cdn.example/files/chat_stories/clip_i9.mp4';
    final h = (await source.open(url))!;
    expect((await _get(h.uri!, range: 'bytes=0-1')).$1, 206);
    final temp = source.tempFileFor(url)!;
    expect(temp.existsSync(), isTrue);
    expect((await _get(h.uri!)).$2.length, payload.length);
    for (var i = 0; i < 100 && AssetCacheManager().cachedFileSync(url) == null; i++) {
      await Future<void>.delayed(const Duration(milliseconds: 20));
    }
    h.release();
    for (var i = 0; i < 100 && temp.existsSync(); i++) {
      await Future<void>.delayed(const Duration(milliseconds: 20));
    }
    expect(temp.existsSync(), isFalse);
    expect(AssetCacheManager().cachedFileSync(url), isNotNull);
  });

  test('a listening socket the system closed is replaced by the next open', () async {
    final before = (await source.open('https://cdn.example/files/chat_stories/clip_j10.mp4'))!;
    final oldPort = before.uri!.port;
    await source.dropServerForTest();
    for (var i = 0; i < 50 && source.boundAddress != null; i++) {
      await Future<void>.delayed(const Duration(milliseconds: 10));
    }
    expect(source.boundAddress, isNull, reason: 'the source noticed the socket was closed');
    final after = (await source.open('https://cdn.example/files/chat_stories/clip_k11.mp4'))!;
    expect((await _get(after.uri!, range: 'bytes=0-3')).$1, 206);
    expect(after.uri!.port == oldPort && after.uri!.pathSegments[0] == before.uri!.pathSegments[0], isFalse);
  });

  test('a download that finished but could not be stored is not joined again: the next open starts a new one', () async {
    final loose = CachedVideoSource(cache: _NoKeepCache());
    const url = 'https://cdn.example/files/chat_stories/clip_l12.mp4';
    final first = (await loose.open(url))!;
    expect((await _get(first.uri!)).$2.length, payload.length);
    await Future<void>.delayed(const Duration(milliseconds: 100));
    final hits = origin.hits;
    final second = (await loose.open(url))!;
    expect((await _get(second.uri!, range: 'bytes=0-3')).$1, 206);
    expect(origin.hits, hits + 1, reason: 'the first session is over: a new download');
    expect(second.uri!.pathSegments[1], isNot(first.uri!.pathSegments[1]));
    await loose.shutdown();
  });

  test('the last player going stops an unfinished download at the origin, and never one that finished', () async {
    final oldGrace = CachedVideoSource.graceAfterRelease;
    CachedVideoSource.graceAfterRelease = const Duration(milliseconds: 20);
    final oldPace = origin.pace;
    origin.pace = 40;
    addTearDown(() {
      CachedVideoSource.graceAfterRelease = oldGrace;
      origin.pace = oldPace;
    });
    final before = origin.cancelled;
    final h = (await source.open('https://cdn.example/files/chat_stories/clip_m13.mp4'))!;
    expect((await _get(h.uri!, range: 'bytes=0-9')).$1, 206);
    h.release();
    for (var i = 0; i < 100 && origin.cancelled == before; i++) {
      await Future<void>.delayed(const Duration(milliseconds: 20));
    }
    expect(origin.cancelled, before + 1, reason: 'the origin connection was cancelled');

    origin.pace = 1;
    final done = (await source.open('https://cdn.example/files/chat_stories/clip_n14.mp4'))!;
    expect((await _get(done.uri!)).$2.length, payload.length);
    await Future<void>.delayed(const Duration(milliseconds: 100));
    done.release();
    await Future<void>.delayed(const Duration(milliseconds: 200));
    expect(origin.cancelled, before + 1, reason: 'a finished download is never cancelled');
  });
}

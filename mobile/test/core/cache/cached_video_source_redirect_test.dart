import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/cache/image_cache_manager.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/network/cached_video_source.dart';

/// Real sockets: our storage host answers a redirect to another host, which counts the visits it gets.
void main() {
  late Directory tmp;
  late HttpServer origin;
  late HttpServer elsewhere;
  var visitsElsewhere = 0;

  setUpAll(() async {
    HttpOverrides.global = null;
    tmp = await Directory.systemTemp.createTemp('video_redirect');
    Hive.init('${tmp.path}/hive');
    EndPoints.androidPath = tmp.path;
    EndPoints.iosPath = tmp.path;
    elsewhere = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
    elsewhere.listen((r) {
      visitsElsewhere++;
      r.response
        ..headers.contentLength = 4
        ..add([1, 2, 3, 4]);
      r.response.close();
    });
    origin = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
    origin.listen((r) {
      r.response
        ..statusCode = HttpStatus.found
        ..headers.set('location', 'http://localhost:${elsewhere.port}/evil.mp4');
      r.response.close();
    });
    EndPoints.setStorageBaseUrl('http://127.0.0.1:${origin.port}/files/');
    GetIt.I.registerSingleton<Dio>(DioFactory.createDownloadDio(), instanceName: 'downloadDio');
  });
  tearDownAll(() async {
    await origin.close(force: true);
    await elsewhere.close(force: true);
  });

  test('a redirect from our host to another host is not followed, and nothing is stored', () async {
    final source = CachedVideoSource();
    const url = 'chat_stories/redirected.mp4';
    final full = 'http://127.0.0.1:${origin.port}/files/$url';
    final handle = (await source.open(full))!;
    final client = HttpClient();
    final req = await client.getUrl(handle.uri!);
    req.headers.set(HttpHeaders.rangeHeader, 'bytes=0-3');
    final res = await req.close();
    await res.drain<void>();
    client.close(force: true);

    expect(res.statusCode, 502);
    expect(visitsElsewhere, 0, reason: 'the host the redirect named was never visited');
    expect(AssetCacheManager().cachedFileSync(full), isNull);
    handle.release();
    await source.shutdown();
  });

  test('a relative path that happens to contain the text https is still ours; a foreign absolute url is refused', () async {
    final source = CachedVideoSource();
    final relative = await source.open('chat_stories/https_clip.mp4');
    expect(relative, isNotNull, reason: 'no scheme: it is a path under our storage, whatever its name says');
    relative!.release();
    expect(await source.open('http://evil.example/https/x.mp4'), isNull);
    await source.shutdown();
  });
}

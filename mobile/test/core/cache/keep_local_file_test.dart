import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/cache/image_cache_manager.dart';
import 'package:general/src/core/constants/end_points.dart';
import 'package:hive/hive.dart';

void main() {
  late Directory tmp;
  late Directory docs;
  late AssetCacheManager cache;

  setUpAll(() async {
    tmp = await Directory.systemTemp.createTemp('keep_local_file');
    docs = Directory('${tmp.path}/docs')..createSync();
    Hive.init('${tmp.path}/hive');
    EndPoints.androidPath = docs.path;
    EndPoints.iosPath = docs.path;
    EndPoints.setStorageBaseUrl('https://cdn.example/files/');
    // Built after Hive is pointed at a folder: the singleton opens its box on creation.
    cache = AssetCacheManager();
  });
  tearDownAll(() async {
    await Hive.close();
    try {
      tmp.deleteSync(recursive: true);
    } on FileSystemException {
      // Windows may still hold the box file for a moment.
    }
  });

  File sent(String name, List<int> bytes) =>
      File('${tmp.path}/$name')..writeAsBytesSync(bytes);

  test('a file the user sent is served from disk under the url the server gives', () async {
    final local = sent('pic.jpg', [1, 2, 3, 4]);
    const url = 'https://cdn.example/files/chat/pic1.jpg';

    final kept = await cache.keepLocalFile(url, local);

    expect(kept, isNotNull);
    expect(kept!.readAsBytesSync(), [1, 2, 3, 4]);
    expect(local.existsSync(), isTrue, reason: 'the original stays');
    // The sync hit is what a bubble paints in its first frame; no download runs.
    expect(cache.cachedFileSync(url)?.path, kept.path);
    final again = await cache.getCachedAsset(url);
    expect(again!.path, kept.path);
    // And the index knows it, so the eviction pass does not treat it as a stray.
    expect(Hive.box<String>('asset_cache_box').containsKey('chat/pic1.jpg'), isTrue);
  });

  test('a foreign host, a missing file and an empty file are refused', () async {
    expect(await cache.keepLocalFile('https://cdn.example/files/a.jpg', File('${tmp.path}/nope.jpg')), isNull);
    expect(await cache.keepLocalFile('https://cdn.example/files/b.jpg', sent('e.jpg', [])), isNull);
    expect(cache.cachedFileSync('https://cdn.example/files/b.jpg'), isNull);
    expect(await cache.keepLocalFile('https://evil.example/c.jpg', sent('c.jpg', [9])), isNull);
  });

  test('a foreign host with a perfectly valid path is refused and nothing is written', () async {
    const url = 'https://evil.example/files/chat/planted.jpg';
    expect(await cache.keepLocalFile(url, sent('p.jpg', [9])), isNull);
    expect(cache.cachedFileSync(url), isNull);
    expect(cache.cachedFileSync('https://cdn.example/files/chat/planted.jpg'), isNull);
    expect(File('${cache.getCachePath()}/evil.example/files/chat/planted.jpg').existsSync(), isFalse);
    expect(Hive.box<String>('asset_cache_box').keys.any((k) => '$k'.contains('planted')), isFalse);
  });

  test('a foreign host whose url carries our storage prefix is refused (its key is a clean path)', () async {
    // The key is cut at our prefix, so on every platform it is a valid path: only the host check stops it.
    const url = 'https://evil.example/redirect?u=https://cdn.example/files/chat/smuggled.jpg';
    expect(await cache.keepLocalFile(url, sent('m.jpg', [9])), isNull);
    expect(File('${cache.getCachePath()}/chat/smuggled.jpg').existsSync(), isFalse);
    expect(Hive.box<String>('asset_cache_box').keys.any((k) => '$k'.contains('smuggled')), isFalse);
  });

  test('a key that climbs out of the cache folder is refused and nothing lands outside', () async {
    final outside = File('${docs.path}/escaped.jpg');
    for (final url in [
      'https://cdn.example/files/../../../escaped.jpg',
      'https://cdn.example/files/chat/../../../../escaped.jpg',
    ]) {
      expect(await cache.keepLocalFile(url, sent('x.jpg', [1])), isNull, reason: url);
    }
    expect(outside.existsSync(), isFalse);
    expect(File('${tmp.path}/escaped.jpg').existsSync(), isFalse);
  });

  test('keeping the same url twice replaces the bytes', () async {
    const url = 'https://cdn.example/files/chat/same.jpg';
    await cache.keepLocalFile(url, sent('s1.jpg', [1]));
    await cache.keepLocalFile(url, sent('s2.jpg', [7, 7]));
    expect(cache.cachedFileSync(url)!.readAsBytesSync(), [7, 7]);
  });
}

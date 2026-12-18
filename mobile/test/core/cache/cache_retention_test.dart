import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/cache/asset_cache_base.dart';
import 'package:general/src/core/cache/cache_retention.dart';
import 'package:general/src/core/cache/image_cache_manager.dart';
import 'package:general/src/core/constants/end_points.dart';
import 'package:hive/hive.dart';

int _n = 0;

/// A cache with its own numbers (a feature's cache): the base's `configure` is what moves them.
class _Cache extends AssetCacheBase {
  _Cache() : _id = _n++;
  final int _id;
  @override
  String get boxName => 'retention_test_${_id}_box';
  @override
  int get maxCacheBytes => 1 << 30;
  @override
  Duration get maxAge => const Duration(days: 365);
  @override
  String get logTag => '[RetentionTest]';
  @override
  Duration get inUseWindow => Duration.zero;
}

void main() {
  late Directory tmp;

  setUpAll(() async {
    tmp = await Directory.systemTemp.createTemp('retention');
    Hive.init('${tmp.path}/hive');
    EndPoints.androidPath = tmp.path;
    EndPoints.iosPath = tmp.path;
    EndPoints.setStorageBaseUrl('https://cdn.example/files/');
  });
  tearDown(AssetCacheBase.resetConfigured);

  test('the owner numbers, in one place', () {
    expect(CacheRetention.storyAge, const Duration(hours: 24));
    expect(CacheRetention.feedAge, const Duration(days: 3));
    expect(CacheRetention.pictureAge, const Duration(days: 4));
    expect(CacheRetention.videoBytes, 300 * 1024 * 1024);
    expect(CacheRetention.imageBytes, 150 * 1024 * 1024);
  });

  test('the picture cache takes its ceiling and age from the constants, and configure moves them', () {
    final images = AssetCacheManager();
    expect(images.effectiveLimits, (bytes: CacheRetention.imageBytes, age: CacheRetention.pictureAge));
    AssetCacheBase.configure('asset_cache_box', maxBytes: 1234, maxAge: const Duration(hours: 5));
    expect(images.effectiveLimits, (bytes: 1234, age: const Duration(hours: 5)));
    AssetCacheBase.configure('asset_cache_box', maxBytes: 99);
    expect(images.effectiveLimits.age, CacheRetention.pictureAge, reason: 'asking again replaces the limits, an absent one is the cache\'s own');
  });

  test('a cache in a feature is held to the ceiling it was configured with: the coldest file goes first', () async {
    final cache = _Cache();
    await cache.initHive();
    Future<File> put(String name, int size, DateTime when) async {
      final f = File('${cache.getCachePath()}/$name')..createSync(recursive: true);
      f.writeAsBytesSync(List.filled(size, 1));
      f.setLastModifiedSync(when);
      await cache.cacheBox!.put(name, name);
      return f;
    }

    final now = DateTime.now();
    final cold = await put('cold.mp4', 100, now.subtract(const Duration(hours: 3)));
    final warm = await put('warm.mp4', 100, now.subtract(const Duration(hours: 2)));
    final hot = await put('hot.mp4', 100, now.subtract(const Duration(hours: 1)));

    await cache.evictExpiredCache();
    expect([cold, warm, hot].every((f) => f.existsSync()), isTrue, reason: 'no ceiling configured: nothing leaves');

    AssetCacheBase.configure(cache.boxName, maxBytes: 250);
    await cache.evictExpiredCache();
    expect(cold.existsSync(), isFalse, reason: 'over the configured ceiling: the coldest goes');
    expect(warm.existsSync() && hot.existsSync(), isTrue);
  });

  test('a cache in a feature is held to the age it was configured with', () async {
    final cache = _Cache();
    await cache.initHive();
    final f = File('${cache.getCachePath()}/old.mp4')..createSync(recursive: true);
    f.writeAsBytesSync([1]);
    f.setLastModifiedSync(DateTime.now().subtract(const Duration(days: 4)));
    await cache.cacheBox!.put('old.mp4', 'old.mp4');

    await cache.evictExpiredCache();
    expect(f.existsSync(), isTrue, reason: 'its own age is a year');
    AssetCacheBase.configure(cache.boxName, maxAge: CacheRetention.feedAge);
    await cache.evictExpiredCache();
    expect(f.existsSync(), isFalse, reason: 'four days is past the three the owner set');
  });
}

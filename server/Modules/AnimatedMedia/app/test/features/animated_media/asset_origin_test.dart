// app#200 review: a product animation is only fetched or played from our own
// storage / API host. Any other host falls back, with a log line, in the one
// central place (AssetOrigin) and at every player that hands out a file.
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/features/animated_media/cache/alpha_cache_manager.dart';
import 'package:general/src/features/animated_media/cache/svga_cache_manager.dart';
import 'package:general/src/features/animated_media/cache/vap_cache_manager.dart';
import 'package:general/src/core/constants/end_points.dart';
import 'package:hive/hive.dart';

void main() {
  setUpAll(() => Hive.init(Directory.systemTemp.createTempSync('ao').path));
  setUp(() => EndPoints.setStorageBaseUrl('https://cdn.example/files/'));

  group('the cache managers that fetch animations', () {
    final managers = {
      'svga': (String u) => SVGAAssetCacheManager().resolvedUrl(u),
      'vap': (String u) => VapAssetCacheManager().resolvedUrl(u),
      'alpha': (String u) => AlphaAssetCacheManager().resolvedUrl(u),
    };
    for (final entry in managers.entries) {
      test('${entry.key}: a foreign host is refused, ours is resolved',
          () {
        expect(entry.value('https://evil.example/a.bin'), isNull);
        expect(entry.value('https://cdn.example.evil.example/a.bin'), isNull);
        expect(entry.value('https://cdn.example/files/a.bin'),
            'https://cdn.example/files/a.bin');
        expect(entry.value('a.bin'), 'https://cdn.example/files/a.bin');
      });
    }
  });
}

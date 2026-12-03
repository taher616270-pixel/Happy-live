import 'package:general/src/core/base/cache_clearers.dart';
import 'package:general/src/core/cache/image_cache_manager.dart';
import 'package:general/src/core/cache/login_video_cache.dart';
import 'package:general/src/core/cache/svg_cache_manager.dart';

/// Puts the base's own asset caches (pictures, svg, the login video) in the
/// cache slot, so the clear button, the size figure and the start-up eviction
/// reach them the same way they reach a feature's cache.
void registerBaseCacheClearers() {
  cacheClearers
    ..register(CacheClearer(
      id: 'base.images',
      evictExpired: () => AssetCacheManager().evictExpiredCache(),
      clearAll: () => AssetCacheManager().clearAllCache(),
      clearLegacy: () => AssetCacheManager().clearLegacyLayout(),
      sizeBytes: () => AssetCacheManager().getCacheSize(),
    ))
    ..register(CacheClearer(
      id: 'base.svg',
      evictExpired: () => SvgCacheManager().evictExpiredCache(),
      clearAll: () => SvgCacheManager().clearAllCache(),
      clearLegacy: () => SvgCacheManager().clearLegacyLayout(),
      sizeBytes: () => SvgCacheManager().getCacheSize(),
    ))
    ..register(CacheClearer(
      id: 'base.login_video',
      evictExpired: () => LoginVideoCache().evictExpiredCache(),
      clearAll: () => LoginVideoCache().clearAllCache(),
      clearLegacy: () => LoginVideoCache().clearLegacyLayout(),
      sizeBytes: () => LoginVideoCache().getCacheSize(),
    ));
}

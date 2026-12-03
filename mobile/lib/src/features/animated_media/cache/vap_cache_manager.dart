import 'package:general/src/core/cache/asset_cache_base.dart';

/// Disk cache for VAP animations (alpha-channel MP4 gift effects).
class VapAssetCacheManager extends AssetCacheBase {
  static final VapAssetCacheManager _instance =
      VapAssetCacheManager._internal();
  factory VapAssetCacheManager() => _instance;
  VapAssetCacheManager._internal() {
    initAsync();
  }

  @override
  String get boxName => 'vap_cache_box';

  @override
  bool get onlyOurOrigin => true;

  @override
  int get maxCacheBytes => 200 * 1024 * 1024; // 200 MB

  @override
  String get logTag => '[VapCache]';
}

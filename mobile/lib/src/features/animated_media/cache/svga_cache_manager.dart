import 'package:general/src/core/cache/asset_cache_base.dart';

/// Disk cache for SVGA animations (gift effects, entry effects, banners).
///
/// Pure configuration over [AssetCacheBase] — the behaviour is the shared one.
class SVGAAssetCacheManager extends AssetCacheBase {
  static final SVGAAssetCacheManager _instance =
      SVGAAssetCacheManager._internal();
  factory SVGAAssetCacheManager() => _instance;
  SVGAAssetCacheManager._internal() {
    initAsync();
  }

  @override
  String get boxName => 'svga_cache_box';

  @override
  bool get onlyOurOrigin => true;

  @override
  int get maxCacheBytes => 50 * 1024 * 1024; // 50 MB

  @override
  String get logTag => '[SVGACache]';
}

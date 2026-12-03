import 'dart:io';

import 'package:general/src/core/cache/asset_cache_base.dart';

/// Disk cache for SVG assets (icons, static decorations).
///
/// Everything but the SVG-only filter and the size cap comes from
/// [AssetCacheBase].
class SvgCacheManager extends AssetCacheBase {
  static final SvgCacheManager _instance = SvgCacheManager._internal();
  factory SvgCacheManager() => _instance;
  SvgCacheManager._internal() {
    initAsync();
  }

  @override
  String get boxName => 'svg_cache_box';

  @override
  int get maxCacheBytes => 30 * 1024 * 1024; // 30 MB

  @override
  String get logTag => '[SvgCache]';

  /// This manager only handles `.svg`; anything else is not ours to cache.
  @override
  String? resolveUrl(String url) {
    final resolved = super.resolveUrl(url);
    if (resolved == null || !resolved.endsWith('.svg')) return null;
    return resolved;
  }

  Future<File?> getCachedSvg(String url) => getCachedAsset(url);
}

import 'dart:io';

import 'package:general/src/features/animated_media/cache/alpha_cache_manager.dart';
import 'package:general/src/features/animated_media/cache/svga_cache_manager.dart';
import 'package:general/src/features/animated_media/cache/vap_cache_manager.dart';
import 'package:general/src/features/animated_media/cache/video_cache_manager.dart';
import 'package:general/src/core/cache/asset_cache_base.dart';
import 'package:general/src/core/cache/image_cache_manager.dart';
import 'package:general/src/core/constants/end_points.dart';

/// The cache that holds a product's art, by the `image_type` the server gives it:
/// `svga`, `mp4`, `vap` and `alpha` are animations; anything else is a picture.
AssetCacheBase assetCacheFor(String? imageType) => switch (imageType) {
      'svga' => SVGAAssetCacheManager(),
      'mp4' => VideoAssetCacheManager(),
      'vap' => VapAssetCacheManager(),
      'alpha' => AlphaAssetCacheManager(),
      _ => AssetCacheManager(),
    };

/// The file already on the device for [url], or null. Never downloads.
Future<File?> cachedAsset(String? url, {String? imageType}) =>
    assetCacheFor(imageType).isExistFile(url ?? '');

/// Makes sure [url] is on the device: the cached file when it is there,
/// otherwise a download into the right cache, reporting progress from 0 to 1.
/// Returns the file, or null when the download failed.
Future<File?> ensureAsset(
  String? url, {
  String? imageType,
  void Function(double progress)? onProgress,
}) async {
  final raw = url ?? '';
  final cache = assetCacheFor(imageType);
  final hit = await cache.isExistFile(raw);
  if (hit != null) return hit;
  return cache.downloadWithProgress(
    EndPoints.getImage(raw),
    onReceiveProgress: onProgress == null
        ? null
        : (received, total) {
            if (total != -1) onProgress(received / total);
          },
  );
}

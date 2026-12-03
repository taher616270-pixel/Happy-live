import 'dart:io';

import 'package:general/src/core/cache/image_cache_manager.dart';
import 'package:general/src/core/index.dart';

class SentMediaCache {
  SentMediaCache._();

  static Future<void> keep(String localPath, String remoteUrl) async {
    try {
      final resolved = EndPoints.getImage(remoteUrl);
      if (resolved.isEmpty) return;
      await AssetCacheManager().keepLocalFile(resolved, File(localPath));
    } catch (e, s) {
      Methods.recordNonFatal(e, s, reason: 'Keeping a sent file in the cache failed');
    }
  }

  static File? cached(String url) => AssetCacheManager().cachedFileSync(EndPoints.getImage(url));
}

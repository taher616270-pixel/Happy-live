import 'dart:async';
import 'dart:io';

import 'package:general/src/core/cache/asset_cache_base.dart';
import 'package:general/src/core/index.dart';
import 'package:path_provider/path_provider.dart';

/// Disk cache for MP4 gift/entry videos.
///
/// Adds one thing to [AssetCacheBase]: a one-time move of entries that predate
/// the switch away from the OS temp dir.
class VideoAssetCacheManager extends AssetCacheBase {
  static final VideoAssetCacheManager _instance =
      VideoAssetCacheManager._internal();
  factory VideoAssetCacheManager() => _instance;
  VideoAssetCacheManager._internal() {
    initAsync();
  }

  @override
  String get boxName => 'video_cache_box';

  @override
  int get maxCacheBytes => 250 * 1024 * 1024; // 250 MB

  @override
  String get logTag => '[VideoCache]';

  bool _migrationDone = false;

  @override
  Future<void> ensureInitialized() async {
    await super.ensureInitialized();
    // One-time soft migration: videos used to live in the OS temp dir, which
    // Android/iOS purge under storage pressure (full gift re-downloads). Move
    // any still-valid files to the permanent Documents dir. Runs here (not in
    // initHive) because EndPoints.localPath is set in parallel during startup
    // and is only guaranteed present by first use.
    if (!_migrationDone && EndPoints.localPath.isNotEmpty) {
      _migrationDone = true;
      unawaited(_migrateFromTempDir());
    }
  }

  /// Best-effort move of previously-cached videos from the old temp-dir
  /// location to the permanent dir. Failures are ignored — the system owns
  /// temp cleanup and a missed file is just a re-download.
  Future<void> _migrateFromTempDir() async {
    try {
      final oldBase = (await getTemporaryDirectory()).path;
      final newBase = getCachePath();
      if (oldBase == newBase || newBase.isEmpty) return;
      final keys = cacheBox?.keys.cast<String>().toList() ?? [];
      for (final key in keys) {
        try {
          final oldFile = File('$oldBase/$key');
          if (!await oldFile.exists()) continue;
          final newFile = File('$newBase/$key');
          if (await newFile.exists()) continue;
          if (await oldFile.length() <= 0) continue;
          await newFile.parent.create(recursive: true);
          await oldFile.rename(newFile.path);
        } catch (_) {}
      }
    } catch (e) {
      Methods.printLog('$logTag temp-dir migration skipped: $e');
    }
  }
}

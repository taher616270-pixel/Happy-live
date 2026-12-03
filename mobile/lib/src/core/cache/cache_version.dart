import 'package:general/src/core/base/cache_clearers.dart';
import 'package:general/src/core/utils/cache/hive_manager.dart';
import 'package:general/src/core/utils/cache/keys_manager.dart';

/// The layout of what the app keeps on disk. After an update that changes it, the first start wipes every
/// registered cache once and the media downloads again; nothing is moved between layouts.
abstract final class CacheVersion {
  const CacheVersion._();

  static const int current = 2;
  static const String _key = 'cache_version';

  static Future<void> apply() async {
    final hive = HiveManager();
    if (hive.getData<int>(KeysManager.USER_BOX, _key) == current) return;
    // Version 2 moved the shared files from the Documents root to cache/shared: drop the old files first.
    await CacheClearers.clearLegacy();
    await CacheClearers.clearAll();
    await hive.saveData<int>(KeysManager.USER_BOX, _key, current);
  }
}

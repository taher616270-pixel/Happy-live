import 'package:hive/hive.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/utils/cache/keys_manager.dart';

/// The last time (UTC seconds) a download was stored. The app-check sends it
/// and the server answers whether that download changed since. Each feature
/// holds its own stamps and announces them with [announce].
class CacheStamp {
  const CacheStamp(this.key);

  /// The key under the stamps box (the names phones already hold, so an update
  /// keeps the cache).
  final String key;

  Future<int?> read() async {
    if (!Hive.isBoxOpen(KeysManager.Last_Time_Cache_Box)) {
      try {
        await Hive.openBox(KeysManager.Last_Time_Cache_Box);
      } catch (_) {
        return null;
      }
    }
    return Hive.box(KeysManager.Last_Time_Cache_Box).get(key) as int?;
  }

  Future<void> save() async {
    if (!Hive.isBoxOpen(KeysManager.Last_Time_Cache_Box)) {
      await Hive.openBox(KeysManager.Last_Time_Cache_Box);
    }
    final seconds = DateTime.now().toUtc().millisecondsSinceEpoch ~/ 1000;
    await Hive.box(KeysManager.Last_Time_Cache_Box).put(key, seconds);
  }

  /// Adds this stamp to the app-check request under [requestKey].
  void announce(String requestKey, String feature) => Places.register(
        appCheckParamsPlace,
        PlaceEntry(id: requestKey, feature: feature, data: {'read': () => read()}),
      );
}

/// The stamps of what the base itself downloads: the palette and the background.
abstract final class BaseStamps {
  const BaseStamps._();

  static const CacheStamp colors = CacheStamp('last_time_cache_colors');
  static const CacheStamp ground = CacheStamp('last_time_cache_ground');
}

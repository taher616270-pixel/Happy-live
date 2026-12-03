import 'package:general/src/core/cache/cache_space.dart';
import 'package:general/src/core/utils/cache/hive_manager.dart';
import 'package:general/src/core/utils/cache/keys_manager.dart';
import 'package:hive/hive.dart';

/// The inventory's own place in the cache: its downloaded catalogs are kept in boxes of this space.
final CacheSpace bagSpace = CacheSpace('mall', maxBytes: 2 << 20)..register(feature: 'mall');

/// The boxes and keys the inventory keeps its downloaded catalogs under.
abstract final class LookCaches {
  const LookCaches._();

  static final String framesBox = bagSpace.declareBox('frames');
  static final String wabblesBox = bagSpace.declareBox('wabbles');
  static const String wabblesKey = 'wabbles';
  static const String vipFramesKey = 'frames_vip';

  /// Opens both boxes; the screens read them synchronously afterwards.
  static Future<void> open() async {
    await HiveManager().openBox(framesBox);
    await HiveManager().openBox(wabblesBox);
  }
}

/// The last time (UTC seconds) each catalog was downloaded; the app-check sends
/// it and the server answers whether the catalog changed since.
enum LookStamp {
  wabbles('last_time_cache_Wabbles'),
  profileFrame('last_time_cache_gift_frame'),
  intro('last_time_cache_entro'),
  mallFrame('last_time_cache_mall_frame');

  const LookStamp(this.key);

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
}

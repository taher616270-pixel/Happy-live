import 'dart:io';

import 'package:general/src/core/base/cache_clearers.dart';
import 'package:general/src/core/cache/asset_cache_base.dart';
import 'package:general/src/core/index.dart';

/// A feature's own place in the cache: its files in `cache/<slug>/`, its saved
/// data in Hive boxes named `cs_<slug>__<name>`, a size limit and an age limit.
///
/// One line in the feature's module registers it:
/// `final space = CacheSpace('assets', maxBytes: 40 << 20, maxAge: Duration(days: 30))..register();`
/// From then on the clear button, the size figure and the start-up eviction reach
/// it without the base knowing the feature's name, and when the feature is gone
/// from the build the base deletes its folder and boxes at the next start
/// ([sweepOrphans]).
///
/// What many features show (a picture on a URL) does not belong here: that stays
/// in the shared caches, so it is downloaded once.
class CacheSpace extends AssetCacheBase {
  CacheSpace(
    this.slug, {
    required int maxBytes,
    this.maxAgeLimit = const Duration(days: 365),
  })  : assert(RegExp(r'^[a-z][a-z0-9_]*$').hasMatch(slug)),
        _maxBytes = maxBytes {
    initAsync();
  }

  final String slug;
  final Duration maxAgeLimit;
  final int _maxBytes;

  static final Set<String> _slugs = <String>{};

  /// The box-name prefix of every space; a box carries its owner's slug.
  static const String _boxPrefix = 'cs_';

  @override
  String get boxName => '$_boxPrefix${slug}__keys';

  @override
  int get maxCacheBytes => _maxBytes;

  @override
  Duration get maxAge => maxAgeLimit;

  @override
  String get logTag => '[CacheSpace:$slug]';

  @override
  String get folder => slug;

  /// Registers the space in the cache slot (size, evict, clear).
  CacheSpace register({String? feature}) {
    _slugs.add(slug);
    cacheClearers.register(CacheClearer(
      id: 'space.$slug',
      feature: feature,
      space: slug,
      evictExpired: evictExpiredCache,
      clearAll: clearAll,
      sizeBytes: sizeBytes,
    ));
    return this;
  }

  final Set<String> _boxes = <String>{};

  /// The full name of the box [name] of this space, for a feature that lists its boxes for the app to open at
  /// start-up (HiveBoxOwner). The box is cleared with the space.
  String declareBox(String name) {
    final full = '$_boxPrefix${slug}__$name';
    _boxes.add(full);
    return full;
  }

  /// Opens a box of this space for saved data (JSON, stamps, preferences).
  Future<Box<T>> openBox<T>(String name) {
    final full = '$_boxPrefix${slug}__$name';
    _boxes.add(full);
    return Hive.isBoxOpen(full) ? Future.value(Hive.box<T>(full)) : Hive.openBox<T>(full);
  }

  /// Bytes of the files this space holds on disk.
  Future<int> sizeBytes() async {
    final dir = Directory(getCachePath());
    if (!await dir.exists()) return 0;
    var total = 0;
    await for (final e in dir.list(recursive: true, followLinks: false)) {
      if (e is File && !e.path.endsWith('.tmp')) total += await e.length();
    }
    return total;
  }

  /// Deletes the files and empties the boxes opened through [openBox].
  Future<void> clearAll() async {
    await clearAllCache();
    final dir = Directory(getCachePath());
    if (await dir.exists()) await dir.delete(recursive: true);
    for (final name in _boxes) {
      if (Hive.isBoxOpen(name)) await Hive.box(name).clear();
    }
  }

  /// At start-up: a folder under `cache/` that no registered space owns (and is
  /// not `shared`) belongs to a feature this build no longer has, so it goes. The
  /// same for its saved-data boxes on disk.
  static Future<void> sweepOrphans() async {
    try {
      final root = Directory(AssetCacheBase.cacheRoot);
      if (await root.exists()) {
        await for (final e in root.list(followLinks: false)) {
          final name = e.uri.pathSegments.where((s) => s.isNotEmpty).last;
          if (name == 'shared' || _slugs.contains(name)) continue;
          await e.delete(recursive: true);
        }
      }
      final docs = Directory(EndPoints.localPath);
      if (!await docs.exists()) return;
      final box = RegExp('^$_boxPrefix([a-z][a-z0-9_]*?)__.*\.(hive|lock)\$');
      await for (final e in docs.list(followLinks: false)) {
        if (e is! File) continue;
        final m = box.firstMatch(e.uri.pathSegments.last);
        if (m == null || _slugs.contains(m.group(1))) continue;
        await e.delete();
      }
    } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'CacheSpace.sweepOrphans'); }
  }
}

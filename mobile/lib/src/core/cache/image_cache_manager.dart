import 'package:general/src/core/cache/asset_cache_base.dart';
import 'package:general/src/core/cache/cache_retention.dart';
import 'package:general/src/core/index.dart';

/// Disk cache for bitmap assets — avatars, covers, images.
///
/// The only asset cache holding BOTH volatile and permanent content, so it is
/// the only one that overrides [AssetCacheBase]'s eviction policy. It also
/// negative-caches definitive 404s, because a missing avatar is normal here
/// and would otherwise be re-requested on every rebuild.
class AssetCacheManager extends AssetCacheBase {
  static final AssetCacheManager _instance = AssetCacheManager._internal();
  factory AssetCacheManager() => _instance;
  AssetCacheManager._internal() {
    initAsync();
  }

  @override
  String get boxName => 'asset_cache_box';

  @override
  int get maxCacheBytes => CacheRetention.imageBytes;

  @override
  String get logTag => '[AssetCacheManager]';

  /// Cache policy:
  /// - VOLATILE (user-changeable media: avatars, covers, custom
  ///   images): cache-first for [maxAge], then auto-deleted to free space for
  ///   new content.
  /// - PERMANENT (admin-managed assets: catalog art —
  ///   the prefixes in [permanentPrefixes], which a feature adds to for its own
  ///   storage folder): never age-evicted.
  ///   Admin edits upload a NEW filename, so the new asset is a new cache key
  ///   and the stale one falls out via the size-cap LRU.
  @override
  Duration get maxAge => CacheRetention.pictureAge;

  static final Set<String> permanentPrefixes = {
    'files/',
    'images/',
  };

  static bool _isPermanent(String key) => permanentPrefixes.any(key.startsWith);

  static final Map<String, CacheBudget> _budgets = {};

  /// Gives a folder of the storage host a ceiling and an age of its own, for a feature whose files are big or short-lived (a status video:
  /// tens of megabytes, gone from the server after a day) and would otherwise share the cache's one ceiling and its [maxAge] with every
  /// picture. The folder never holds more than [maxBytes] (its coldest files go first) and a file stays at most [maxAge] after it was last
  /// used; the pictures keep the rest of the room. Asking again for the same [prefix] replaces the limits.
  ///
  /// `AssetCacheManager.limitPrefix('chat_stories/', maxBytes: 60 << 20, maxAge: Duration(hours: ttlHours));`
  static void limitPrefix(String prefix, {required int maxBytes, Duration? maxAge}) {
    assert(prefix.endsWith('/') && prefix.length > 1, 'a folder of the storage host, ending in /: $prefix');
    assert(maxBytes > 0 && (maxAge == null || maxAge > Duration.zero));
    _budgets[prefix] = CacheBudget(prefix, maxBytes: maxBytes, maxAge: maxAge);
  }

  @override
  CacheBudget? budgetOf(String key) {
    CacheBudget? found;
    for (final budget in _budgets.values) {
      if (key.startsWith(budget.prefix) && (found == null || budget.prefix.length > found.prefix.length)) found = budget;
    }
    return found;
  }

  /// A big file (a clip, a video) is reined in at once, not at the next start.
  @override
  int? get evictAfterSaveBytes => 1 << 20;

  @override
  bool isAgeEvictable(String key) => !_isPermanent(key);

  /// Size-cap eviction gives up volatile entries first and only reaches
  /// permanent admin assets as a last resort.
  @override
  int compareEvictionOrder(CachedFileMeta a, CachedFileMeta b) {
    final aPerm = _isPermanent(a.key), bPerm = _isPermanent(b.key);
    if (aPerm != bPerm) return aPerm ? 1 : -1;
    return a.modified.compareTo(b.modified);
  }

  /// Permanent-miss negative cache. A url whose download returned a definitive
  /// "not there" (HTTP 404/403/410) is recorded here so we stop re-fetching it
  /// on every rebuild / re-entry — the widget shows its fallback (initials
  /// / placeholder) INSTANTLY instead of hammering the network N times for a
  /// file that does not exist. In-memory + TTL: cleared on restart and after
  /// [_missingTtl], so a file uploaded later is eventually retried.
  ///
  /// DELIBERATELY image-only — do not lift this into [AssetCacheBase]. A
  /// missing avatar or cover is routine here because users delete and replace
  /// their own media. The other five caches serve admin-managed assets, where a
  /// 404 means something is wrong on the server and silently remembering it for
  /// ten minutes would hide the problem and keep the image blank after a fix.
  final Map<String, DateTime> _missingAssets = {};
  static const Duration _missingTtl = Duration(minutes: 10);

  bool _isMissing(String cleanKey) {
    final at = _missingAssets[cleanKey];
    if (at == null) return false;
    if (DateTime.now().difference(at) > _missingTtl) {
      _missingAssets.remove(cleanKey);
      return false;
    }
    return true;
  }

  @override
  void onDownloadFailed(Object error, String cleanKey) {
    // Definitive "not there" (404/403/410) => negative-cache it so we never
    // re-download a file that does not exist; transient errors (timeout /
    // network) are NOT cached so a retry on a better connection still works.
    if (error is DioException) {
      final code = error.response?.statusCode;
      if (code == 404 || code == 403 || code == 410) {
        _missingAssets[cleanKey] = DateTime.now();
      }
    }
  }

  /// A key that already 404/403'd this session is not on the server: answer the
  /// miss with null and no request, so the caller shows its fallback instantly
  /// instead of re-downloading on every rebuild / re-entry.
  @override
  bool shouldFetchOnMiss(String cleanKey) => !_isMissing(cleanKey);
}

import 'dart:async';
import 'dart:io';

import 'package:general/src/core/index.dart';
import 'package:path/path.dart' as path;
import 'package:general/src/core/utils/asset_origin.dart';

/// One cached file as seen by the eviction pass.
class CachedFileMeta {
  final String key;
  final int size;
  final DateTime modified;
  const CachedFileMeta(this.key, this.size, this.modified);
}

/// A ceiling and an age for one folder of the storage host, inside a cache that also holds other things (see
/// [AssetCacheBase.budgetOf]): a clip of a few dozen megabytes must not push out every picture, and what a feature knows to be short-lived
/// should not stay as long as a picture does.
class CacheBudget {
  const CacheBudget(this.prefix, {required this.maxBytes, this.maxAge});

  /// The folder: the start of the key (`chat_stories/`).
  final String prefix;

  /// What the files under [prefix] may add up to.
  final int maxBytes;

  /// How long a file under [prefix] stays after it was last used or saved; null leaves that to the cache's own age.
  final Duration? maxAge;
}

/// Shared engine behind every on-disk asset cache (image, svg, animation,
/// video).
///
/// The layout is identical for all of them: a Hive box tracks the cache KEYS,
/// and the bytes sit as real files under [getCachePath] at each key's
/// relative path. That buys every asset type the same four guarantees:
///
///  * **Atomic writes** — bytes stream into a unique `*.tmp` sibling and are
///    renamed into place, so a failed or killed download never leaves a
///    truncated file sitting at the cache key.
///  * **One download per key** — concurrent callers join the in-flight future
///    instead of each opening their own connection.
///  * **Access-ordered LRU** — a cache hit touches the file's mtime, so the
///    size-cap pass evicts what is genuinely coldest.
///  * **Two-phase eviction** — age first, then the size cap.
///
/// A subclass supplies [boxName], [maxCacheBytes] and [logTag], and overrides
/// only what its asset type actually needs.
abstract class AssetCacheBase {
  // ─── per-type configuration ─────────────────────────────────────────────

  /// Hive box tracking this cache's keys. One box per asset type.
  @protected
  String get boxName;

  /// Ceiling enforced by the size-cap phase of [evictExpiredCache].
  @protected
  int get maxCacheBytes;

  /// Prefix on this cache's debug log lines.
  @protected
  String get logTag;

  /// PERMANENT cache: admin-managed assets are never age-evicted — an admin edit uploads a
  /// NEW filename (new key) and the size-cap LRU reclaims the space. The year
  /// is only a janitor for keys nothing references any more.
  ///
  /// `AssetCacheManager` narrows this for user-changeable media; see
  /// image_cache_manager.dart.
  @protected
  Duration get maxAge => const Duration(days: 365);

  /// Limits set from outside for a cache by its [boxName] (see [configure]); they win over the cache's own [maxCacheBytes] and [maxAge].
  static final Map<String, ({int? maxBytes, Duration? maxAge})> _configured = {};

  /// Sets the size ceiling and/or the age of the cache whose box is [boxName], from the owner of the number (`CacheRetention`), so a
  /// cache that lives in a feature takes the numbers without the base editing it. Asking again for the same box replaces the limits;
  /// the next eviction pass uses them.
  static void configure(String boxName, {int? maxBytes, Duration? maxAge}) {
    assert(maxBytes == null || maxBytes > 0);
    assert(maxAge == null || maxAge > Duration.zero);
    _configured[boxName] = (maxBytes: maxBytes, maxAge: maxAge);
  }

  @visibleForTesting
  static void resetConfigured() => _configured.clear();

  int get _bytesCap => _configured[boxName]?.maxBytes ?? maxCacheBytes;
  Duration get _ageCap => _configured[boxName]?.maxAge ?? maxAge;

  /// The ceiling and the age this cache is held to now.
  @visibleForTesting
  ({int bytes, Duration age}) get effectiveLimits => (bytes: _bytesCap, age: _ageCap);

  // ─── shared state ───────────────────────────────────────────────────────

  /// Age at which an UNREGISTERED tmp file is treated as orphaned. Anything
  /// still being written is in [_inFlightTemps] and is never judged by age, so
  /// this only ever reaches leftovers from a killed process or a lost rename.
  static const Duration _tmpMaxAge = Duration(minutes: 5);

  /// Temp paths this process is actively writing, across ALL six caches. The
  /// sweep walks one shared directory, so without this a slow download in one
  /// cache was deleted mid-flight by another cache's eviction pass — the
  /// rename then failed and the asset silently refused to load. Registered
  /// writes are skipped no matter how long they take.
  static final Set<String> _inFlightTemps = <String>{};

  /// The sweep in progress, and when the last one finished. All six caches
  /// share one directory tree, so they share one walk instead of each running
  /// its own (main.dart fires all six evictions on the same frame).
  static Future<void>? _activeSweep;
  static DateTime? _lastSweepAt;

  /// Monotonic counter guaranteeing unique temp paths even when two downloads
  /// of the same url start within the same microsecond.
  static int _tmpSeq = 0;


  @protected
  Box<String>? cacheBox;

  Completer<void>? _initCompleter;
  bool _isInitialized = false;

  /// In-flight network fetches keyed by the canonical cleanKey — the SAME key
  /// the disk-hit path uses — so N widgets that request one asset at once
  /// share ONE download.
  final Map<String, Future<File?>> _inFlightDownloads = {};

  // ─── initialization ─────────────────────────────────────────────────────

  /// Fire-and-forget initializer for the singleton constructor.
  @protected
  void initAsync() {
    initHive().catchError((e) {
      Methods.printLog('$logTag init error: $e');
    });
  }

  @protected
  Future<void> ensureInitialized() async {
    if (_isInitialized && cacheBox != null) return;
    await initHive();
  }

  Future<void> initHive() async {
    if (_initCompleter != null) {
      await _initCompleter!.future;
      return;
    }
    if (_isInitialized && cacheBox != null) return;

    _initCompleter = Completer<void>();
    try {
      cacheBox = Hive.isBoxOpen(boxName)
          ? Hive.box<String>(boxName)
          : await Hive.openBox<String>(boxName);
      _isInitialized = true;
    } catch (e) {
      Methods.printLog('$logTag Hive init error: $e');
      rethrow;
    } finally {
      _initCompleter!.complete();
      _initCompleter = null;
    }
  }

  // ─── paths and keys ─────────────────────────────────────────────────────

  /// The cache key for [url]: its path relative to the storage host, so one
  /// asset keeps one key across base-url changes.
  String extractRelativePath(String url) {
    final prefix = EndPoints.storageURL;
    final index = url.indexOf(prefix);
    return index == -1 ? url : url.substring(index + prefix.length);
  }

  /// The folder every cache lives under, inside the permanent Documents dir
  /// (the OS purges the temp dir under storage pressure, which silently
  /// re-downloaded whole asset libraries).
  static String get cacheRoot => '${EndPoints.localPath}/cache';

  /// What this cache holds, in a word: the folder name under `cache/shared/`.
  @protected
  String get kind => boxName.replaceFirst(RegExp(r'(_cache)?_box$'), '');

  /// This cache's folder under [cacheRoot]. The shared caches (a picture is
  /// shown by many features) sit in `shared/<kind>`; a feature's own cache is
  /// `<slug>` (see CacheSpace).
  @protected
  String get folder => 'shared/$kind';

  String getCachePath() => '$cacheRoot/$folder';

  /// Where a file of [cleanKey] sat before the caches had folders: straight
  /// under the Documents dir. Only the one-time clean-up of the old layout reads it.
  String legacyPathFor(String cleanKey) => '${EndPoints.localPath}/$cleanKey';

  /// Canonical on-disk location of [cleanKey].
  @protected
  File fileFor(String cleanKey) => File('${getCachePath()}/$cleanKey');

  /// Resolves a caller-supplied [url] (relative or absolute) to the absolute
  /// url to fetch. Returning null means "this manager does not cache that" and
  /// short-circuits to a null result with no disk or network access.
  ///
  /// A null/empty source resolves to '' via getImage(); never hand an empty url
  /// to Dio.download, which throws on an empty/relative path. Treat it as a
  /// miss with no asset so callers fall back to their placeholder. This guard
  /// was image-only before — every other cache type handed
  /// the empty string straight to Dio.
  @protected
  String? resolveUrl(String url) {
    final resolved = url.contains('https') ? url : EndPoints.getImage(url);
    if (resolved.isEmpty) return null;
    if (onlyOurOrigin && !AssetOrigin.isTrusted(resolved)) {
      Methods.printLog('$logTag refused a file from a foreign host: $resolved');
      return null;
    }
    return resolved;
  }

  /// The url this manager would fetch for [url], or null when it refuses.
  @visibleForTesting
  String? resolvedUrl(String url) => resolveUrl(url);

  /// True for the managers that fetch product animations: they only ever
  /// download from our own storage / API host ([AssetOrigin]).
  @protected
  bool get onlyOurOrigin => false;

  /// Records [cleanKey] as present in the cache. [file] is the finished file,
  /// for subclasses that need to keep a path rather than the key itself.
  @protected
  Future<void> saveCachedAsset(String cleanKey, File file) async {
    await cacheBox?.put(cleanKey, cleanKey);
  }

  /// Puts a file that is already on the device into the cache under [url], and
  /// records it in the index, so media the user just sent (a picture, a clip, a
  /// voice note) is shown from disk instead of downloaded again once the server
  /// answers with its url. The file is copied; [file] is left where it is.
  /// Returns the cached file, or null when [url] is not on our own hosts or its
  /// key would leave the cache folder, [file] is missing or empty, or the copy fails.
  Future<File?> keepLocalFile(String url, File file) async {
    final resolved = resolveUrl(url);
    // Whatever this cache fetches, a file is only kept under a url of our own hosts.
    if (resolved == null || !AssetOrigin.isTrusted(resolved)) return null;
    final key = extractRelativePath(resolved);
    final dest = fileFor(key);
    // The key becomes a path: it must stay inside this cache's folder (no `..`, no absolute path).
    final root = path.normalize(path.absolute(getCachePath()));
    if (!path.isWithin(root, path.normalize(path.absolute(dest.path)))) return null;
    final temp = File(
        '${dest.path}.${DateTime.now().microsecondsSinceEpoch}_${_tmpSeq++}.tmp');
    _inFlightTemps.add(temp.path);
    try {
      if (!await file.exists() || await file.length() == 0) return null;
      await ensureInitialized();
      await dest.parent.create(recursive: true);
      await file.copy(temp.path);
      await temp.rename(dest.path);
      await saveCachedAsset(key, dest);
      await _afterSave(dest);
      return dest;
    } catch (e) {
      Methods.printLog('$logTag could not keep $url: $e');
      if (await temp.exists()) {
        await temp.delete().catchError((_) => temp);
      }
      return null;
    } finally {
      _inFlightTemps.remove(temp.path);
    }
  }

  // ─── reads ──────────────────────────────────────────────────────────────

  /// A cache HIT: the file exists and is non-empty. Touches its mtime so the
  /// size-cap LRU treats it as recently used. A zero-byte leftover is deleted
  /// along with its key so the next call re-downloads.
  @protected
  Future<File?> takeDiskHit(String cleanKey) async {
    final file = fileFor(cleanKey);
    if (!await file.exists()) return null;
    final stat = await file.stat();
    if (stat.size > 0) {
      await file.setLastModified(DateTime.now());
      return file;
    }
    await file.delete();
    await cacheBox?.delete(cleanKey);
    return null;
  }

  /// Synchronous cache HIT for [url], for a widget that must paint an image
  /// already on disk in its FIRST frame instead of flashing a loader. Same
  /// rules as [takeDiskHit] — non-empty file only, and the hit touches the
  /// mtime so the size-cap LRU keeps what is actually on screen. Never
  /// downloads; a miss is null and the caller goes to [getCachedAsset].
  File? cachedFileSync(String url) {
    final resolved = resolveUrl(url);
    if (resolved == null) return null;
    final file = fileFor(extractRelativePath(resolved));
    try {
      if (!file.existsSync() || file.lengthSync() == 0) return null;
    } catch (_) {
      return null;
    }
    try {
      file.setLastModifiedSync(DateTime.now());
    } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'AssetCacheBase.cachedFileSync'); }
    return file;
  }

  /// Returns the cached file for [url], downloading it on a miss.
  Future<File?> getCachedAsset(String url) async {
    await ensureInitialized();
    final resolved = resolveUrl(url);
    if (resolved == null) return null;
    final cleanKey = extractRelativePath(resolved);

    final hit = await takeDiskHit(cleanKey);
    if (hit != null) return hit;

    if (!shouldFetchOnMiss(cleanKey)) return null;

    return fetchAndVerify(resolved, cleanKey);
  }

  /// Veto hook for a subclass that already knows the network has nothing for
  /// [cleanKey]. Returning false answers the miss with null and no request.
  @protected
  bool shouldFetchOnMiss(String cleanKey) => true;

  /// Cheap existence probe — never downloads.
  Future<File?> isExistFile(String url) async {
    final resolved = resolveUrl(url);
    if (resolved == null) return null;
    final file = fileFor(extractRelativePath(resolved));
    return await file.exists() ? file : null;
  }

  Future<int> getCacheSize() async {
    await ensureInitialized();
    final keys = cacheBox?.keys.cast<String>() ?? const <String>[];
    int total = 0;
    for (final key in keys) {
      final file = fileFor(key);
      if (await file.exists()) total += await file.length();
    }
    return total;
  }

  // ─── downloads ──────────────────────────────────────────────────────────

  /// Joins (or starts) the single in-flight download for [cleanKey]. The entry
  /// is removed once the shared future settles — success AND failure — so a
  /// later wave fetches fresh; the [identical] guard never evicts a newer
  /// future.
  @protected
  Future<File?> fetchDeduped(
    String url,
    String cleanKey, {
    Function(int, int)? onReceiveProgress,
  }) {
    final inFlight = _inFlightDownloads[cleanKey];
    if (inFlight != null) return inFlight;

    // Joiners share the leader's download; the leader's progress callback wins.
    final future = fetchToDisk(url,
        cleanKey: cleanKey, onReceiveProgress: onReceiveProgress);
    _inFlightDownloads[cleanKey] = future;
    future.whenComplete(() {
      if (identical(_inFlightDownloads[cleanKey], future)) {
        _inFlightDownloads.remove(cleanKey);
      }
    });
    return future;
  }

  /// Fetches [url], then RE-READS the disk before answering. A joiner must not
  /// trust a possibly-stale leader result: this returns the finished file by
  /// its canonical path — the same path the widget will hand to FileImage. If
  /// the shared download failed, the null propagates so EACH caller runs its
  /// OWN retry/backoff; one shared failure must never blank all N joiners at
  /// once. Was image-only before, though the other cache types share
  /// downloads the same way and needed it just as much.
  @protected
  Future<File?> fetchAndVerify(
    String url,
    String cleanKey, {
    Function(int, int)? onReceiveProgress,
  }) async {
    final downloaded = await fetchDeduped(url, cleanKey,
        onReceiveProgress: onReceiveProgress);
    final file = fileFor(cleanKey);
    if (await file.exists() && await file.length() > 0) return file;
    return downloaded;
  }

  Future<File?> downloadWithProgress(
    String url, {
    Function(int, int)? onReceiveProgress,
    String? cleanKey,
  }) =>
      fetchToDisk(url,
          onReceiveProgress: onReceiveProgress, cleanKey: cleanKey);

  /// Streams [url] to disk atomically. The temp file is a sibling of the final
  /// file so the rename stays intra-filesystem, and its name is unique so two
  /// concurrent downloads of one url never interleave bytes into a shared temp
  /// — each temp is complete before its rename, so last-writer-wins still
  /// lands a WHOLE file at the cache key.
  ///
  /// dio.download throws on a non-2xx response, which the catch handles, so no
  /// status guard is needed.
  @protected
  Future<File?> fetchToDisk(
    String url, {
    Function(int, int)? onReceiveProgress,
    String? cleanKey,
  }) async {
    final key = cleanKey ?? extractRelativePath(url);
    final file = fileFor(key);
    final tempFile = File(
        '${file.path}.${DateTime.now().microsecondsSinceEpoch}_${_tmpSeq++}.tmp');

    // Held for the whole write so no cache's orphan sweep can delete it
    // mid-download, however slow the connection.
    _inFlightTemps.add(tempFile.path);
    try {
      await file.parent.create(recursive: true);
      await DioFactory.downloadToFile(url, tempFile.path, onReceiveProgress: onReceiveProgress);
      await tempFile.rename(file.path);
      await saveCachedAsset(key, file);
      await _afterSave(file);
      return file;
    } catch (e) {
      onDownloadFailed(e, key);
      Methods.printLog('$logTag download failed for $url: $e');
      if (await tempFile.exists()) {
        await tempFile.delete().catchError((_) => tempFile);
      }
      return null;
    } finally {
      _inFlightTemps.remove(tempFile.path);
    }
  }

  /// Hook for subclasses that react to a failed download (e.g. negative
  /// caching a definitive 404).
  @protected
  void onDownloadFailed(Object error, String cleanKey) {}

  // ─── eviction ───────────────────────────────────────────────────────────

  /// Whether [key] may be deleted purely for being old. Permanent
  /// (admin-managed) assets say no and are reclaimed only by the size cap.
  @protected
  bool isAgeEvictable(String key) => true;

  /// The budget the folder of [key] was given, or null when it only answers to the cache as a whole. It must be the same budget for every
  /// key of a folder.
  @protected
  CacheBudget? budgetOf(String key) => null;

  /// A file used or saved within this long is in use (a video that is playing, a picture on screen, a download that just landed): no
  /// eviction pass deletes it, whatever its age or the size limits say. A pass that had to leave a file alone for that reason, with a
  /// limit still not met, asks for one more just after this long has passed ([_evictWhenQuiet]), so the limits do not wait for the next
  /// big save or the next start.
  @protected
  Duration get inUseWindow => const Duration(minutes: 2);

  /// A save of at least this many bytes runs an eviction pass right after it, so a run of big files (clips, videos) cannot pile up on
  /// disk until the next start. Null (the default) leaves eviction to the start-up pass.
  @protected
  int? get evictAfterSaveBytes => null;

  Future<void>? _evicting;
  bool _evictAgain = false;

  /// Runs a pass now. Passes never overlap: a save that lands while one runs asks for one more when it ends, however many ask.
  Future<void> _evictSoon() {
    final running = _evicting;
    if (running != null) {
      _evictAgain = true;
      return running;
    }
    final pass = () async {
      try {
        do {
          _evictAgain = false;
          await evictExpiredCache();
        } while (_evictAgain);
      } catch (e) {
        Methods.printLog('$logTag eviction after a save failed: $e');
      }
    }();
    _evicting = pass;
    pass.whenComplete(() => _evicting = null);
    return pass;
  }

  /// Completes when no eviction pass started by a save is running.
  @visibleForTesting
  Future<void> get evictionIdle => _evicting ?? Future<void>.value();

  Timer? _quietPass;

  /// How long after the window the follow-up pass runs, so a timer that wakes a little early still finds the files out of use.
  static const Duration _quietMargin = Duration(seconds: 1);

  /// One more pass when the files the last one left alone have gone out of use. Without it a burst of big saves (each pass leaves what
  /// was saved in the last [inUseWindow]) ends with the cache over its ceiling, and nothing runs the pass that would bring it back until
  /// the next big save or the next start - which may be hours away. Asked at most once at a time, and only by a pass that was held back.
  void _evictWhenQuiet() {
    if (_quietPass != null) return;
    _quietPass = Timer(inUseWindow + _quietMargin, () {
      _quietPass = null;
      unawaited(_evictSoon());
    });
  }

  Future<void> _afterSave(File saved) async {
    final limit = evictAfterSaveBytes;
    if (limit == null) return;
    try {
      if (await saved.length() < limit) return;
    } catch (_) {
      return;
    }
    unawaited(_evictSoon());
  }

  /// Order in which the size-cap phase gives entries up: coldest first.
  @protected
  int compareEvictionOrder(CachedFileMeta a, CachedFileMeta b) =>
      a.modified.compareTo(b.modified);

  /// Best-effort reclaim of tmp files left behind by a killed process or a
  /// lost rename. Never touches a write that is still running.
  ///
  /// All six caches write into ONE directory tree, so all six used to walk it
  /// in full — six times per cold start — and each judged every tmp file by age
  /// alone. A download slower than [_tmpMaxAge] (a large file on a weak
  /// connection) was therefore deleted out from under itself by a SIBLING
  /// cache's eviction pass; the rename then failed and the asset refused to load
  /// for no visible reason. In-flight writes are now registered in [_inFlightTemps] and
  /// skipped outright, and the six callers share a single walk.
  @protected
  Future<void> sweepOrphanTemps() {
    final active = _activeSweep;
    if (active != null) return active;

    final last = _lastSweepAt;
    if (last != null && DateTime.now().difference(last) < _tmpMaxAge) {
      return Future<void>.value();
    }

    final sweep = _runSweep();
    _activeSweep = sweep;
    sweep.whenComplete(() {
      _lastSweepAt = DateTime.now();
      if (identical(_activeSweep, sweep)) _activeSweep = null;
    });
    return sweep;
  }

  static Future<void> _runSweep() async {
    try {
      final dir = Directory(cacheRoot);
      if (!await dir.exists()) return;
      final now = DateTime.now();
      await for (final entity in dir.list(recursive: true, followLinks: false)) {
        if (entity is! File || !entity.path.endsWith('.tmp')) continue;
        if (_inFlightTemps.contains(entity.path)) continue;
        try {
          final stat = await entity.stat();
          if (now.difference(stat.modified) > _tmpMaxAge) {
            await entity.delete();
          }
        } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'AssetCacheBase._runSweep.tmpFile'); }
      }
    } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'AssetCacheBase._runSweep'); }
  }

  /// Phase 1 drops entries whose file is gone and age-evicts what is stale
  /// (a folder with a [CacheBudget] age goes by it); phase 2 gives each folder
  /// with a budget up its coldest files until it fits; phase 3 gives up the
  /// coldest survivors until the cache fits its cap. A file in use
  /// ([inUseWindow]) is never given up; when that is all that keeps a limit
  /// unmet, one more pass is asked for once the window has ended
  /// ([_evictWhenQuiet]). Best-effort throughout — eviction never crashes the app.
  Future<void> evictExpiredCache() async {
    var heldBackByUse = false;
    try {
      await ensureInitialized();
      await sweepOrphanTemps();
      final keys = cacheBox?.keys.cast<String>().toList() ?? [];
      if (keys.isEmpty) return;

      final now = DateTime.now();
      bool inUse(CachedFileMeta m) => now.difference(m.modified) < inUseWindow;
      Future<void> drop(CachedFileMeta m) async {
        final file = fileFor(m.key);
        if (await file.exists()) await file.delete();
        await cacheBox?.delete(m.key);
      }

      final kept = <CachedFileMeta>[];

      for (final key in keys) {
        final file = fileFor(key);
        if (!await file.exists()) {
          await cacheBox?.delete(key);
          continue;
        }
        final stat = await file.stat();
        final meta = CachedFileMeta(key, stat.size, stat.modified);
        final limit = budgetOf(key)?.maxAge ?? (isAgeEvictable(key) ? _ageCap : null);
        final expired = limit != null && now.difference(stat.modified) > limit;
        if (expired && !inUse(meta)) {
          await drop(meta);
        } else {
          if (expired) heldBackByUse = true;
          kept.add(meta);
        }
      }

      final budgets = <String, CacheBudget>{};
      final folders = <String, List<CachedFileMeta>>{};
      for (final meta in kept) {
        final budget = budgetOf(meta.key);
        if (budget == null) continue;
        budgets[budget.prefix] = budget;
        (folders[budget.prefix] ??= []).add(meta);
      }
      final gone = <CachedFileMeta>{};
      for (final folder in folders.entries) {
        final cap = budgets[folder.key]!.maxBytes;
        var total = folder.value.fold<int>(0, (sum, f) => sum + f.size);
        folder.value.sort(compareEvictionOrder);
        for (final meta in folder.value) {
          if (total <= cap) break;
          if (inUse(meta)) continue;
          await drop(meta);
          gone.add(meta);
          total -= meta.size;
        }
        if (total > cap) heldBackByUse = true;
      }
      kept.removeWhere(gone.contains);

      int totalSize = kept.fold(0, (sum, f) => sum + f.size);
      if (totalSize <= _bytesCap) return;

      kept.sort(compareEvictionOrder);
      for (final meta in kept) {
        if (totalSize <= _bytesCap) break;
        if (inUse(meta)) continue;
        await drop(meta);
        totalSize -= meta.size;
      }
      if (totalSize > _bytesCap) heldBackByUse = true;
    } catch (e) {
      Methods.printLog('$logTag eviction error: $e');
    } finally {
      if (heldBackByUse) _evictWhenQuiet();
    }
  }

  /// One-time clean-up of the layout before the caches had folders: removes the
  /// files this cache's keys point at under the Documents dir, and the keys. The
  /// next read downloads again into [getCachePath].
  Future<void> clearLegacyLayout() async {
    try {
      await ensureInitialized();
      final box = cacheBox;
      if (box == null) return;
      for (final key in box.keys.cast<String>().toList()) {
        try {
          final old = File(legacyPathFor(key));
          if (await old.exists()) await old.delete();
          final stored = box.get(key);
          if (stored != null && stored.startsWith('/') && stored.startsWith(EndPoints.localPath) &&
              !stored.startsWith(cacheRoot)) {
            final processed = File(stored);
            if (await processed.exists()) await processed.delete();
          }
        } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'AssetCacheBase.clearLegacyLayout'); }
      }
      await box.clear();
    } catch (e) {
      Methods.printLog('$logTag legacy clean-up error: $e');
    }
  }

  /// Deletes one entry — file and Hive key. Used to drop a corrupt file.
  Future<void> evict(String url) async {
    try {
      final resolved = resolveUrl(url);
      if (resolved == null) return;
      final cleanKey = extractRelativePath(resolved);
      final file = fileFor(cleanKey);
      if (await file.exists()) await file.delete();
      await cacheBox?.delete(cleanKey);
    } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'AssetCacheBase.evict'); }
  }

  Future<void> clearAllCache() async {
    try {
      await ensureInitialized();
      final keys = cacheBox?.keys.cast<String>().toList() ?? [];
      for (final key in keys) {
        final file = fileFor(key);
        if (await file.exists()) await file.delete();
      }
      await cacheBox?.clear();
    } catch (e) {
      Methods.printLog('$logTag clearAllCache error: $e');
    }
  }
}

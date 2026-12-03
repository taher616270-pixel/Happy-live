import 'package:general/src/core/base/slot_registry.dart';
import 'package:general/src/core/network/swallowed.dart';

/// A cache some feature or component keeps on disk or in memory, so the app's
/// start-up cleanup, the "clear cache" button and the memory-pressure handler
/// can reach it without importing the component that owns it.
class CacheClearer implements SlotEntry {
  const CacheClearer({
    required this.id,
    this.evictExpired,
    this.clearAll,
    this.clearLegacy,
    this.trimMemory,
    this.sizeBytes,
    this.space,
    this.feature,
    this.order = 0,
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;

  /// Drop what is past its age or over its size limit.
  final Future<void> Function()? evictExpired;

  /// Wipe the cache on disk.
  final Future<void> Function()? clearAll;

  /// One-time removal of files left by an older on-disk layout.
  final Future<void> Function()? clearLegacy;

  /// Free what is held in memory.
  final void Function()? trimMemory;

  /// Bytes this cache holds on disk right now.
  final Future<int> Function()? sizeBytes;

  /// The cache space (a feature's slug) this clearer belongs to; null for the
  /// shared caches the base itself keeps.
  final String? space;
}

final SlotRegistry<CacheClearer> cacheClearers =
    SlotRegistry<CacheClearer>('cache.clearer');

abstract final class CacheClearers {
  const CacheClearers._();

  static Future<void> evictExpired() => _each((c) => c.evictExpired);

  static Future<void> clearAll() => _each((c) => c.clearAll);

  static Future<void> clearLegacy() => _each((c) => c.clearLegacy);

  /// Bytes held on disk by every registered cache.
  static Future<int> totalSize() async {
    var total = 0;
    await Future.wait([
      for (final c in cacheClearers.visible())
        () async {
          try {
            total += await c.sizeBytes?.call() ?? 0;
          } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'CacheClearers.totalSize'); }
        }(),
    ]);
    return total;
  }

  /// Runs one action of every clearer side by side; a clearer that throws
  /// never stops the others.
  static Future<void> _each(
      Future<void> Function()? Function(CacheClearer) pick) {
    return Future.wait([
      for (final c in cacheClearers.visible())
        () async {
          try {
            await pick(c)?.call();
          } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'CacheClearers._each'); }
        }(),
    ]);
  }

  static void trimMemory() {
    for (final c in cacheClearers.visible()) {
      c.trimMemory?.call();
    }
  }
}

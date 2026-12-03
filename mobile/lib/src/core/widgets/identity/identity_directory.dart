import 'dart:async';
import 'dart:collection';

import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import 'package:general/src/core/base/sign_out_hooks.dart';
import 'package:general/src/core/base/slot_registry.dart';
import 'package:general/src/core/widgets/identity/identity_attribute_provider.dart';

/// A feature's one batched read for the rows on screen: [load] gets every user id asked within one short window and answers
/// `userId -> plain values` for the ones it knows. Called once per batch (never once per row), and a user already answered is not asked again
/// until the answer is older than [IdentityDirectory.ttl].
class IdentityDataSource implements SlotEntry {
  const IdentityDataSource({
    required this.id,
    required this.order,
    required this.load,
    this.feature,
    this.maxBatch = 50,
    this.attributeKeys = const [],
    this.fromAttributes,
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;
  final Future<Map<String, Map<String, Object?>>> Function(List<String> userIds) load;

  /// The most ids the server takes in one call (a tags answer takes 50); a larger batch is split.
  final int maxBatch;

  /// The attribute keys this source's values are written under. When an [IdentityAttributeProvider] holds all of them for a user,
  /// the values are built by [fromAttributes] and [load] is not asked about that user.
  final List<String> attributeKeys;

  /// Builds this source's plain values from the attributes (only [attributeKeys] are passed). Null = cannot tell from these
  /// (an id the catalogue does not know yet), and the user is read by [load] like any other.
  final FutureOr<Map<String, Object?>?> Function(Map<String, String> attributes)? fromAttributes;
}

final SlotRegistry<IdentityDataSource> identityDataSources = SlotRegistry<IdentityDataSource>('identity.data');

class _Slot extends ValueNotifier<Map<String, Map<String, Object?>>> {
  _Slot() : super(const {});

  DateTime? loadedAt;
  bool inFlight = false;
  bool retrying = false;

  /// Every source was answered from the provider's attributes (no read). Such an answer has no age: it is kept while the provider still holds the user.
  bool attributesOnly = false;

  /// The attributes changed while a read was in the air: it is asked again when it lands.
  bool dirty = false;

  /// The newest rebuild from attributes; an older one that lands later is dropped.
  int rebuildSeq = 0;

  /// The sources that answered when the answer was built; a source registered later makes the answer incomplete.
  String builtFor = '';

  int listeners = 0;

  /// Tells the rows the state changed though the answer did not (a failed read: whoever kept room for it gives it back).
  void changed() => notifyListeners();

  /// A row is listening to this user right now.
  bool get active => hasListeners;

  @override
  void addListener(VoidCallback listener) {
    listeners++;
    super.addListener(listener);
  }

  @override
  void removeListener(VoidCallback listener) {
    listeners--;
    super.removeListener(listener);
  }
}

/// Collects the users the visible identity rows ask for and reads them with one call per source (a long comment list asks once for what
/// it shows, again only for rows that scroll in later). Rows listen to their own user, so one answer rebuilds only that user's rows.
///
/// * An answer is kept [ttl]; a row mounted after that asks again (the old answer stays drawn until the new one lands).
/// * A read that failed is tried again after [failureBackoff], not forgotten and not hammered.
/// * At most [cap] users are kept, the least recently asked go first (never one a row is listening to).
/// * [reset] (sign-out, switching the account) drops every answer and asks again for the users the screen still shows.
class IdentityDirectory {
  IdentityDirectory._();

  static final IdentityDirectory instance = IdentityDirectory._();

  /// How long asks are gathered before the read goes out.
  static Duration window = const Duration(milliseconds: 40);

  /// How long an answer is trusted (a badge, a VIP plate or a level that changed shows up after this).
  static Duration ttl = const Duration(minutes: 5);

  /// The longest a covered answer (built from attributes, no read) is kept without being built again from them. The building makes no read.
  static Duration attributesTtl = const Duration(hours: 1);

  /// How long a failed read waits before it is tried again.
  static Duration failureBackoff = const Duration(seconds: 15);

  /// A source that does not answer in this time counts as failed (so a screen that kept room for the answer gives it back).
  /// A slow network is not a fault of the app: it is not reported, and the user is asked again later.
  static const Duration loadTimeout = Duration(seconds: 10);

  /// The read that ran out of [loadTimeout] is still in the air: the retry waits for it to end (never two reads of one user at
  /// once), but not longer than this.
  static Duration lateReadCap = const Duration(minutes: 1);

  /// Users kept; the least recently asked are dropped past this.
  static int cap = 500;

  /// The clock the age of an answer is read from (a test moves it).
  static DateTime Function() now = DateTime.now;

  // insertion order = last asked order (a re-ask moves the user to the end)
  final LinkedHashMap<String, _Slot> _slots = LinkedHashMap<String, _Slot>();
  final Set<String> _pending = {};
  Timer? _timer;
  int _generation = 0;
  bool _hooked = false;
  final Map<String, ({IdentityAttributeProvider provider, StreamSubscription<String> sub})> _watching = {};

  @visibleForTesting
  int get size => _slots.length;

  /// How many listeners a user has (the block listens once for its row, tags and strip).
  @visibleForTesting
  int listenerCount(String userId) => _slots[userId]?.listeners ?? 0;

  /// The user's values by source id (empty until read). Asking for a user that has no fresh answer schedules the batch.
  ValueListenable<Map<String, Map<String, Object?>>> watch(String userId) {
    if (!_hooked) {
      _hooked = true;
      SignOutHooks.register('identity.directory', () async => reset());
    }
    _syncProviders();
    var slot = _slots.remove(userId);
    slot ??= _Slot();
    _slots[userId] = slot;
    _evict();
    _maybeAsk(userId, slot);
    return slot;
  }

  /// True while the first read for this user is on its way (not answered yet, not failed): a screen that would jump when the answer lands can keep a place for it.
  bool waiting(String userId) {
    final slot = _slots[userId];
    return slot != null && slot.loadedAt == null && !slot.retrying;
  }

  /// Listens to every registered provider once (a provider registered later is picked up at the next ask, one removed is dropped).
  void _syncProviders() {
    final all = identityAttributeProviders.all;
    for (final p in all) {
      final known = _watching[p.id];
      if (known != null && identical(known.provider, p)) continue;
      known?.sub.cancel();
      _watching[p.id] = (provider: p, sub: p.changes.listen(_attributesChanged, onError: _providerFailed));
    }
    for (final id in _watching.keys.toList()) {
      if (all.any((p) => identical(p, _watching[id]!.provider))) continue;
      _watching.remove(id)!.sub.cancel();
    }
  }

  /// The attributes held for the user by the highest provider that has an answer (null = none has).
  Map<String, String>? _attributesOf(String userId) {
    final providers = identityAttributeProviders.visible().reversed;
    for (final p in providers) {
      try {
        final found = p.attributesOf(userId);
        if (found != null) return found;
      } catch (error, stack) {
        FlutterError.reportError(FlutterErrorDetails(
          exception: error,
          stack: stack,
          library: 'identity directory',
          context: ErrorDescription('while reading the "${p.id}" identity attributes'),
        ));
      }
    }
    return null;
  }

  void _providerFailed(Object error, StackTrace stack) {
    FlutterError.reportError(FlutterErrorDetails(
      exception: error,
      stack: stack,
      library: 'identity directory',
      context: ErrorDescription('while listening to the identity attributes changes'),
    ));
  }

  /// The attributes of a user changed. Only the sources that read attributes are built again, here, with no read of the server: the
  /// parts read from the server keep their answer. A user the provider no longer holds keeps what is drawn and is read at the next ask.
  void _attributesChanged(String userId) {
    final slot = _slots[userId];
    if (slot == null) return;
    if (slot.inFlight) {
      slot.dirty = true;
      return;
    }
    if (slot.loadedAt == null) return;
    final attributes = _attributesOf(userId);
    if (attributes == null || !slot.active) {
      if (slot.attributesOnly) {
        slot.loadedAt = null;
        slot.attributesOnly = false;
      }
      return;
    }
    _rebuild(userId, slot, attributes);
  }

  Future<void> _rebuild(String userId, _Slot slot, Map<String, String> attributes) async {
    final generation = _generation;
    final seq = ++slot.rebuildSeq;
    final next = Map<String, Map<String, Object?>>.of(slot.value);
    var changed = false;
    for (final source in identityDataSources.visible()) {
      final built = await _fromAttributes(source, attributes);
      if (built == null) continue;
      next[source.id] = built;
      changed = true;
    }
    if (generation != _generation || _slots[userId] != slot || seq != slot.rebuildSeq || !changed) return;
    slot.value = next;
  }

  String _sourceKey(List<IdentityDataSource> sources) => sources.map((s) => s.id).join('|');

  bool _fresh(_Slot slot, String userId) {
    if (slot.attributesOnly) {
      final built = slot.loadedAt;
      return built != null &&
          now().difference(built) < attributesTtl &&
          slot.builtFor == _sourceKey(identityDataSources.visible()) &&
          _attributesOf(userId) != null;
    }
    final at = slot.loadedAt;
    return at != null && now().difference(at) < ttl;
  }

  void _maybeAsk(String userId, _Slot slot) {
    if (slot.inFlight || slot.retrying || _fresh(slot, userId)) return;
    slot.inFlight = true;
    _pending.add(userId);
    _timer ??= Timer(window, _flush);
  }

  void _evict() {
    if (_slots.length <= cap) return;
    for (final id in _slots.keys.toList()) {
      if (_slots.length <= cap) break;
      final slot = _slots[id]!;
      if (slot.active || slot.inFlight) continue;
      _slots.remove(id);
    }
  }

  /// This source's values for a user, built from his attributes; null when they do not cover it (a key is missing, the source cannot
  /// tell from them, or no provider holds the user), so the source reads him.
  Future<Map<String, Object?>?> _fromAttributes(IdentityDataSource source, Map<String, String>? attributes) async {
    final build = source.fromAttributes;
    if (build == null || attributes == null || source.attributeKeys.isEmpty) return null;
    final own = <String, String>{};
    for (final key in source.attributeKeys) {
      final value = attributes[key];
      if (value == null) return null;
      own[key] = value;
    }
    try {
      return await build(own);
    } catch (error, stack) {
      FlutterError.reportError(FlutterErrorDetails(
        exception: error,
        stack: stack,
        library: 'identity directory',
        context: ErrorDescription('while building the "${source.id}" identity data from attributes'),
      ));
      return null;
    }
  }

  /// A failure that is not a fault of the app (the network was slow or away): the read is tried again later and nothing is reported.
  static bool _quiet(Object error) =>
      error is TimeoutException ||
      (error is DioException &&
          const {
            DioExceptionType.connectionTimeout,
            DioExceptionType.sendTimeout,
            DioExceptionType.receiveTimeout,
            DioExceptionType.connectionError,
            DioExceptionType.cancel,
          }.contains(error.type));

  /// One source's part of a batch: what it answered, the users it read from the server (not built from attributes), the ones it
  /// failed for, and the read that ran out of time (still in the air).
  Future<({Map<String, Map<String, Object?>> out, Set<String> read, Set<String> failed, Future<void>? late})> _read(
    IdentityDataSource source,
    List<String> ids,
    Map<String, Map<String, String>?> attributes,
  ) async {
    final out = <String, Map<String, Object?>>{};
    final toLoad = <String>[];
    try {
      for (final id in ids) {
        final built = await _fromAttributes(source, attributes[id]);
        if (built != null) {
          out[id] = built;
        } else {
          toLoad.add(id);
        }
      }
    } catch (_) {
      toLoad
        ..clear()
        ..addAll(ids);
    }
    Future<void>? late;
    try {
      for (var i = 0; i < toLoad.length; i += source.maxBatch) {
        final read = source.load(toLoad.sublist(i, (i + source.maxBatch).clamp(0, toLoad.length)));
        try {
          out.addAll(await read.timeout(loadTimeout));
        } on TimeoutException {
          late = read.then((_) {}, onError: (_) {});
          rethrow;
        }
      }
    } catch (error, stack) {
      if (!_quiet(error)) {
        FlutterError.reportError(FlutterErrorDetails(
          exception: error,
          stack: stack,
          library: 'identity directory',
          context: ErrorDescription('while reading the "${source.id}" identity data'),
        ));
      }
      for (final id in toLoad) {
        out.remove(id);
      }
      return (out: out, read: toLoad.toSet(), failed: toLoad.toSet(), late: late);
    }
    return (out: out, read: toLoad.toSet(), failed: const <String>{}, late: null);
  }

  Future<void> _flush() async {
    _timer = null;
    final generation = _generation;
    final ids = _pending.where(_slots.containsKey).toList();
    _pending.clear();
    if (ids.isEmpty) return;
    _syncProviders();
    final sources = identityDataSources.visible();
    final attributes = {for (final id in ids) id: _attributesOf(id)};
    final reads = await Future.wait([for (final source in sources) _read(source, ids, attributes)]);
    final readIds = <String>{for (final r in reads) ...r.read};
    // the account changed while this was in the air: the answer belongs to someone else
    if (generation != _generation) return;
    for (final id in ids) {
      final slot = _slots[id];
      if (slot == null) continue;
      slot.inFlight = false;
      final failed = [for (var i = 0; i < sources.length; i++) if (reads[i].failed.contains(id)) i];
      if (failed.isNotEmpty) {
        // one source that failed does not take the row down: the others are drawn, the failed one keeps what it had, and the user is asked again
        final kept = Map<String, Map<String, Object?>>.of(slot.value);
        for (var i = 0; i < sources.length; i++) {
          if (failed.contains(i)) continue;
          final value = reads[i].out[id];
          if (value == null) {
            kept.remove(sources[i].id);
          } else {
            kept[sources[i].id] = value;
          }
        }
        slot.dirty = false;
        final late = [for (final i in failed) if (reads[i].late != null) reads[i].late!];
        _retryLater(
          id,
          slot,
          value: failed.length < sources.length ? kept : null,
          settled: late.isEmpty ? null : Future.wait(late).then((_) {}),
        );
        continue;
      }
      final merged = <String, Map<String, Object?>>{};
      for (var i = 0; i < sources.length; i++) {
        final value = reads[i].out[id];
        if (value != null) merged[sources[i].id] = value;
      }
      slot.loadedAt = now();
      slot.attributesOnly = sources.isNotEmpty && !readIds.contains(id);
      slot.builtFor = _sourceKey(sources);
      slot.value = merged;
      if (slot.dirty) {
        slot.dirty = false;
        final latest = _attributesOf(id);
        if (latest == null || !slot.active) {
          if (slot.attributesOnly) {
            slot.loadedAt = null;
            slot.attributesOnly = false;
          }
        } else {
          _rebuild(id, slot, latest);
        }
      }
    }
  }

  /// The user is asked again after [failureBackoff], and not before the read that ran out of time ([settled]) has ended. [value] is
  /// what the sources that did answer gave (null = none did): the rows are told once either way.
  void _retryLater(String id, _Slot slot, {Map<String, Map<String, Object?>>? value, Future<void>? settled}) {
    final generation = _generation;
    slot.retrying = true;
    if (value != null) {
      slot.value = value;
    } else {
      slot.changed();
    }
    void again() {
      // reset() already asked again for this user
      if (generation != _generation) return;
      slot.retrying = false;
      if (_slots[id] != slot) return;
      if (slot.active) _maybeAsk(id, slot);
    }

    Timer(failureBackoff, () {
      if (settled == null) return again();
      settled.timeout(lateReadCap, onTimeout: () {}).then((_) => again());
    });
  }

  /// Drops every answer (sign-out, switching the account) and asks again for the users a row is still showing; the rest are forgotten.
  void reset() {
    _generation++;
    _syncProviders();
    _timer?.cancel();
    _timer = null;
    _pending.clear();
    for (final id in _slots.keys.toList()) {
      final slot = _slots[id]!;
      slot.inFlight = false;
      slot.retrying = false;
      slot.loadedAt = null;
      slot.attributesOnly = false;
      slot.dirty = false;
      if (slot.active) {
        slot.value = const {};
        _maybeAsk(id, slot);
      } else {
        _slots.remove(id);
      }
    }
  }
}

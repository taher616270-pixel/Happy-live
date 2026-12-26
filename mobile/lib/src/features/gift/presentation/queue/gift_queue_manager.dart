import 'package:general/src/features/gift/presentation/gift_host.dart';
import 'package:general/src/features/gift/gift_types.dart';
import 'dart:async';
import 'dart:collection';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/animated_media/entro_signal.dart';
import 'package:general/src/features/gift/presentation/bloc/gift_bloc/gift_bloc.dart';
import 'package:general/src/features/gift/presentation/alpha_gift_manager/alpha_gift_manager_bloc.dart';
import 'package:general/src/features/gift/presentation/alpha_gift_manager/alpha_gift_manager_event.dart';

/// Mutable list facade over [GiftQueueManager]'s typed queue.
///
/// Cache widgets (SVGA, VAP, MP4, alpha, image) still access
/// `normalGiftsToShow[0]['pathGift']` and call `removeAt(0)`.
/// This proxy converts GiftQueueItem → Map on read and
/// routes mutations back through the manager.
class GiftQueueListProxy extends ListBase<Map<String, dynamic>> {
  final GiftQueueManager _manager;
  GiftQueueListProxy(this._manager);

  @override
  int get length => _manager._queue.length;

  @override
  set length(int newLength) {
    // Shrink: remove from the end.
    while (_manager._queue.length > newLength) {
      _manager._queue.removeLast();
    }
  }

  @override
  Map<String, dynamic> operator [](int index) =>
      _manager._queue[index].toMap();

  @override
  void operator []=(int index, Map<String, dynamic> value) {
    // Not used by cache widgets — no-op.
  }

  @override
  Map<String, dynamic> removeAt(int index) {
    final removed = _manager._queue.removeAt(index);
    _manager._activeAnimations.remove(removed.uniqueId);
    return removed.toMap();
  }

  @override
  void clear() => _manager.clear();

  @override
  void add(Map<String, dynamic> element) {
    // Legacy path: convert Map back to GiftQueueItem.
    _manager._queue.add(GiftQueueItem(
      uniqueId: element['uniqueId'] as String? ??
          _manager.generateUniqueId(),
      pathGift: element['pathGift'] as String? ?? '',
      isFamousGift: element['isFamousGift'] as bool? ?? false,
      giftType: element['giftType'] as String? ?? 'image',
      wappelData: element['wappel'] as Map<String, dynamic>?,
    ));
    _manager._ensureCleanupTimer();
  }
}

/// Typed gift queue item replacing Map<String, dynamic> for type safety
/// and eliminating runtime string key lookups.
class GiftQueueItem {
  final String uniqueId;
  final String pathGift;
  final bool isFamousGift;
  final String giftType;
  final String placeGiftsPrice;
  final bool isIntro;
  final bool isShowIntroFullScreen;
  final Map<String, dynamic> wappelData;
  final DateTime enqueueTime;
  DateTime? showTime;

  GiftQueueItem({
    required this.uniqueId,
    required this.pathGift,
    this.isFamousGift = false,
    required this.giftType,
    this.placeGiftsPrice = '',
    this.isIntro = false,
    this.isShowIntroFullScreen = false,
    Map<String, dynamic>? wappelData,
    DateTime? enqueueTime,
    this.showTime,
  })  : wappelData = wappelData ??
            const {
              'user_name_intro': '',
              'user_image_intro': '',
              'wappelImage': '',
              'wappelType': '',
              'wappelKeyName': '',
            },
        enqueueTime = enqueueTime ?? DateTime.now();

  /// Priority score: famous gifts play first.
  int get priority => isFamousGift ? 1 : 0;

  /// Convert to the legacy Map format for backward compatibility with
  /// cache widgets that still read from Map<String, dynamic>.
  Map<String, dynamic> toMap() => {
        'uniqueId': uniqueId,
        'pathGift': pathGift,
        'isShowGift': true,
        'isFamousGift': isFamousGift,
        'giftType': giftType,
        'showTime': showTime?.toIso8601String() ?? '',
        'wappel': wappelData,
      };

  /// Resolved [ShowGiftType] for bloc events.
  ShowGiftType get showGiftType {
    // The server's type is authoritative when it names a player; a missing
    // or unknown type (null arrives as "null") falls back to the file's own
    // extension instead of silently drawing an SVGA as a still picture.
    var type = giftType.trim().toLowerCase();
    if (!const {'mp4', 'svga', 'zz', 'zzz', 'vap', 'alpha'}.contains(type)) {
      final path = pathGift.split('?').first.toLowerCase();
      if (path.endsWith('.svga') || path.endsWith('.zz') || path.endsWith('.zzz')) {
        type = 'svga';
      } else if (path.endsWith('.mp4')) {
        type = 'mp4';
      }
    }
    switch (type) {
      case 'mp4':
        return ShowGiftType.mp4;
      case 'svga':
      case 'zz':
      case 'zzz':
        return ShowGiftType.svga;
      case 'vap':
        return ShowGiftType.vap;
      case 'alpha':
        return ShowGiftType.alpha;
      default:
        return ShowGiftType.image;
    }
  }
}

/// Manages a priority queue of gift animations with concurrency control.
///
/// Key improvements over the previous approach:
/// - **Max 2 concurrent animations** — prevents GPU/memory pressure from
///   unbounded parallel SVGA/MP4/VAP players.
/// - **Priority ordering** — famous/expensive gifts play before normals.
/// - **Periodic cleanup** — stale items removed every 5 s instead of on
///   every gift arrival (which ran O(n) removeWhere each time).
/// - **Single composite bloc emission** — each gift triggers one
///   [ShowGiftCompositeEvent] instead of 3-4 separate events.
class GiftQueueManager {
  GiftQueueManager._internal();

  static final GiftQueueManager _instance = GiftQueueManager._internal();
  factory GiftQueueManager() => _instance;

  /// Maximum number of gift animations playing at once.
  static const int maxConcurrent = 2;

  /// Cleanup passes the head may survive without any player reporting an
  /// outcome before it is treated as stalled — three passes of a 5 s timer,
  /// so it always acts inside the 20 s ceiling [_periodicCleanup] has always
  /// applied to a shown gift, and always BEFORE that blind prune can drop the
  /// head without playing anything in its place.
  ///
  /// Passes, not a wall-clock reading: the timer is the thing that ticks, so
  /// counting it is what actually measures "the queue was inspected and the
  /// head had not moved". A backgrounded app fires no timer and so ages
  /// nothing, which is the behaviour we want.
  static const int stallPasses = 3;

  /// Runs the advance a real playback outcome would have run, for a head that
  /// never produced one. Installed by `GiftModule`; null in a build without the
  /// gift feature, in which case there is no queue to unstick either.
  ///
  /// Until now the queue was released only by a cache player reporting back,
  /// and those reports came from EVERY instance of the four players — so an
  /// unrelated emoji finishing was, in practice, what unstuck a gift whose own
  /// player never reported (a native decoder that wedged, a player unmounted
  /// during the advancer's 3-4 s wait, a gift emitted while the overlay was
  /// not in the tree). Closing that accidental pump means the queue needs a
  /// deliberate one. [_periodicCleanup] alone is not it: it drops stale items
  /// but emits nothing, so the gifts behind a stalled head would sit unplayed
  /// until the next gift arrived.
  void Function(Map<String, dynamic> stalledHead)? onHeadStalled;

  /// Internal queue sorted by priority then enqueue time.
  final List<GiftQueueItem> _queue = [];

  /// IDs of animations currently playing.
  final Set<String> _activeAnimations = {};

  Timer? _cleanupTimer;

  /// Head identity the stall counter is running against, and how many cleanup
  /// passes it has survived unchanged.
  String? _watchedHeadId;
  int _watchedHeadPasses = 0;

  /// Set by [dispose] (place exit) so a stray late [add]/[enqueue] doesn't
  /// silently re-arm the cleanup timer after teardown; [reinitialize] clears it.
  bool _disposed = false;

  int _counter = 0;

  /// Arm the 5s cleanup timer only while the queue has items — an idle place
  /// (no gifts) runs no timer at all. [_periodicCleanup] self-cancels once the
  /// queue empties.
  void _ensureCleanupTimer() {
    if (_disposed || _queue.isEmpty) return;
    _cleanupTimer ??= Timer.periodic(
      const Duration(seconds: 5),
      (_) => _periodicCleanup(),
    );
  }

  void _stopCleanupTimer() {
    _cleanupTimer?.cancel();
    _cleanupTimer = null;
  }

  // ─── Public API ───────────────────────────────────────────────────────

  /// Generate a unique ID for a new gift.
  String generateUniqueId() {
    _counter++;
    return 'gift_${DateTime.now().millisecondsSinceEpoch}_$_counter';
  }

  /// The number of items in the queue (including active ones).
  int get length => _queue.length;

  /// Whether the queue is empty.
  bool get isEmpty => _queue.isEmpty;

  /// Whether the queue has items.
  bool get isNotEmpty => _queue.isNotEmpty;

  /// The first item in the queue, or null.
  GiftQueueItem? get firstOrNull => _queue.isEmpty ? null : _queue.first;

  /// Backward-compatible mutable view: cache widgets can still call
  /// `normalGiftsToShow[0]['pathGift']`, `.removeAt(0)`, `.clear()`.
  late final GiftQueueListProxy normalGiftsToShow =
      GiftQueueListProxy(this);

  /// Add a gift to the queue and attempt to process it.
  void enqueue(GiftQueueItem item) {
    _queue.add(item);
    _sortQueue();
    _ensureCleanupTimer();
    _tryProcessNext();
  }

  /// Remove the first item from the queue (legacy compatibility for cache
  /// widgets that call `normalGiftsToShow.removeAt(0)`).
  void removeFirst() {
    if (_queue.isNotEmpty) {
      final removed = _queue.removeAt(0);
      _activeAnimations.remove(removed.uniqueId);
    }
  }

  /// Takes the gift [uniqueId] out: a gift still waiting is dropped from the queue; one that is already playing is taken out of the
  /// active set and the box that draws it is told to hide (the sender's own gift of a send the server then refused).
  /// Returns whether it was in the queue.
  bool cancel(String uniqueId) {
    final at = _queue.indexWhere((item) => item.uniqueId == uniqueId);
    if (at < 0) return false;
    final item = _queue.removeAt(at);
    final wasPlaying = _activeAnimations.remove(uniqueId);
    if (wasPlaying) {
      if (item.showGiftType == ShowGiftType.alpha) {
        di<AlphaGiftManagerBloc>().add(const EndAlphaGift());
      } else {
        di<GiftBloc>().add(const ShowGiftsEvent(isShowGift: false, pathGift: '', giftType: ShowGiftType.svga));
      }
      _tryProcessNext();
    }
    return true;
  }

  /// Mark the first item's showTime (legacy compatibility).
  void updateFirstShowTime() {
    if (_queue.isNotEmpty && _queue.first.showTime == null) {
      _queue.first.showTime = DateTime.now();
    }
  }

  /// Number of animations currently playing.
  int get activeCount => _activeAnimations.length;

  /// Whether we can start another animation.
  bool get canStartAnimation => _activeAnimations.length < maxConcurrent;

  /// Clear the entire queue and active set.
  void clear() {
    _queue.clear();
    _activeAnimations.clear();
    _resetStallCounter();
    _stopCleanupTimer();
  }

  /// Dispose timers. Call on place exit.
  void dispose() {
    _disposed = true;
    _stopCleanupTimer();
    clear();
  }

  /// Reinitialize after dispose (e.g., entering a new place). The cleanup timer
  /// re-arms lazily on the first enqueue.
  void reinitialize() {
    dispose();
    _disposed = false;
  }

  // ─── Internal ─────────────────────────────────────────────────────────

  /// Sort queue: items already being shown stay pinned at the head (in show
  /// order); among not-yet-shown items, famous gifts first then FIFO.
  ///
  /// Cache widgets treat index 0 as "the gift currently showing" and call
  /// `removeAt(0)` when its animation finishes. If a freshly-enqueued famous
  /// gift were allowed to sort ahead of the showing gift, `removeAt(0)` would
  /// delete the wrong item (dropping the new famous gift and leaving the shown
  /// gift's id stuck in _activeAnimations). Pinning shown items at the head
  /// keeps index 0 == the showing gift until it actually completes.
  void _sortQueue() {
    _queue.sort((a, b) {
      final aShown = a.showTime != null;
      final bShown = b.showTime != null;
      if (aShown != bShown) return aShown ? -1 : 1;
      if (aShown && bShown) return a.showTime!.compareTo(b.showTime!);
      final priorityCompare = b.priority.compareTo(a.priority);
      if (priorityCompare != 0) return priorityCompare;
      return a.enqueueTime.compareTo(b.enqueueTime);
    });
  }

  /// Try to start the next queued animation if under the concurrency limit.
  void _tryProcessNext() {
    if (!canStartAnimation) return;

    // Find the first item that isn't already active.
    final nextItem = _queue.cast<GiftQueueItem?>().firstWhere(
          (item) => !_activeAnimations.contains(item!.uniqueId),
          orElse: () => null,
        );
    if (nextItem == null) return;

    _activeAnimations.add(nextItem.uniqueId);
    nextItem.showTime = DateTime.now();

    // If intro, update the intro display data before emitting.
    if (nextItem.isIntro && nextItem.wappelData.isNotEmpty) {
      EntroSignal.showEntro.value = nextItem.wappelData;
    }

    // Alpha gifts route through AlphaGiftManagerBloc instead of GiftBloc.
    if (nextItem.showGiftType == ShowGiftType.alpha) {
      if (nextItem.placeGiftsPrice.isNotEmpty) {
        di<GiftBloc>().add(
          UpdatePlaceGiftsPriceEvent(price: nextItem.placeGiftsPrice),
        );
      }
      di<AlphaGiftManagerBloc>().add(
        ShowAlphaGift(
          imgFile: nextItem.pathGift,
          isFamousGift: nextItem.isFamousGift,
          isIntro: nextItem.isIntro,
        ),
      );
      return;
    }

    // All other types: emit a single composite event instead of 3-4 separate.
    di<GiftBloc>().add(
      ShowGiftCompositeEvent(
        pathGift: nextItem.pathGift,
        giftType: nextItem.showGiftType,
        isFamousGift: nextItem.isFamousGift,
        isShowIntroFullScreen: nextItem.isShowIntroFullScreen,
        price: nextItem.placeGiftsPrice,
        showAnnouncement: _queue.length > 1 &&
            GiftHost.showAnnouncements,
      ),
    );
  }

  void _resetStallCounter() {
    _watchedHeadId = null;
    _watchedHeadPasses = 0;
  }

  /// Hands a head that has survived [stallPasses] cleanup passes without any
  /// playback outcome to [onHeadStalled], which runs the same advance a real
  /// completion would: drop it, play the one behind it.
  ///
  /// Returns true when it fired, in which case the queue has just been mutated
  /// and this pass stops there — the next one prunes.
  bool _releaseStalledHead() {
    if (_queue.isEmpty) {
      _resetStallCounter();
      return false;
    }

    final head = _queue.first;
    if (head.uniqueId != _watchedHeadId) {
      _watchedHeadId = head.uniqueId;
      _watchedHeadPasses = 0;
      return false;
    }

    if (++_watchedHeadPasses < stallPasses) return false;

    _resetStallCounter();
    final handler = onHeadStalled;
    if (handler == null) return false;
    handler(head.toMap());
    return true;
  }

  /// Remove stale items every 5 seconds instead of on every gift arrival.
  /// Self-cancels once the queue is empty (re-armed by the next [enqueue]).
  void _periodicCleanup() {
    final now = DateTime.now();

    // Before pruning: a head nobody has reported on is stalled, and pruning it
    // silently would leave the gifts behind it queued and never emitted. Give
    // it to the advancer instead, which drops it AND plays the next one. Runs
    // first so the blind prune below stays the backstop it was, never the
    // thing that drops a stalled gift.
    if (_releaseStalledHead()) return;

    _queue.removeWhere((item) {
      if (item.showTime != null) {
        // Shown gifts: remove after 20 seconds.
        return now.difference(item.showTime!).inSeconds >= 20;
      }
      // Queued but never shown: remove after 2 minutes.
      return now.difference(item.enqueueTime).inMinutes >= 2;
    });
    // Also prune stale active IDs.
    _activeAnimations.removeWhere(
      (id) => !_queue.any((item) => item.uniqueId == id),
    );
    if (_queue.isEmpty) {
      _resetStallCounter();
      _stopCleanupTimer();
    }
  }
}

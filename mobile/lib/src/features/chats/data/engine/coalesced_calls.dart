import 'dart:async';

/// Runs the first call of a quiet key at once and folds every call that follows into the next run, so a burst of events costs a few
/// requests instead of one per event.
///
/// A key is held for a whole [window] after it runs (and for another whole one after each run that ends a window with a call waiting).
/// Inside the first window one follow-up runs after [quick] (the second message of a conversation is not shown seconds after the
/// first); every other waiting call runs at the end of the window. So a key never runs more than twice in a window, whatever the pace
/// of its events, and goes quiet again only after a whole window with nothing waiting.
class CoalescedCalls<K> {
  CoalescedCalls(this.window, {this.quick, DateTime Function() now = DateTime.now}) : _now = now;

  final Duration Function() window;
  final Duration Function()? quick;
  final DateTime Function() _now;
  final Map<K, Timer> _timers = {};
  final Map<K, Timer> _quickTimers = {};
  final Map<K, DateTime> _startedAt = {};
  final Set<K> _quickSpent = {};
  final Map<K, Future<void> Function()> _pending = {};

  void call(K key, Future<void> Function() action) {
    if (_timers.containsKey(key)) {
      _pending[key] = action;
      _scheduleQuick(key);
      return;
    }
    _start(key, action, firstOfBurst: true);
  }

  void _scheduleQuick(K key) {
    final shorter = quick?.call();
    if (shorter == null || _quickSpent.contains(key) || _quickTimers.containsKey(key)) return;
    final left = shorter - _now().difference(_startedAt[key]!);
    _quickTimers[key] = Timer(left.isNegative ? Duration.zero : left, () {
      _quickTimers.remove(key);
      _quickSpent.add(key);
      final next = _pending.remove(key);
      if (next != null) _run(next);
    });
  }

  void _start(K key, Future<void> Function() action, {required bool firstOfBurst}) {
    _startedAt[key] = _now();
    if (firstOfBurst) {
      _quickSpent.remove(key);
    } else {
      _quickSpent.add(key);
    }
    _timers[key] = Timer(window(), () {
      _timers.remove(key);
      _quickTimers.remove(key)?.cancel();
      final next = _pending.remove(key);
      if (next != null) {
        _start(key, next, firstOfBurst: false);
      } else {
        _startedAt.remove(key);
        _quickSpent.remove(key);
      }
    });
    _run(action);
  }

  void _run(Future<void> Function() action) => unawaited(action().then<void>((_) {}, onError: (Object _) {}));

  void dispose() {
    for (final t in _timers.values) {
      t.cancel();
    }
    for (final t in _quickTimers.values) {
      t.cancel();
    }
    _timers.clear();
    _quickTimers.clear();
    _startedAt.clear();
    _quickSpent.clear();
    _pending.clear();
  }
}

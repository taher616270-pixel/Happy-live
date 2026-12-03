import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:general/src/core/base/slots.dart';

/// The one line the app-wide strip shows its items in: a second item with an id
/// already waiting or showing is dropped, a higher priority goes first, each
/// shows for its own duration. It names no feature and draws nothing; the
/// strip host draws [current] through the renderer registered for its kind.
class StripQueue {
  StripQueue._();

  /// Items waiting beyond the one showing; past this the oldest lowest-priority
  /// ones go, so a burst can never grow the line without end.
  static const int maxWaiting = 30;

  static final ValueNotifier<StripItem?> current = ValueNotifier(null);

  static final List<StripItem> _waiting = [];
  static Timer? _timer;

  static int get waiting => _waiting.length;

  static void push(StripItem item) {
    if (current.value?.id == item.id) return;
    if (_waiting.any((w) => w.id == item.id)) return;
    var at = _waiting.length;
    while (at > 0 && _waiting[at - 1].priority < item.priority) {
      at--;
    }
    _waiting.insert(at, item);
    if (_waiting.length > maxWaiting) _waiting.removeLast();
    if (current.value == null) _next();
  }

  /// Ends the item showing now; the next one, if any, shows at once.
  static void dismissCurrent() {
    _timer?.cancel();
    _timer = null;
    current.value = null;
    _next();
  }

  /// Sign-out / tests: nothing showing, nothing waiting.
  static void clear() {
    _timer?.cancel();
    _timer = null;
    _waiting.clear();
    current.value = null;
  }

  static void _next() {
    if (_waiting.isEmpty) return;
    final item = _waiting.removeAt(0);
    current.value = item;
    _timer = Timer(item.duration, () {
      if (identical(current.value, item)) dismissCurrent();
    });
  }
}

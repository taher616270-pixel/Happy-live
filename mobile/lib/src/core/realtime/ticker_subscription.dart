import 'dart:async';

import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/base/strip_queue.dart';
import 'package:general/src/core/realtime/realtime_link.dart';

/// The public `ticker` channel: the server (a feature) sends a free JSON
/// object on its `Ticker` event and the base puts it in the strip's line.
/// The base reads only `kind` (which renderer draws it), and the optional
/// `id`, `priority` and `duration` (seconds); the rest is the renderer's.
abstract final class TickerSubscription {
  const TickerSubscription._();

  static const String channel = 'ticker';
  static const String eventName = 'Ticker';

  static StreamSubscription<RealtimeEvent>? _sub;

  /// Nobody to draw a kind (no strip renderer registered): the channel is not subscribed at all.
  static void attach(RealtimeLink link) {
    _sub?.cancel();
    _sub = null;
    if (stripRenderers.all.isEmpty) return;
    _sub = link.subscribe(channel).listen((e) {
      if (e.event != eventName) return;
      final item = itemOf(e.payload);
      if (item != null) StripQueue.push(item);
    });
  }

  static void detach() {
    _sub?.cancel();
    _sub = null;
    StripQueue.clear();
  }

  /// The strip item a `Ticker` payload describes; null when it names no kind.
  static StripItem? itemOf(dynamic payload) {
    if (payload is! Map) return null;
    final kind = payload['kind']?.toString() ?? '';
    if (kind.isEmpty) return null;
    final seconds = payload['duration'];
    final priority = payload['priority'];
    return StripItem(
      id: payload['id']?.toString() ??
          '${DateTime.now().microsecondsSinceEpoch}',
      kind: kind,
      payload: payload,
      priority: priority is num ? priority.toInt() : 0,
      duration: Duration(
        seconds: seconds is num ? seconds.toInt().clamp(1, 60) : 5,
      ),
    );
  }
}

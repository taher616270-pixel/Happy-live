import 'dart:async';

import 'package:general/src/core/base/active_sessions.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/base/strip_queue.dart';
import 'package:general/src/core/realtime/realtime_event_handlers.dart';
import 'package:general/src/core/realtime/realtime_link.dart';

/// The public `ticker` channel: the server (a feature) sends a free JSON
/// object on its `Ticker` event. One that names a `kind` goes into the strip's
/// line (the base reads `kind`, and the optional `id`, `priority` and
/// `duration` in seconds; the rest is the renderer's). Any other names the
/// event it carries, at the top (`event`) or in its `messageContent`, and goes
/// whole to the [RealtimeEventHandler] registered under that name, the way an
/// event that came under its own name does.
abstract final class TickerSubscription {
  const TickerSubscription._();

  static const String channel = 'ticker';
  static const String eventName = 'Ticker';

  static StreamSubscription<RealtimeEvent>? _sub;

  /// Nobody to draw a kind and nobody to handle an event: the channel is not subscribed at all.
  static void attach(RealtimeLink link) {
    _sub?.cancel();
    _sub = null;
    if (stripRenderers.all.isEmpty && realtimeEventHandlers.all.isEmpty) return;
    _sub = link.subscribe(channel).listen((e) {
      if (e.event != eventName) return;
      final item = itemOf(e.payload);
      if (item != null) {
        StripQueue.push(item);
        return;
      }
      final event = eventOf(e.payload);
      if (event == null) return;
      dispatchRealtimeEvent(
        event,
        e.payload,
        inSession: ActiveSessions.any,
        currentSessionId: ActiveSessions.currentId,
      );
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

  /// The event a `Ticker` payload carries (`{event: ..}` or
  /// `{messageContent: {event: ..}}`); null when it names none.
  static String? eventOf(dynamic payload) {
    if (payload is! Map) return null;
    final top = payload['event'];
    if (top is String && top.isNotEmpty) return top;
    final content = payload['messageContent'];
    final inner = content is Map ? content['event'] : null;
    return inner is String && inner.isNotEmpty ? inner : null;
  }
}

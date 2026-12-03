import 'package:flutter/foundation.dart';
import 'package:general/src/core/base/slot_registry.dart';

/// What to do with one realtime event outside a session (an open session). The owner of the event registers it under the event's name; the
/// base dispatcher (the my-data bloc) names no event and no feature.
class RealtimeEventHandler implements SlotEntry {
  const RealtimeEventHandler({
    required this.id,
    required this.handle,
    this.feature,
    this.order = 0,
    this.sessionIdOf,
    this.skipWhenInSession = false,
  });

  /// The event name as the server broadcasts it. Unique.
  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;

  final void Function(dynamic payload) handle;

  /// The session this event is about. A viewer inside that session already gets the
  /// in-session copy, so this one is dropped. Null: not tied to one session (never
  /// dropped for that reason).
  final Object? Function(dynamic payload)? sessionIdOf;

  /// Dropped whenever the viewer is inside any session (the in-session copy shows
  /// it, and the payload names no session).
  final bool skipWhenInSession;
}

final SlotRegistry<RealtimeEventHandler> realtimeEventHandlers =
    SlotRegistry<RealtimeEventHandler>('realtime.event');

/// Hands [event] to its handler. False when nobody handles it (feature not
/// installed or closed), when the in-session copy covers it, or when the handler
/// failed (reported, never thrown: one bad payload must not end the stream).
bool dispatchRealtimeEvent(
  String event,
  dynamic payload, {
  required bool inSession,
  String? currentSessionId,
  int? appBuild,
}) {
  RealtimeEventHandler? handler;
  for (final h in realtimeEventHandlers.visible(appBuild: appBuild)) {
    if (h.id == event) {
      handler = h;
      break;
    }
  }
  if (handler == null) return false;
  if (inSession) {
    if (handler.skipWhenInSession) return false;
    final sessionId = handler.sessionIdOf?.call(payload);
    if (sessionId != null &&
        currentSessionId != null &&
        sessionId.toString() == currentSessionId) {
      return false;
    }
  }
  try {
    handler.handle(payload);
    return true;
  } catch (error, stack) {
    FlutterError.reportError(FlutterErrorDetails(
      exception: error,
      stack: stack,
      library: 'realtime events',
      context: ErrorDescription('while handling "$event"'),
    ));
    return false;
  }
}

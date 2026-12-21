import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/realtime/realtime_event_handlers.dart';

/// A game win announced to everyone: queued as a banner.
final RealtimeEventHandler gameWinEventHandler = RealtimeEventHandler(
  id: 'game.win.event',
  feature: 'games_utd',
  handle: (payload) {
    if (payload is! Map) return;
    final data = Map<String, dynamic>.from(payload);
    if (data.isEmpty) return;
    final banner = data['messageContent'];
    if (banner is! Map) return;
    Places.read<void Function(Map<String, dynamic>, String)>('strip.queue', 'enqueue')
        ?.call(Map<String, dynamic>.from(banner), 'game');
  },
);

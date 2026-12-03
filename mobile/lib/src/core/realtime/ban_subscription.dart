import 'dart:async';

import 'package:general/src/core/realtime/realtime_link.dart';
import 'package:general/src/core/services/ban_service.dart';

/// How the base throws out a banned user by itself: it takes the signed-in
/// user's private channel and hands the ban event to [BanService]. No screen
/// has to be listening and no profile has to be loaded.
abstract final class BanSubscription {
  const BanSubscription._();

  static String channelOf(int userId) => 'private-user.$userId';

  static String? _channel;
  static StreamSubscription<RealtimeEvent>? _sub;

  static void attach(RealtimeLink link, int userId) {
    final name = channelOf(userId);
    if (_channel == name && _sub != null) return;
    detach();
    _channel = name;
    _sub = link.subscribe(name).listen((e) {
      if (e.event == BanService.eventName) {
        unawaited(BanService.onEvent(e.payload));
      }
    });
  }

  static void detach() {
    _sub?.cancel();
    _sub = null;
    _channel = null;
  }
}

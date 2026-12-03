import 'dart:convert';

import 'package:flutter_local_notifications/flutter_local_notifications.dart';
import 'package:general/src/features/chats/chat_push_routes.dart';

abstract class ChatTray {
  Future<List<({int id, String? payload})>> active();

  Future<void> cancel(int id, {String? tag});
}

class _PluginTray implements ChatTray {
  final FlutterLocalNotificationsPlugin _plugin = FlutterLocalNotificationsPlugin();

  @override
  Future<List<({int id, String? payload})>> active() async => [
        for (final n in await _plugin.getActiveNotifications())
          if (n.id != null) (id: n.id!, payload: n.payload),
      ];

  @override
  Future<void> cancel(int id, {String? tag}) => _plugin.cancel(id, tag: tag);
}

abstract final class ChatPushCleaner {
  static ChatTray tray = _PluginTray();

  static String tagForPeer(int peerUserId) => 'chat_user_$peerUserId';

  static Future<void> clearForPeer(int peerUserId) async {
    try {
      await tray.cancel(0, tag: tagForPeer(peerUserId));
      for (final n in await tray.active()) {
        final raw = n.payload;
        if (raw == null) continue;
        final data = jsonDecode(raw);
        if (data is Map<String, dynamic> && directPushSenderId(data) == peerUserId) {
          await tray.cancel(n.id);
        }
      }
    } catch (_) {
    }
  }
}

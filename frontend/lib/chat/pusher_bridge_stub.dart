/// جسر Pusher — نسخة غير الويب: لا اتصال، والمزامنة بالـ polling.
class ChatPusherBridge {
  static String connect({
    required String key,
    required String cluster,
    required String authEndpoint,
    required String token,
  }) =>
      'unavailable';

  static String subscribe(String channel) => 'unavailable';
  static String unsubscribe(String channel) => 'ok';
  static String triggerTyping(String channel, String userId) => 'unavailable';
  static String state() => 'disconnected';
  static List<Map<String, dynamic>> drainEvents() => const [];
  static void disconnect() {}
}

/// أسماء قنوات الشات كما في الحزمة الأصلية.
abstract final class ChatChannels {
  static String _pair(String a, String b) {
    final pair = [a, b]..sort();
    return '${pair[0]}_${pair[1]}';
  }

  static String dm(String myId, String otherId) =>
      'private-encrypted-chat.dm.${_pair(myId, otherId)}';
  static String presence(String myId, String otherId) =>
      'presence-chat.dm.${_pair(myId, otherId)}';
  static String typing(String myId, String otherId) =>
      'private-chat.typing.${_pair(myId, otherId)}';
  static String user(String myId) => 'private-user.$myId';
}

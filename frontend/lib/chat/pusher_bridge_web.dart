import 'dart:convert';
import 'dart:js_interop';

@JS('window.happyLivePusher.connect')
external JSString _connect(
    JSString key, JSString cluster, JSString authEndpoint, JSString token);
@JS('window.happyLivePusher.subscribe')
external JSString _subscribe(JSString channel);
@JS('window.happyLivePusher.unsubscribe')
external JSString _unsubscribe(JSString channel);
@JS('window.happyLivePusher.triggerTyping')
external JSString _triggerTyping(JSString channel, JSString userId);
@JS('window.happyLivePusher.state')
external JSString _state();
@JS('window.happyLivePusher.drain')
external JSString _drain();
@JS('window.happyLivePusher.disconnect')
external JSString _disconnect();

/// جسر Pusher للويب عبر pusher-js (CDN) + web/pusher_bridge.js.
/// الأحداث تُسحب بـ drainEvents؛ وعند أي انقطاع تكمل المزامنة بالـ polling
/// حسب serverSeq، فلا تضيع رسالة.
class ChatPusherBridge {
  static String connect({
    required String key,
    required String cluster,
    required String authEndpoint,
    required String token,
  }) {
    try {
      return _connect(key.toJS, cluster.toJS, authEndpoint.toJS, token.toJS)
          .toDart;
    } catch (_) {
      return 'unavailable';
    }
  }

  static String subscribe(String channel) {
    try {
      return _subscribe(channel.toJS).toDart;
    } catch (_) {
      return 'unavailable';
    }
  }

  static String unsubscribe(String channel) {
    try {
      return _unsubscribe(channel.toJS).toDart;
    } catch (_) {
      return 'ok';
    }
  }

  static String triggerTyping(String channel, String userId) {
    try {
      return _triggerTyping(channel.toJS, userId.toJS).toDart;
    } catch (_) {
      return 'unavailable';
    }
  }

  static String state() {
    try {
      return _state().toDart;
    } catch (_) {
      return 'disconnected';
    }
  }

  static List<Map<String, dynamic>> drainEvents() {
    try {
      final decoded = jsonDecode(_drain().toDart);
      if (decoded is! List) return const [];
      return decoded
          .whereType<Map>()
          .map((e) => Map<String, dynamic>.from(e))
          .toList(growable: false);
    } catch (_) {
      return const [];
    }
  }

  static void disconnect() {
    try {
      _disconnect();
    } catch (_) {}
  }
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

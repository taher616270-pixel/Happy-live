import 'dart:convert';
import 'package:general/src/core/network/swallowed.dart';

/// The two shapes a push reaches the app in, read as one.
///
/// A push for one recipient carries `message-type` as a JSON string (`"text"` with its quotes, `""` when it names none), and `data` and
/// `user` as JSON objects inside strings. A push for several recipients carries the bare type and the keys of its data at the top
/// level, and only `user` as a JSON string. [normalize] gives both the same map, so what opens from a push reads one shape:
///
///  * `message-type` is the bare type, and is not there when the push names none (nothing inside `data` can name it);
///  * the keys inside `data` are at the top level; a key the push already has at the top level wins over the same key inside;
///  * `user` is a map.
///
/// What is not a JSON object (a list, a number, text that is not JSON) is left as it came, and nothing here throws on it.
abstract final class PushPayload {
  const PushPayload._();

  /// The key the type of a push is sent under.
  static const String typeKey = 'message-type';

  /// The bare type in [value] (`"text"` with its quotes, or `text`), or null when it names none.
  static String? typeOf(Object? value) {
    var text = value?.toString().trim() ?? '';
    if (text.length > 1 && text.startsWith('"') && text.endsWith('"')) {
      try {
        final decoded = jsonDecode(text);
        if (decoded is String) text = decoded.trim();
      } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'PushPayload.typeOf');
        // not a JSON string: the text stays as it came
      }
    }
    return text.isEmpty ? null : text;
  }

  /// [data] in the one shape. A new map: [data] itself is not changed.
  static Map<String, dynamic> normalize(Map<String, dynamic> data) {
    final payload = Map<String, dynamic>.of(data);

    final type = typeOf(payload[typeKey]);
    if (type == null) {
      payload.remove(typeKey);
    } else {
      payload[typeKey] = type;
    }

    final user = _objectIn(payload['user']);
    if (user != null) payload['user'] = user;

    final inner = _objectIn(payload['data']);
    if (inner != null) {
      for (final entry in inner.entries) {
        if (entry.key == typeKey) continue;
        payload.putIfAbsent(entry.key, () => entry.value);
      }
    }
    return payload;
  }

  /// The JSON object [value] holds as text; null when [value] is not text, or the text is not an object or does not parse. A push
  /// reaches the app as text only (FCM data values are strings), so nothing here reads a value that already is a map.
  static Map<String, dynamic>? _objectIn(Object? value) {
    if (value is! String) return null;
    final text = value.trim();
    if (!text.startsWith('{')) return null;
    try {
      final decoded = jsonDecode(text);
      return decoded is Map<String, dynamic> ? decoded : null;
    } catch (_) {
      return null;
    }
  }
}

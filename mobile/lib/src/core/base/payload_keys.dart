/// Server answers carry keys that belong to one feature next to the base's own
/// (an extra key rides the app-check answer or another answer). The
/// parser of such an answer hands the whole map to [deliver]; whoever
/// registered a key gets its value, and nobody else needs to know it exists.
///
/// A key's handler is called on every [deliver] even when the answer does not
/// carry the key (it gets null): "absent" is a state the owner must handle
/// (keep what it has), exactly as when it parsed its own key directly.
abstract final class PayloadKeys {
  const PayloadKeys._();

  static final Map<String, Map<Object, void Function(dynamic value)>> _handlers = {};
  static final Map<Object, void Function()> _restorers = {};
  static Map<String, dynamic> _lastAnswer = const {};

  /// One handler per key; registering again replaces it (a container rebuild).
  /// A key whose owner keeps the value on the phone also hands a [restore]: the
  /// cold start calls it before (or instead of) the server's answer.
  static void listen(String key, void Function(dynamic value) handler,
      {void Function()? restore, Object? owner}) {
    final who = owner ?? key;
    (_handlers[key] ??= {})[who] = handler;
    if (restore != null) _restorers[(key, who)] = restore;
  }

  /// Cold start: every owner puts back what it kept from the last answer.
  static void replayKept() {
    for (final restore in List<void Function()>.of(_restorers.values)) {
      restore();
    }
  }

  /// The answer being (or last) delivered: a key whose default is another key's value (a server from before a
  /// switch was split) reads it here.
  static dynamic lastAnswer(String key) => _lastAnswer[key];

  static void deliver(Map<String, dynamic> json) {
    _lastAnswer = json;
    _handlers.forEach((key, owners) {
      for (final handler in List.of(owners.values)) {
        handler(json[key]);
      }
    });
  }

  /// For an answer that is not the app-check one: only the keys it really carries reach their owners, and the last app-check answer
  /// stays as it was. [deliver] calls every handler, and an absent key reads as "off" for a [PayloadFlag], so a partial answer used to
  /// switch tabs off until the app was restarted.
  static void deliverPresent(Map<String, dynamic> json) {
    _handlers.forEach((key, owners) {
      if (!json.containsKey(key)) return;
      for (final handler in List.of(owners.values)) {
        handler(json[key]);
      }
    });
  }

  static bool isListened(String key) => _handlers.containsKey(key);

  static void clear() {
    _handlers.clear();
    _restorers.clear();
    _lastAnswer = const {};
  }
}

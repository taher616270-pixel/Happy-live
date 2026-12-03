import 'package:general/src/core/network/swallowed.dart';

/// The answer of `/config/settings`, handed to whoever needs a part of it.
/// The base reads its own keys (title, storage, privacy, support...); a
/// component or feature that owns more keys (a component's credentials)
/// registers here instead of the base knowing them.
abstract final class RemoteSettings {
  const RemoteSettings._();

  static final List<void Function(Map<String, dynamic> json)> _listeners = [];

  static void listen(void Function(Map<String, dynamic> json) listener) {
    if (!_listeners.contains(listener)) _listeners.add(listener);
  }

  static void apply(Map<String, dynamic> json) {
    for (final listener in List.of(_listeners)) {
      try {
        listener(json);
      } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'RemoteSettings.apply');
        // one listener's bad key must not stop the others
      }
    }
  }

  static void clear() => _listeners.clear();
}

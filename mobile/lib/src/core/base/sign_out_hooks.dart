import 'package:flutter/foundation.dart';

/// What a module cleans up when this device signs the user out or the account is
/// deleted (a dead token counts as signing out). The base runs the registered
/// actions and knows none of them; one failing never stops the rest nor the sign-out.
abstract final class SignOutHooks {
  static final Map<String, Future<void> Function()> _actions = {};

  static void register(String owner, Future<void> Function() action) =>
      _actions[owner] = action;

  static void clear() => _actions.clear();

  static Future<void> run() async {
    for (final entry in _actions.entries.toList()) {
      try {
        await entry.value();
      } catch (error) {
        debugPrint('SignOutHooks: ${entry.key} failed: $error');
      }
    }
  }
}

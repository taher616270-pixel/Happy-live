/// Features that change what other people see of a user (a purchase, a
/// privacy switch) call [invalidate]; whoever caches that user listens.
/// A feature that caches the users it shows listens; a build without one
/// has nothing to invalidate and the call does nothing.
abstract final class UserCacheInvalidation {
  const UserCacheInvalidation._();

  static final List<Future<void> Function(int userId)> _listeners = [];

  /// Registering the same function twice (a container rebuild runs the modules
  /// again) keeps one entry.
  static void listen(Future<void> Function(int userId) listener) {
    if (!_listeners.contains(listener)) _listeners.add(listener);
  }

  static bool get hasListeners => _listeners.isNotEmpty;

  static Future<void> invalidate(int userId) async {
    for (final listener in List.of(_listeners)) {
      await listener(userId);
    }
  }

  static void clear() => _listeners.clear();
}

/// Profile pictures by user id, for features that draw people they did not load
/// themselves (a gift recipient list). The users/profile feature provides it;
/// until it does, the room's adapter stands in.
abstract interface class UserAvatars {
  /// The picture already known for [userId], or null.
  String? cachedImage(int userId);

  /// Pictures for [userIds]; ids that could not be resolved are left out.
  /// Never throws.
  Future<Map<int, String>> imagesByIds(List<int> userIds);
}

class _NoAvatars implements UserAvatars {
  const _NoAvatars();

  @override
  String? cachedImage(int userId) => null;

  @override
  Future<Map<int, String>> imagesByIds(List<int> userIds) async => const {};
}

abstract final class UserAvatarSources {
  const UserAvatarSources._();

  static const UserAvatars none = _NoAvatars();

  static UserAvatars _current = none;

  static bool get available => !identical(_current, none);

  static UserAvatars get current => _current;

  /// Registering again replaces it.
  static void provide(UserAvatars source) => _current = source;

  static void clear() => _current = none;
}

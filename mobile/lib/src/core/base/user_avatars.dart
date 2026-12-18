/// Profile pictures by user id, for screens that draw people they did not load
/// themselves (a list of recipients). The profile feature provides it; until it
/// does, [UserAvatarSources.none] answers with nothing.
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

/// The picture of a person in a live session: the session attribute `avatar`, else the picture the device holds of that user
/// ([UserAvatarSources]); empty when neither.
String participantAvatar(Map<String, String> attributes, String userId) {
  final attr = attributes['avatar'];
  if (attr != null && attr.isNotEmpty) return attr;
  // [userId] is a realtime participant identity and may be empty or non-numeric: never int.parse it.
  final id = int.tryParse(userId);
  if (id == null) return '';
  return UserAvatarSources.current.cachedImage(id) ?? '';
}

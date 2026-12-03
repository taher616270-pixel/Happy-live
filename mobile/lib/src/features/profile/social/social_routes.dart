abstract final class SocialRoutes {
  const SocialRoutes._();

  static const String friendFollowing = "/f_f_f_screen";

  static const String friendRequests = "/friend_requests_screen";

  /// The people I blocked; the settings row of the profile pushes it.
  static const String blockedList = "/profile_blocked_list";

  /// The people another person follows (the one list of his a visitor can open); the argument is his user id.
  static const String othersFollowing = "/others_following_screen";
}

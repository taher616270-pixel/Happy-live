import 'package:general/src/core/index.dart';

/// Endpoints owned by the social feature (moved out of the base constants).
abstract final class SocialEndPoints {
  static String getVisitors = "${EndPoints.baseURL}/profile/visitors";
  ///fffv
  static const String relations = "${EndPoints.baseURL}/relations";
  static const String follow = "${SocialEndPoints.relations}/follow";
  static const String unFollow = "${SocialEndPoints.relations}/un-follow";
  static const String block = "${SocialEndPoints.relations}/block";
  static const String unblock = "${SocialEndPoints.relations}/unblock";
  static const String blocked = "${SocialEndPoints.relations}/blocked";
  static String blockedCheck(String userId) => "${SocialEndPoints.relations}/blocked/check/$userId";
  static const String friendRequests = "${EndPoints.baseURL}/friend-requests";
  static const String friendRequestsUnseen = "${SocialEndPoints.friendRequests}/unseen-count";
  static const String friendRequestsSeen = "${SocialEndPoints.friendRequests}/seen";
  static String friendRequestStatus(String userId) => "${SocialEndPoints.friendRequests}/status/$userId";
  static String unfriend(String userId) => "${SocialEndPoints.friendRequests}/unfriend/$userId";
  static String friendRequestAction(int requestId, String action) => "${SocialEndPoints.friendRequests}/$requestId/$action";
}

import 'package:general/src/core/constants/end_points.dart';

/// The moments' server addresses. Moved verbatim out of `EndPoints`.
class MomentEndPoints {
  MomentEndPoints._();

  static String reportMoment(
    String momentId,
    String type,
    String description,
  ) {
    final query = 'description=${Uri.encodeQueryComponent(description)}&type=${Uri.encodeQueryComponent(type)}';
    return "${EndPoints.baseURL}/moment/$momentId/report?$query";
  }

  static String getMoments(String type, String page, String userId) =>
      "${EndPoints.baseURL}/moment?type=$type&page=$page&user_id=$userId";

  static String feed(String cursor) => "${EndPoints.baseURL}/moments/feed${cursor.isEmpty ? '' : '?cursor=${Uri.encodeQueryComponent(cursor)}'}";

  static String search(String query, String page) =>
      "${EndPoints.baseURL}/moments/search?q=${Uri.encodeQueryComponent(query)}&page=$page";

  static String momentShare(String momentId) => "${EndPoints.baseURL}/moment/$momentId/share";

  static String addMomentComment(String momentId) =>
      "${EndPoints.baseURL}/moment/$momentId/comment";

  static String deleteMomentComment(String momentId, String comment) =>
      "${EndPoints.baseURL}/moment/$momentId/comment/$comment";

  static String deleteMoment(String momentId) => "${EndPoints.baseURL}/moment/$momentId";

  static String getMomentComment(String momentId, String page) =>
      "${EndPoints.baseURL}/moment/$momentId/comment?page=$page";

  static const String addMoment = "${EndPoints.baseURL}/moment";

  static String makeMomentLikes(String momentID) =>
      "${EndPoints.baseURL}/moment/$momentID/like";

  static String getMomentLike(String momentId, String page) {
    return "${EndPoints.baseURL}/moment/$momentId/like?page=$page";
  }

  static String momentView(String momentId) => "${EndPoints.baseURL}/moment/$momentId/view";

  static String fetchMomentGift(int userID) =>
      "${EndPoints.baseURL}/moments/users/$userID/gifts";

  static String sendMomentGift(String momentID) =>
      "${EndPoints.baseURL}/moment/$momentID/gift";
}

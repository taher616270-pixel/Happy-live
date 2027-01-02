import 'package:general/src/core/constants/end_points.dart';

/// The server routes of the families (`api/families/*`). They sat in
/// `core/constants/end_points.dart`; the feature owns them now.
abstract final class FamilyEndPoints {
  static const String _base = '${EndPoints.baseURL}/families';

  static const String familyRank = '$_base/ranking';

  static const String createFamily = '$_base/create';

  static const String joinFamily = '$_base/join';

  static const String allFamily = '$_base/all';

  static String editFamily(String id) => '$_base/edit/$id';

  static String showFamily(String id) => '$_base/show/$id';

  static const String exitFamily = '$_base/exitFamily';
  static const String reportFamily = '$_base/report';
  static const String familyRequest = '$_base/req_list';
  static const String familyTakeAction = '$_base/take_action';
  static const String changeusertype = '$_base/change_user_type';
  static const String getMembersFamily = '$_base/getMembersList';

  static String familyRemoveUser(String userId, String familyId) =>
      '$_base/remove_user?user_id=$userId&family_id=$familyId';

  static String deleteFamily(String id) => '$_base/delete/$id';
}

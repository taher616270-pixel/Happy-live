import 'package:general/src/core/index.dart';

/// Endpoints owned by the profile feature.
abstract final class ProfileEndPoints {
  /// The profile update: the sign-up details and the edit screens post here.
  static const addInfo = "/profile/update";
  static String replaceCoverImage(String imageId) => "${EndPoints.baseURL}/update-user-image/$imageId";
}

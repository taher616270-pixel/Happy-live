import 'package:general/src/core/index.dart';

/// Endpoints owned by the levels feature (moved out of the base constants).
abstract final class LevelsEndPoints {
  const LevelsEndPoints._();

  static const String userLevels = "${EndPoints.baseURL}/user-levels";
  static const String getMyLevelData = "${EndPoints.baseURL}/users/level";
  static const String levelIdentity = "${EndPoints.baseURL}/levels/identity";
  static const String levelBadges = "${EndPoints.baseURL}/levels/badges";
}

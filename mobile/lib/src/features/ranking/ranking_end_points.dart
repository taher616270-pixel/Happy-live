import 'package:general/src/core/index.dart';

/// Endpoints owned by the ranking feature (moved out of the base constants).
abstract final class RankingEndPoints {
  static const String getTopUserImage = "${EndPoints.baseURL}/ranking/top_user_ranking";
  // Explore
  static const String getTopUrl = "${EndPoints.baseURL}/ranking";
  static const String prizes = "${EndPoints.baseURL}/ranking/prizes";
}

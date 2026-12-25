import 'package:general/src/core/index.dart';

/// Endpoints owned by the charizma feature (moved out of the base constants).
abstract final class CharizmaEndPoints {
  static const String charisma = "${EndPoints.baseURL}/charisma/change-status";
  static const String charismaReset = "${EndPoints.baseURL}/charisma/reset";
  static const String charismaLevels = "${EndPoints.baseURL}/charisma-levels";
  static String getCharismaExtraData({required String roomId}) =>
      "${EndPoints.baseURL}/rooms/extra-data?room_id=$roomId";
}
